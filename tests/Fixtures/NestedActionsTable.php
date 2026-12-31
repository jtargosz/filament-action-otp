<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Protected actions whose form opens a second modal: "create option" of a
 * Select. Their when conditions read the record or the selected records.
 */
class NestedActionsTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    /**
     * @var list<string>
     */
    public array $calls = [];

    public function table(Table $table): Table
    {
        return $table
            ->query(Post::query())
            ->columns([TextColumn::make('title')])
            ->recordActions([
                Action::make('retag')
                    ->schema([$this->categorySelect()])
                    ->action(function (array $data): void {
                        $this->calls[] = 'retag:'.$data['category'];
                    })
                    ->requiresOtp(when: fn (Post $record): bool => $record->getAttribute('title') !== ''),
            ])
            ->toolbarActions([
                BulkAction::make('move')
                    ->schema([$this->categorySelect()])
                    ->action(function (array $data): void {
                        $this->calls[] = 'move:'.$data['category'];
                    })
                    ->requiresOtp(when: fn (Collection $records): bool => $records->count() > 1),
            ]);
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->table }}
            </div>
            BLADE;
    }

    private function categorySelect(): Select
    {
        return Select::make('category')
            ->options(['old' => 'Old', 'Fresh' => 'Fresh'])
            ->createOptionForm([TextInput::make('name')->required()])
            ->createOptionUsing(fn (array $data): string => $data['name'])
            ->required();
    }
}
