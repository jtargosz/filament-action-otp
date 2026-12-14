<?php

namespace Jtargosz\FilamentActionOtp\Tests\PHPStan\Fixtures;

use Filament\Actions\DeleteAction;

function wrongArgument(): DeleteAction
{
    return DeleteAction::make()->requiresOtp(rememberFor: 'x');
}
