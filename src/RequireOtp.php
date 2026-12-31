<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use Jtargosz\ActionOtp\Support\OtpResult;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\FilamentActionOtp\Events\ActionConfirmed;
use LogicException;

/**
 * Adds a one-time code to a Filament action. It wraps what the action already
 * has instead of replacing it:
 *
 * - mount: runs the original, then sends a code unless one is pending
 * - schema: the original form (or none) plus the code field
 * - action: verifies the code, then runs the original
 *
 * The field checks the code with peek(), so an error in another field keeps
 * the code. verify() consumes it right before the original action runs.
 *
 * A condition ($when) decides per call whether a code is needed. It is checked
 * when the modal opens, by the field and again on submit. When it holds only
 * on submit, a before() wrapper sends the code and keeps the modal open, so the
 * action's own before() hook and the action itself do not run yet.
 *
 * @internal Use ->requiresOtp().
 */
final class RequireOtp
{
    public const FIELD = 'otp_code';

    /**
     * The requiresOtp() macro. A second call, also one after
     * ActionOtpPlugin::protect(), wraps the original closures again with the
     * new settings instead of wrapping the wrappers. when: false restores
     * the originals and marks the action, so protect() leaves it alone.
     */
    public static function configure(Action $action, ?int $rememberFor, bool|Closure $when): Action
    {
        $raw = ActionInternals::read($action);

        $state = WrappedAction::of($raw['action']) ?? WrappedAction::of($raw['schema'])
            ?? WrappedAction::of($raw['mount']) ?? WrappedAction::of($raw['before']);

        $original = WrappedAction::of($raw['action'])->originalAction ?? OptOut::of($raw['action']) ?? $raw['action'];
        $schema = ($wrapped = WrappedAction::of($raw['schema'])) !== null ? $wrapped->originalSchema : $raw['schema'];
        $mount = ($wrapped = WrappedAction::of($raw['mount'])) !== null ? $wrapped->rawMount : $raw['mount'];
        $before = ($wrapped = WrappedAction::of($raw['before'])) !== null ? $wrapped->originalBefore : $raw['before'];
        $addedConfirmation = $state?->confirmation !== null && $raw['confirmation'] === $state->confirmation;

        $original = $original instanceof Closure || is_string($original) ? $original : null;
        $schema = $schema instanceof Closure || is_array($schema) ? $schema : null;
        $mount = $mount instanceof Closure ? $mount : null;
        $before = $before instanceof Closure ? $before : null;

        // Put the originals back, so the new wrappers wrap them and not an earlier wrapper.
        $action->action($original)->schema($schema)->mountUsing($mount)->before($before);

        if ($addedConfirmation) {
            $action->requiresConfirmation(false);
        }

        if ($when === false) {
            if ($original instanceof Closure) {
                $action->action(OptOut::wrap($original));
            }

            return $action;
        }

        return self::apply(
            $action,
            $rememberFor,
            $schema,
            $mount,
            ! $addedConfirmation && ($raw['confirmation'] === true || $raw['confirmation'] instanceof Closure),
            $when,
            $before,
        );
    }

    /**
     * ActionOtpPlugin::protect(), run when an action of a covered class is
     * made. An action that already called requiresOtp() (in setUp() or a
     * configureUsing() of the app) keeps its own settings, and one that opted
     * out with when: false stays out. An action without an action() closure
     * yet, such as ViewAction, is left as it is: guard() stops it if its
     * chain adds one later.
     */
    public static function protect(Action $action, ?int $rememberFor): Action
    {
        $raw = ActionInternals::read($action);

        if (! $raw['action'] instanceof Closure || WrappedAction::of($raw['action']) !== null || OptOut::of($raw['action']) !== null) {
            return $action;
        }

        return self::configure($action, $rememberFor, true);
    }

    /**
     * Runs right before a Filament action does (ActionCalling). An action that
     * ActionOtpPlugin::protect() covers must still have the code check:
     * if its chain replaced it after protect() applied it, stop here. An
     * action without an action() closure runs nothing, so it may pass.
     */
    public static function guard(Action $action): void
    {
        // filament/filament is only suggested, and the plugin class needs it.
        if (! interface_exists('Filament\\Contracts\\Plugin')) {
            return;
        }

        $plugin = ActionOtpPlugin::current();

        if ($plugin === null || ! $plugin->protects($action)) {
            return;
        }

        $raw = ActionInternals::read($action)['action'];

        if ($raw === null || WrappedAction::of($raw) !== null || OptOut::of($raw) !== null) {
            return;
        }

        throw new LogicException("ActionOtpPlugin::protect() covers [{$action->getName()}], but its chain replaced action(), schema() or mountUsing() after protect() added the code check. Add ->requiresOtp() at the end of the chain, or ->requiresOtp(when: false) to leave this action without a code.");
    }

    /**
     * @param  array<mixed>|Closure|null  $schema  the action's schema before requiresOtp()
     * @param  Closure|null  $mountUsing  the action's mountUsing before requiresOtp()
     * @param  bool|Closure  $when  whether a call needs a code, evaluated with the action's injections
     * @param  Closure|null  $before  the action's before() hook before requiresOtp()
     */
    public static function apply(
        Action $action,
        ?int $rememberFor,
        array|Closure|null $schema,
        ?Closure $mountUsing,
        bool $confirmationRequired,
        bool|Closure $when = true,
        ?Closure $before = null,
    ): Action {
        $original = $action->getActionFunction();

        if ($original === null) {
            throw new LogicException(
                $action->hasAction()
                    ? 'requiresOtp() needs an action() closure, not a Livewire method name.'
                    : 'requiresOtp() needs an action() closure. Call it after action().'
            );
        }

        $state = new WrappedAction($original, $schema, $mountUsing ?? $action->getMountUsing(), $rememberFor, $when, $before, $mountUsing);

        $state->mount = static function (Action $action, ?Schema $schema = null) use ($state): void {
            $state->assertIntact($action);

            $action->evaluate($state->originalMount, ['form' => $schema, 'schema' => $schema]);

            $scope = OtpScope::for($action);

            if ($scope->isRemembered($state->rememberFor) || $scope->challenge() !== null) {
                return;
            }

            if (! self::asks($action, $state, self::typedData($action))) {
                return;
            }

            // The user types the code of the authenticator app, nothing to send.
            if (AppCodes::check($scope) !== null) {
                return;
            }

            self::send($scope);
        };

        $state->schema = static function (Action $action, Schema $schema) use ($state): Schema|array {
            $state->assertIntact($action);

            if ($action->isWizard()) {
                throw new LogicException('requiresOtp() does not support wizard actions.');
            }

            $originalSchema = $state->originalSchema ?? $action->getHasActionsLivewire()?->getDefaultActionSchemaResolver($action);

            $components = $originalSchema === null
                ? null
                : $action->evaluate($originalSchema, ['form' => $schema, 'schema' => $schema, 'infolist' => $schema]);

            $field = self::field($state);

            if ($components instanceof Schema) {
                return $components->components([...$components->getComponents(withHidden: true), $field]);
            }

            return [...(is_array($components) ? $components : []), $field];
        };

        $state->action = static function (Action $action, ?Schema $schema = null) use ($state): mixed {
            $state->assertIntact($action);

            if (! self::asks($action, $state)) {
                return $action->evaluate($state->originalAction, ['form' => $schema, 'schema' => $schema]);
            }

            $scope = OtpScope::for($action);
            $remembered = $scope->isRemembered($state->rememberFor);
            $method = null;

            if (! $remembered) {
                $code = $action->getRawData()[self::FIELD] ?? null;
                $code = is_string($code) && trim($code) !== '' ? $code : null;
                $check = AppCodes::check($scope);
                $method = $check === null ? 'code' : 'app';

                $result = match (true) {
                    $code === null => null,
                    $check !== null => $scope->verifyApp($code, $check),
                    default => $scope->otp()->verify($code),
                };

                if ($result === null || ! $result->ok()) {
                    Notification::make()
                        ->danger()
                        ->title(__('filament-action-otp::filament-action-otp.failed'))
                        ->body($result === null ? self::missingCode($check !== null) : $result->message)
                        ->send();

                    $action->halt();
                }

                $scope->forgetPending();

                if ($state->rememberFor !== null) {
                    $scope->remember();
                }
            }

            event(new ActionConfirmed(
                $scope->user,
                $scope->identifier,
                $action->getLivewire()::class,
                (string) $action->getName(),
                $scope->recordKey,
                $action->getModel(),
                $action->isBulk(),
                $remembered,
                $scope->purpose,
                $method,
            ));

            return $action->evaluate($state->originalAction, ['form' => $schema, 'schema' => $schema]);
        };

        $action
            ->mountUsing($state->mount)
            ->schema($state->schema)
            ->action($state->action);

        if ($when instanceof Closure) {
            $state->before = static function (Action $action) use ($state): mixed {
                $state->assertIntact($action);

                $scope = OtpScope::for($action);

                // The condition holds only now, so no code went out when the
                // modal opened. Send one and keep the modal open. Halting
                // commits a database transaction of the action, so the code stays.
                // With an authenticator app nothing is sent: the modal shows
                // the field and waits for the code of the app.
                if (! $scope->isRemembered($state->rememberFor) && $scope->challenge() === null && self::asks($action, $state)) {
                    $code = $action->getRawData()[self::FIELD] ?? null;

                    if (AppCodes::check($scope) === null) {
                        self::send($scope);

                        $action->halt();
                    } elseif (! is_string($code) || trim($code) === '') {
                        Notification::make()
                            ->warning()
                            ->title(__('filament-action-otp::filament-action-otp.app_needed'))
                            ->body(self::missingCode(true))
                            ->send();

                        $action->halt();
                    }
                }

                return $state->originalBefore === null ? null : $action->evaluate($state->originalBefore);
            };

            $action->before($state->before);
        }

        if ($schema === null && ! $confirmationRequired) {
            // Without a form the modal is a confirmation. Create and edit
            // actions on resource pages and relation managers get their form
            // from the page instead, so they keep their own modal.
            $state->confirmation = static fn (Action $action): bool => $action->getHasActionsLivewire()?->getDefaultActionSchemaResolver($action) === null;

            $action->requiresConfirmation($state->confirmation);
        }

        return $action;
    }

    private static function field(WrappedAction $state): TextInput
    {
        $policy = ActionPolicy::forClass(OtpConfirmation::class);

        $field = TextInput::make(self::FIELD)
            ->label(static fn (TextInput $component, HasActions $livewire): string => self::label(self::scopeOf($component, $livewire)))
            ->required($state->when instanceof Closure
                // Without a pending code the submit sends one, see the before() wrapper.
                // An authenticator app needs no pending code.
                ? static function (TextInput $component, HasActions $livewire) use ($state): bool {
                    $mounted = self::protectedAction($component, $livewire);

                    if ($mounted === null) {
                        return true;
                    }

                    $scope = OtpScope::for($mounted);

                    return ($scope->challenge() !== null || AppCodes::check($scope) !== null)
                        && self::asks($mounted, $state, self::typedData($mounted));
                }
                : true)
            ->autocomplete('one-time-code')
            ->maxLength(static fn (TextInput $component, HasActions $livewire): int => self::maxLength(self::scopeOf($component, $livewire)))
            ->dehydrated(false)
            ->hidden(static function (TextInput $component, HasActions $livewire) use ($state): bool {
                $mounted = self::protectedAction($component, $livewire);

                if ($mounted === null) {
                    return false;
                }

                $scope = OtpScope::for($mounted);

                if ($scope->isRemembered($state->rememberFor)) {
                    return true;
                }

                // A pending code keeps the field, so a code that went out can still be typed.
                return $scope->challenge() === null && ! self::asks($mounted, $state, self::typedData($mounted));
            })
            ->helperText(static fn (TextInput $component, HasActions $livewire): string => self::hint(self::scopeOf($component, $livewire)))
            ->rule(static fn (TextInput $component, HasActions $livewire): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component, $livewire, $state): void {
                $mounted = self::protectedAction($component, $livewire);

                if ($mounted === null || ! is_string($value)) {
                    $fail((string) __('action-otp::action-otp.mismatch'));

                    return;
                }

                // This call needs no code, so a typed one is ignored and not counted.
                if (! self::asks($mounted, $state, self::typedData($mounted))) {
                    return;
                }

                $scope = OtpScope::for($mounted);

                // A code of the app is checked once, when the action runs. Checking
                // it here too would use it up, and an error in another field would
                // make the user wait for the next code.
                if (AppCodes::check($scope) !== null) {
                    return;
                }

                $result = $scope->otp()->peek($value);

                if (! $result->found()) {
                    $fail($result->message);
                }
            })
            ->hintAction(self::resendAction());

        if ($policy->format === 'numeric') {
            $field->inputMode('numeric')->extraInputAttributes(['pattern' => '[0-9]*']);
        } else {
            $field->extraInputAttributes(['autocapitalize' => 'characters', 'spellcheck' => 'false']);
        }

        return $field;
    }

    private static function resendAction(): Action
    {
        return Action::make('resendOtp')
            ->label(static fn (Component $schemaComponent, HasActions $livewire): string => self::resendLabel(self::scopeOf($schemaComponent, $livewire)))
            ->link()
            ->action(static function (Component $schemaComponent, HasActions $livewire): void {
                $mounted = self::protectedAction($schemaComponent, $livewire);

                if ($mounted !== null) {
                    self::resend(OtpScope::for($mounted));
                }
            });
    }

    /**
     * The line under the code field: where the code went, or that none is pending.
     *
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function hint(?OtpScope $scope): string
    {
        if (AppCodes::check($scope) !== null) {
            return self::missingCode(true);
        }

        // Nothing pending, e.g. the send cooldown held the code back.
        if ($scope !== null && $scope->challenge() === null) {
            return self::withResendLabel('no_code');
        }

        $destination = $scope?->destination();

        return $destination === null
            ? (string) __('filament-action-otp::filament-action-otp.sent')
            : (string) __('filament-action-otp::filament-action-otp.sent_to', ['destination' => $destination]);
    }

    /**
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function label(?OtpScope $scope): string
    {
        return AppCodes::check($scope) !== null
            ? (string) __('filament-action-otp::filament-action-otp.app_label')
            : (string) __('action-otp::action-otp.ui.code_label');
    }

    /**
     * The link under the field: a new code, or with an authenticator app a sent code instead.
     *
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function resendLabel(?OtpScope $scope): string
    {
        return AppCodes::check($scope) !== null
            ? (string) __('filament-action-otp::filament-action-otp.use_sent_code')
            : (string) __('filament-action-otp::filament-action-otp.resend');
    }

    /**
     * Apps show 6 digits, which may be longer than a sent code.
     *
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function maxLength(?OtpScope $scope): int
    {
        $length = ActionPolicy::forClass(OtpConfirmation::class)->length;

        return AppCodes::check($scope) !== null ? max($length, 6) : $length;
    }

    /**
     * The text when the code field is empty on submit.
     */
    private static function missingCode(bool $app): string
    {
        return $app
            ? (string) __('filament-action-otp::filament-action-otp.app_hint', [
                'resend' => __('filament-action-otp::filament-action-otp.use_sent_code'),
            ])
            : (string) __('action-otp::action-otp.mismatch');
    }

    /**
     * The scope of the action whose modal holds the code field.
     */
    private static function scopeOf(Component $field, HasActions $livewire): ?OtpScope
    {
        $mounted = self::protectedAction($field, $livewire);

        return $mounted === null ? null : OtpScope::for($mounted);
    }

    /**
     * A new code for the pending challenge, or a first one when nothing is pending.
     *
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function resend(OtpScope $scope): void
    {
        $challenge = $scope->challenge();

        if ($challenge === null) {
            self::send($scope);

            return;
        }

        $result = $scope->otp()->resend();

        if ($result->status === OtpStatus::Empty) {
            self::send($scope);

            return;
        }

        // The new code gets a full lifetime, so extend the session entry too.
        if ($result->status === OtpStatus::Sent) {
            $scope->rememberPending($challenge);
        }

        self::notify($result);
    }

    /**
     * @internal Also used by Pages\ConfirmOtp.
     */
    public static function send(OtpScope $scope): void
    {
        $result = $scope->otp()->send(new OtpConfirmation, $scope->notifiable());

        if ($result->status === OtpStatus::Sent && $result->challenge !== null) {
            $scope->rememberPending($result->challenge);
        }

        self::notify($result);
    }

    /**
     * A send only fails as "throttled", which the core uses for both the send
     * cooldown and the lockout. Its "too many attempts" text is wrong for the
     * cooldown, so the user is told to wait and use the link instead.
     */
    private static function notify(OtpResult $result): void
    {
        if ($result->status === OtpStatus::Sent) {
            Notification::make()
                ->success()
                ->title(__('filament-action-otp::filament-action-otp.code_sent'))
                ->body($result->message)
                ->send();

            return;
        }

        Notification::make()
            ->warning()
            ->title(__('filament-action-otp::filament-action-otp.code_not_sent'))
            ->body(self::withResendLabel('retry'))
            ->send();
    }

    /**
     * A line that points to the "Send a new code" link by its label.
     */
    private static function withResendLabel(string $key): string
    {
        return (string) __("filament-action-otp::filament-action-otp.{$key}", [
            'resend' => __('filament-action-otp::filament-action-otp.resend'),
        ]);
    }

    /**
     * Whether this call needs a code. The condition gets the injections of
     * the action ($record, $records, $data, $arguments, $livewire, ...).
     *
     * @param  array<string, mixed>|null  $data  the form state for $data, null for the validated data of the action
     */
    private static function asks(Action $action, WrappedAction $state, ?array $data = null): bool
    {
        if (is_bool($state->when)) {
            return $state->when;
        }

        return (bool) $action->evaluate($state->when, $data === null ? [] : ['data' => $data]);
    }

    /**
     * The form state as typed so far, without the code field.
     *
     * @return array<string, mixed>
     */
    private static function typedData(Action $action): array
    {
        $data = $action->getRawData();

        unset($data[self::FIELD]);

        return $data;
    }

    /**
     * The action whose modal holds this code field. The field is bound to
     * mountedActions.{index}.data, which names its action even when child
     * actions are mounted on top of it, such as the resend link or the
     * "create option" modal of a Select. getMountedActions() comes from the
     * InteractsWithActions trait, not from the HasActions contract.
     */
    private static function protectedAction(Component $field, HasActions $livewire): ?Action
    {
        if (preg_match('/^mountedActions\.(\d+)\./', (string) $field->getStatePath(), $matches) !== 1) {
            return null;
        }

        $mounted = method_exists($livewire, 'getMountedActions') ? $livewire->getMountedActions() : [];
        $action = is_array($mounted) ? ($mounted[(int) $matches[1]] ?? null) : null;

        return $action instanceof Action ? $action : null;
    }
}
