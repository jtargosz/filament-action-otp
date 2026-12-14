<?php

namespace Jtargosz\FilamentActionOtp;

use Filament\Panel;
use Illuminate\Support\Arr;
use Jtargosz\FilamentActionOtp\Http\Middleware\EnsureOtpConfirmed;
use LogicException;
use ReflectionProperty;

/**
 * Use on a Filament page or resource: opening it asks for a one-time code
 * first, then the confirmation lasts for a while. Needs ActionOtpPlugin in
 * the panel.
 *
 * The timeout comes from a static $otpConfirmationTimeout property of the
 * class, then from ActionOtpPlugin::confirmationTimeout(), then from the
 * confirm_timeout of laravel-action-otp:
 *
 *     protected static ?int $otpConfirmationTimeout = 300;
 *
 * The check runs when the page opens. Later Livewire requests on an open
 * page are not checked again.
 */
trait RequiresOtpConfirmation
{
    /**
     * @return string|array<string>
     */
    public static function getRouteMiddleware(Panel $panel): string|array
    {
        $plugin = $panel->hasPlugin(ActionOtpPlugin::ID) ? $panel->getPlugin(ActionOtpPlugin::ID) : null;

        if (! $plugin instanceof ActionOtpPlugin) {
            throw new LogicException('['.static::class.'] uses RequiresOtpConfirmation, but the panel ['.$panel->getId().'] has no ActionOtpPlugin. Add ->plugin(ActionOtpPlugin::make()) to the panel.');
        }

        return [
            ...Arr::wrap(parent::getRouteMiddleware($panel)),
            EnsureOtpConfirmed::using($panel->getId(), static::otpConfirmationTimeout($plugin)),
        ];
    }

    protected static function otpConfirmationTimeout(ActionOtpPlugin $plugin): int
    {
        // The trait cannot declare the property: a class that redeclares a
        // trait property with another default is a fatal error. Reflection
        // reads it only where the class declares it, so static analysis of
        // classes without it reports nothing.
        $own = null;

        if (property_exists(static::class, 'otpConfirmationTimeout')) {
            $property = new ReflectionProperty(static::class, 'otpConfirmationTimeout');
            $value = $property->isStatic() ? $property->getValue() : null;
            $own = is_int($value) ? $value : null;
        }

        return max(1, (int) ($own ?? $plugin->getConfirmationTimeout() ?? config('action-otp.confirm_timeout', 900)));
    }
}
