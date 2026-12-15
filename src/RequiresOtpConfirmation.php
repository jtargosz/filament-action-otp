<?php

namespace Jtargosz\FilamentActionOtp;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Arr;
use Jtargosz\FilamentActionOtp\Http\Middleware\EnsureOtpConfirmed;
use ReflectionProperty;
use Throwable;

/**
 * Use on a Filament page or resource: opening it asks for a one-time code
 * first, then the confirmation lasts for a while. Needs ActionOtpPlugin in
 * the panel. Livewire requests of an open page check again, and a resource
 * stays out of the global search until the user confirmed.
 *
 * The timeout comes from a static $otpConfirmationTimeout property of the
 * class, then from ActionOtpPlugin::confirmationTimeout(), then from the
 * confirm_timeout of laravel-action-otp:
 *
 *     protected static ?int $otpConfirmationTimeout = 300;
 */
trait RequiresOtpConfirmation
{
    /**
     * @return string|array<string>
     */
    public static function getRouteMiddleware(Panel $panel): string|array
    {
        return [
            ...Arr::wrap(parent::getRouteMiddleware($panel)),
            EnsureOtpConfirmed::using($panel->getId(), static::otpConfirmationTimeout($panel)),
        ];
    }

    /**
     * Global search lists records of a resource without opening its pages,
     * so a protected resource joins it only after the code.
     */
    public static function canGloballySearch(): bool
    {
        $parent = get_parent_class(static::class);

        if ($parent === false || ! method_exists($parent, 'canGloballySearch') || ! parent::canGloballySearch()) {
            return false;
        }

        $panel = Filament::getCurrentPanel();

        if ($panel === null) {
            return false;
        }

        try {
            return OtpScope::forPage($panel->getId())->isRemembered(static::otpConfirmationTimeout($panel));
        } catch (Throwable) {
            // No user or no identifier: nothing to search for.
            return false;
        }
    }

    protected static function otpConfirmationTimeout(Panel $panel): int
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

        $plugin = $panel->hasPlugin(ActionOtpPlugin::ID) ? $panel->getPlugin(ActionOtpPlugin::ID) : null;
        $fromPlugin = $plugin instanceof ActionOtpPlugin ? $plugin->getConfirmationTimeout() : null;

        return max(1, (int) ($own ?? $fromPlugin ?? config('action-otp.confirm_timeout', 900)));
    }
}
