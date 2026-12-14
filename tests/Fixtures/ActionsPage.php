<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Livewire\Component;

class ActionsPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /**
     * @var list<string>
     */
    public array $calls = [];

    public function deleteAction(): Action
    {
        return Action::make('delete')
            ->action(function (): void {
                $this->calls[] = 'delete';
            })
            ->requiresOtp();
    }

    public function reasonAction(): Action
    {
        return Action::make('reason')
            ->schema([TextInput::make('reason')->required()->minLength(3)])
            ->action(function (array $data): void {
                $this->calls[] = 'reason:'.$data['reason'].':'.implode(',', array_keys($data));
            })
            ->requiresOtp();
    }

    public function rememberAction(): Action
    {
        return Action::make('remember')
            ->action(function (): void {
                $this->calls[] = 'remember';
            })
            ->requiresOtp(rememberFor: 60);
    }

    public function payAction(): Action
    {
        return Action::make('pay')
            ->schema([TextInput::make('amount')->numeric()->required()])
            ->fillForm(fn (array $arguments): array => ['amount' => $arguments['amount'] ?? null])
            ->before(function (): void {
                $this->calls[] = 'before';
            })
            ->action(function (array $data): void {
                $this->calls[] = 'pay:'.$data['amount'];
            })
            ->requiresOtp(when: fn (array $data): bool => (int) ($data['amount'] ?? 0) > 1000);
    }

    public function payRememberedAction(): Action
    {
        return Action::make('payRemembered')
            ->schema([TextInput::make('amount')->numeric()->required()])
            ->fillForm(fn (array $arguments): array => ['amount' => $arguments['amount'] ?? null])
            ->action(function (array $data): void {
                $this->calls[] = 'pay:'.$data['amount'];
            })
            ->requiresOtp(rememberFor: 300, when: fn (array $data): bool => (int) ($data['amount'] ?? 0) > 1000);
    }

    public function offAction(): Action
    {
        return Action::make('off')
            ->action(function (): void {
                $this->calls[] = 'off';
            })
            ->requiresOtp(when: false);
    }

    public function wrongOrderWhenAction(): Action
    {
        return Action::make('wrongOrderWhen')
            ->action(fn () => null)
            ->requiresOtp(when: fn (): bool => true)
            ->before(function (): void {
                $this->calls[] = 'unguarded';
            });
    }

    public function wrongOrderAction(): Action
    {
        return Action::make('wrongOrder')
            ->action(fn () => null)
            ->requiresOtp()
            ->action(function (): void {
                $this->calls[] = 'unguarded';
            });
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->deleteAction }}
                {{ $this->reasonAction }}
                {{ $this->rememberAction }}
                {{ $this->payAction }}
                {{ $this->payRememberedAction }}
                {{ $this->offAction }}
                <x-filament-actions::modals />
            </div>
            BLADE;
    }
}
