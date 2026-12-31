<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->requiresOtp()];
    }
}
