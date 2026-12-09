<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;

/**
 * Works like a ManageRecords page: the edit form comes from the page, and
 * record, header and bulk actions share their names.
 */
class ManagePostsTable extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(Post::query())
            ->columns([TextColumn::make('title')])
            ->headerActions([
                ExportAction::make()->exporter(PostExporter::class)->requiresOtp(),
            ])
            ->recordActions([
                EditAction::make()->requiresOtp(),
                DeleteAction::make()->requiresOtp(rememberFor: 300),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->requiresOtp(rememberFor: 300),
                ExportBulkAction::make()->exporter(PostExporter::class)->requiresOtp(),
            ]);
    }

    public function getDefaultActionSchemaResolver(Action $action): ?Closure
    {
        return $action instanceof EditAction
            ? fn (Schema $schema): Schema => $schema->components([TextInput::make('title')->required()])
            : null;
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                {{ $this->table }}
            </div>
            BLADE;
    }
}
