<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use Jtargosz\ActionOtp\Support\OtpResult;
use Jtargosz\ActionOtp\Support\OtpStatus;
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
 * @internal Use ->requiresOtp().
 */
final class RequireOtp
{
    public const FIELD = 'otp_code';

    /**
     * @param  array<mixed>|Closure|null  $schema  the action's schema before requiresOtp()
     * @param  Closure|null  $mountUsing  the action's mountUsing before requiresOtp()
     */
    public static function apply(
        Action $action,
        ?int $rememberFor,
        array|Closure|null $schema,
        ?Closure $mountUsing,
        bool $confirmationRequired,
    ): Action {
        $original = $action->getActionFunction();

        if ($original === null) {
            throw new LogicException(
                $action->hasAction()
                    ? 'requiresOtp() needs an action() closure, not a Livewire method name.'
                    : 'requiresOtp() needs an action() closure. Call it after action().'
            );
        }

        $state = new WrappedAction($original, $schema, $mountUsing ?? $action->getMountUsing(), $rememberFor);

        $state->mount = static function (Action $action, ?Schema $schema = null) use ($state): void {
            $state->assertIntact($action);

            $action->evaluate($state->originalMount, ['form' => $schema, 'schema' => $schema]);

            $scope = OtpScope::for($action);

            if ($scope->isRemembered($state->rememberFor) || $scope->challenge() !== null) {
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

            $field = self::field($state->rememberFor);

            if ($components instanceof Schema) {
                return $components->components([...$components->getComponents(withHidden: true), $field]);
            }

            return [...(is_array($components) ? $components : []), $field];
        };

        $state->action = static function (Action $action, ?Schema $schema = null) use ($state): mixed {
            $state->assertIntact($action);

            $scope = OtpScope::for($action);

            if (! $scope->isRemembered($state->rememberFor)) {
                $code = $action->getRawData()[self::FIELD] ?? null;
                $result = is_string($code) && trim($code) !== '' ? $scope->otp()->verify($code) : null;

                if ($result === null || ! $result->ok()) {
                    Notification::make()
                        ->danger()
                        ->title(__('filament-action-otp::filament-action-otp.failed'))
                        ->body($result === null ? __('action-otp::action-otp.mismatch') : $result->message)
                        ->send();

                    $action->halt();
                }

                $scope->forgetPending();

                if ($state->rememberFor !== null) {
                    $scope->remember();
                }
            }

            return $action->evaluate($state->originalAction, ['form' => $schema, 'schema' => $schema]);
        };

        $action
            ->mountUsing($state->mount)
            ->schema($state->schema)
            ->action($state->action);

        if ($schema === null && ! $confirmationRequired) {
            // Without a form the modal is a confirmation. Create and edit
            // actions on resource pages and relation managers get their form
            // from the page instead, so they keep their own modal.
            $action->requiresConfirmation(static fn (Action $action): bool => $action->getHasActionsLivewire()?->getDefaultActionSchemaResolver($action) === null);
        }

        return $action;
    }

    private static function field(?int $rememberFor): TextInput
    {
        $policy = ActionPolicy::forClass(OtpConfirmation::class);

        $field = TextInput::make(self::FIELD)
            ->label(__('action-otp::action-otp.ui.code_label'))
            ->required()
            ->autocomplete('one-time-code')
            ->maxLength($policy->length)
            ->dehydrated(false)
            ->hidden(static fn (HasActions $livewire): bool => ($mounted = self::mountedAction($livewire)) !== null
                && OtpScope::for($mounted)->isRemembered($rememberFor))
            ->helperText(static function (HasActions $livewire): string {
                $mounted = self::mountedAction($livewire);
                $scope = $mounted === null ? null : OtpScope::for($mounted);

                // Nothing pending, e.g. the send cooldown held the code back.
                if ($scope !== null && $scope->challenge() === null) {
                    return self::withResendLabel('no_code');
                }

                $destination = $scope?->destination();

                return $destination === null
                    ? (string) __('filament-action-otp::filament-action-otp.sent')
                    : (string) __('filament-action-otp::filament-action-otp.sent_to', ['destination' => $destination]);
            })
            ->rule(static fn (HasActions $livewire): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($livewire): void {
                $mounted = self::mountedAction($livewire);

                if ($mounted === null || ! is_string($value)) {
                    $fail((string) __('action-otp::action-otp.mismatch'));

                    return;
                }

                $result = OtpScope::for($mounted)->otp()->peek($value);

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
            ->label(__('filament-action-otp::filament-action-otp.resend'))
            ->link()
            ->action(static function (HasActions $livewire): void {
                $mounted = self::protectedAction($livewire);

                if ($mounted === null) {
                    return;
                }

                $scope = OtpScope::for($mounted);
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
            });
    }

    private static function send(OtpScope $scope): void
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
     * The action whose modal is open. getMountedAction() comes from the
     * InteractsWithActions trait, not from the HasActions contract.
     */
    private static function mountedAction(HasActions $livewire): ?Action
    {
        $action = method_exists($livewire, 'getMountedAction') ? $livewire->getMountedAction() : null;

        return $action instanceof Action ? $action : null;
    }

    /**
     * The action whose modal holds the code field. The resend link is mounted
     * as a child action, so it is the closest parent that is not the link.
     */
    private static function protectedAction(HasActions $livewire): ?Action
    {
        $mounted = method_exists($livewire, 'getMountedActions') ? $livewire->getMountedActions() : [];

        foreach (array_reverse(is_array($mounted) ? $mounted : []) as $action) {
            if ($action instanceof Action && $action->getName() !== 'resendOtp') {
                return $action;
            }
        }

        return null;
    }
}
