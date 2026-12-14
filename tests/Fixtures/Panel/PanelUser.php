<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\User;

class PanelUser extends User implements FilamentUser
{
    protected $table = 'users';

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
