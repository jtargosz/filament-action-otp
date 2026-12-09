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
