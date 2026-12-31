<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\CreateAction;
use Filament\Actions\ImportAction;
use Filament\Resources\Pages\ListRecords;

class ListProjects extends ListRecords
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->requiresOtp(),
            ImportAction::make()->importer(ProjectImporter::class)->requiresOtp(),
        ];
    }
}
