<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Jtargosz\ActionOtp\Support\AuthenticatorApp;

/**
 * Whether a call asks for the code of the user's authenticator app instead
 * of sending one. It does when the panel plugin has authenticatorApp() or
 * an app resolver is set with FilamentActionOtp::authenticatorUsing(), the
 * user has an app, and no sent code is pending in this session. "Send me a
 * code instead" sends one, so the call uses that code until it is used or
 * expires.
 *
 * @internal
 */
final class AppCodes
{
    /**
     * The check for this call, or null to use a sent code.
     *
     * @return (Closure(string): bool)|null
     */
    public static function check(?OtpScope $scope): ?Closure
    {
        if ($scope === null || $scope->challenge() !== null || ! self::enabled()) {
            return null;
        }

        $check = app()->bound('filament-action-otp.authenticator')
            ? app('filament-action-otp.authenticator')($scope->user)
            : self::defaultCheck($scope->user);

        return $check instanceof Closure ? $check : null;
    }

    private static function enabled(): bool
    {
        if (app()->bound('filament-action-otp.authenticator')) {
            return true;
        }

        // filament/filament is only suggested, and the plugin class needs it.
        if (! interface_exists('Filament\\Contracts\\Plugin')) {
            return false;
        }

        return ActionOtpPlugin::current()?->usesAuthenticatorApp() === true;
    }

    /**
     * The app of Filament's multi-factor login in the current panel, then the
     * app of Fortify's two-factor login. Both reject a code that was already
     * used.
     *
     * @return (Closure(string): bool)|null
     */
    public static function defaultCheck(object $user): ?Closure
    {
        return self::filamentCheck($user) ?? AuthenticatorApp::fortify($user);
    }

    /**
     * @return (Closure(string): bool)|null
     */
    private static function filamentCheck(object $user): ?Closure
    {
        // filament/filament is only suggested.
        if (! class_exists(AppAuthentication::class) || ! app()->bound('filament')) {
            return null;
        }

        if (! $user instanceof HasAppAuthentication || ! $user instanceof Authenticatable) {
            return null;
        }

        foreach (Filament::getCurrentPanel()?->getMultiFactorAuthenticationProviders() ?? [] as $provider) {
            if (! $provider instanceof AppAuthentication) {
                continue;
            }

            if (! $provider->isEnabled($user)) {
                return null;
            }

            $secret = $provider->getSecret($user);

            return static fn (string $code): bool => $provider->verifyCode($code, $secret, shouldPreventCodeReuse: true);
        }

        return null;
    }
}
