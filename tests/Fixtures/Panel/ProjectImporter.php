<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;

class ProjectImporter extends Importer
{
    protected static ?string $model = Project::class;

    public static function getColumns(): array
    {
        return [ImportColumn::make('name')->requiredMapping()->rules(['required'])];
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return 'Import finished.';
    }
}
