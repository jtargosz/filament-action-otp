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

    #[Unexposed]
    public function mount(): void
    {
        $this->panelId = Filament::getCurrentPanel()?->getId()
            ?? throw new LogicException('The OTP confirm page needs a Filament panel.');

        $scope = $this->scope();

        // A refresh keeps the pending code instead of sending another one.
        if ($scope->challenge() === null) {
            RequireOtp::send($scope);
        }

        $this->form->fill();
    }

    public function confirm(): void
    {
        $code = $this->form->getState()['code'] ?? null;
        $scope = $this->scope();
        $result = $scope->otp()->verify(is_string($code) ? $code : '');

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
            ->label(__('action-otp::action-otp.ui.code_label'))
            ->required()
            ->autocomplete('one-time-code')
            ->autofocus()
            ->maxLength($policy->length)
            ->helperText(fn (): string => RequireOtp::hint($this->scope()))
            ->hintAction(
                Action::make('resendOtp')
                    ->label(__('filament-action-otp::filament-action-otp.resend'))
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
