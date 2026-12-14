<?php

namespace Jtargosz\FilamentActionOtp\Tests\PHPStan\Fixtures;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;

function delete(): DeleteAction
{
    return DeleteAction::make()->requiresOtp();
}

function deleteRemembered(): DeleteAction
{
    return DeleteAction::make()->requiresOtp(rememberFor: 300);
}

function bulkDelete(): DeleteBulkAction
{
    return DeleteBulkAction::make()->requiresOtp(300, fn (DeleteBulkAction $action): bool => $action->isBulk());
}

function refund(): Action
{
    return Action::make('refund')
        ->action(fn () => null)
        ->requiresOtp(when: false);
}
