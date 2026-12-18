<?php

namespace Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Session\Middleware\StartSession;
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;

/**
 * A third panel with the authenticator app of Filament's multi-factor login
 * and ActionOtpPlugin::authenticatorApp().
 */
class MfaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('mfa')
            ->path('mfa')
            ->pages([SecretPage::class])
            ->multiFactorAuthentication([AppAuthentication::make()])
            ->plugin(ActionOtpPlugin::make()->authenticatorApp())
            ->middleware([StartSession::class])
            ->authMiddleware([Authenticate::class]);
    }
}
