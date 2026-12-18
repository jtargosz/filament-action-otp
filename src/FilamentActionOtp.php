<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;

/**
 * Configuration for ->requiresOtp(). Call these from a service provider.
 */
final class FilamentActionOtp
{
    /**
     * Picks the user that receives the code. Default: auth()->user(), then
     * the user of the current Filament panel.
     *
     * @param  Closure(): ?object  $resolver
     */
    public static function userUsing(Closure $resolver): void
    {
        app()->instance('filament-action-otp.user', $resolver);
    }

    /**
     * Picks the OTP identifier of the user. Default: getEmailForVerification(),
     * then getAuthIdentifier().
     *
     * @param  Closure(object): (string|int)  $resolver
     */
    public static function identifyUsing(Closure $resolver): void
    {
        app()->instance('filament-action-otp.identifier', $resolver);
    }

    /**
     * Picks the notifiable that gets the code, for example a phone route.
     * Default: the user itself.
     *
     * @param  Closure(object): object  $resolver
     */
    public static function notifyUsing(Closure $resolver): void
    {
        app()->instance('filament-action-otp.notifiable', $resolver);
    }

    /**
     * Confirms with a code from the user's authenticator app instead of a
     * sent code, in every panel and also outside panels. The resolver gets
     * the user and returns a check that gets the typed code, or null to send
     * a code. The check must reject codes that were already used. Without
     * a resolver, ActionOtpPlugin::authenticatorApp() uses the app of
     * Filament's multi-factor login, then the one of Fortify.
     *
     *     FilamentActionOtp::authenticatorUsing(fn (User $user) => AuthenticatorApp::fortify($user));
     *
     * @param  Closure(object): ((Closure(string): bool)|null)  $resolver
     */
    public static function authenticatorUsing(Closure $resolver): void
    {
        app()->instance('filament-action-otp.authenticator', $resolver);
    }

    /**
     * The purpose a code is stored under, for tests with ActionOtp::codeFor().
     * Pass the record key for a record action and bulk: true for a bulk
     * action (the record key is then ignored). Record, bulk and other actions
     * get separate purposes even when they share a name, like DeleteAction
     * and DeleteBulkAction.
     *
     * @param  class-string  $livewire
     */
    public static function purpose(string $livewire, string $action, string|int|null $recordKey = null, bool $bulk = false): string
    {
        $purpose = 'filament:'.$livewire.':'.$action;

        return match (true) {
            $bulk => $purpose.':bulk',
            $recordKey !== null => $purpose.':record:'.$recordKey,
            default => $purpose,
        };
    }
}
