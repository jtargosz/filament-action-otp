<?php

namespace Jtargosz\FilamentActionOtp\Pages;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Jtargosz\ActionOtp\Support\ActionPolicy;
use Jtargosz\FilamentActionOtp\AppCodes;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\OtpScope;
use Jtargosz\FilamentActionOtp\RequireOtp;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * The page RequiresOtpConfirmation redirects to. It sends a code once per
 * session, checks it and returns the user to the page they opened.
 *
 * @property-read Schema $form
 */
class ConfirmOtp extends SimplePage
{
    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    #[Locked]
    public string $panelId = '';

    /**
     * Whether the page ran sendCode() in the browser. Until then the hint
     * does not say "no code is pending".
     */
    #[Locked]
    public bool $loaded = false;

    #[Unexposed]
    public function mount(): void
    {
        $this->panelId = Filament::getCurrentPanel()?->getId()
            ?? throw new LogicException('The OTP confirm page needs a Filament panel.');

        // No code is sent here. A GET also comes from a wire:navigate
        // prefetch (on hover or mousedown) or a browser preload, and those
        // may never show the page. sendCode() runs once the page loads.
        $this->form->fill();
    }

    /**
     * Runs from wire:init when the page loads in the browser. A refresh
     * keeps the pending code instead of sending another one.
     */
    public function sendCode(): void
    {
        $this->loaded = true;

        $scope = $this->scope();

        // With an authenticator app the user types its code, nothing to send.
        if ($scope->challenge() === null && AppCodes::check($scope) === null) {
            RequireOtp::send($scope);
        }
    }

    public function confirm(): void
    {
        $code = $this->form->getState()['code'] ?? null;
        $code = is_string($code) ? $code : '';
        $scope = $this->scope();
        $check = AppCodes::check($scope);
        $result = $check === null ? $scope->otp()->verify($code) : $scope->verifyApp($code, $check);

        if (! $result->ok()) {
            throw ValidationException::withMessages(['data.code' => $result->message]);
        }

        $scope->forgetPending();
        $scope->remember();

        $this->redirectIntended(Filament::getUrl() ?? '/');
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        $policy = ActionPolicy::forClass(OtpConfirmation::class);

        $field = TextInput::make('code')
            ->label(fn (): string => RequireOtp::label($this->scope()))
            ->required()
            ->autocomplete('one-time-code')
            ->autofocus()
            ->maxLength(fn (): int => RequireOtp::maxLength($this->scope()))
            ->helperText(fn (): ?string => $this->loaded || $this->scope()->challenge() !== null || AppCodes::check($this->scope()) !== null
                ? RequireOtp::hint($this->scope())
                : null)
            ->hintAction(
                Action::make('resendOtp')
                    ->label(fn (): string => RequireOtp::resendLabel($this->scope()))
                    ->link()
                    ->action(fn () => RequireOtp::resend($this->scope())),
            );

        if ($policy->format === 'numeric') {
            $field->inputMode('numeric')->extraInputAttributes(['pattern' => '[0-9]*']);
        } else {
            $field->extraInputAttributes(['autocapitalize' => 'characters', 'spellcheck' => 'false']);
        }

        return $schema
            ->components([$field])
            ->statePath('data');
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getFormContentComponent()]);
    }

    #[Unexposed]
    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->extraAttributes(['wire:init' => 'sendCode'])
            ->livewireSubmitHandler('confirm')
            ->footer([
                Actions::make([
                    Action::make('confirm')
                        ->label(__('action-otp::action-otp.ui.submit'))
                        ->submit('confirm'),
                ])->fullWidth(),
            ]);
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return __('action-otp::action-otp.ui.confirm_title');
    }

    #[Unexposed]
    public function getHeading(): string|Htmlable|null
    {
        return __('action-otp::action-otp.ui.confirm_title');
    }

    protected function scope(): OtpScope
    {
        return OtpScope::forPage($this->panelId);
    }
}
