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
                <x-filament-actions::modals />
            </div>
            BLADE;
    }
}
