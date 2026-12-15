<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\PostExporter;
use Livewire\Component;

/**
 * Actions without requiresOtp(), for ActionOtpPlugin::protect().
 */
class PlainPostsTable extends Component implements HasActions, HasSchemas, HasTable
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
                ExportAction::make()->exporter(PostExporter::class),
            ])
            ->recordActions([
                DeleteAction::make()->successNotificationTitle('Deleted')->modalHeading('Delete post'),
                DeleteAction::make('deleteRemembered')->requiresOtp(rememberFor: 300),
                DeleteAction::make('archive')->action(fn (Post $record) => $record->update(['title' => 'Archived'])),
                DeleteAction::make('replaced')
                    ->fillForm([])
                    ->schema([TextInput::make('reason')])
                    ->action(fn (Post $record) => $record->update(['title' => 'Replaced'])),
                DeleteAction::make('unprotected')->requiresOtp(when: false),
                ArchivePostAction::make(),
                StrictDeleteAction::make(),
                ViewAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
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
}
