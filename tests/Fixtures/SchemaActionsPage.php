<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;

/**
 * Protected actions of schema components: a header action of a section, and
 * a hint action built by a closure, so every call makes a new instance.
 */
class SchemaActionsPage extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /**
     * @var list<string>
     */
    public array $calls = [];

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('API')
                ->key('api')
                ->headerActions([
                    Action::make('rotate')
                        ->action(function (): void {
                            $this->calls[] = 'rotate';
                        })
                        ->requiresOtp(),
                ]),
            TextInput::make('apiKey')
                ->key('apiKey')
                ->hintAction(fn (): Action => Action::make('reveal')
                    ->schema([
                        Select::make('reason')
                            // "Ticket" is what the test adds with "create option".
                            ->options(['audit' => 'Audit', 'Ticket' => 'Ticket'])
                            ->createOptionForm([TextInput::make('name')->required()])
                            ->createOptionUsing(fn (array $data): string => $data['name'])
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $this->calls[] = 'reveal:'.$data['reason'];
                    })
                    ->requiresOtp()),
        ]);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->content }}
                <x-filament-actions::modals />
            </div>
            BLADE;
    }
}
