<?php

namespace Jtargosz\FilamentActionOtp;

use Jtargosz\ActionOtp\Contracts\VerifiableAction;

/**
 * Marker stored with the pending code. The Filament action itself runs in
 * the request that verifies the code, so nothing but this marker waits in
 * the cache.
 */
final class OtpConfirmation implements VerifiableAction
{
    public function handle(): mixed
    {
        return true;
    }
}
