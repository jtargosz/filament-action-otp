<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\User;
use SensitiveParameter;

/**
 * A panel user that can set up the authenticator app of Filament's
 * multi-factor login.
 */
class PanelUser extends User implements FilamentUser, HasAppAuthentication
{
    protected $table = 'users';

    protected $casts = [
        'app_authentication_secret' => 'encrypted',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        $secret = $this->getAttribute('app_authentication_secret');

        return is_string($secret) ? $secret : null;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->getAttribute('email');
    }
}
