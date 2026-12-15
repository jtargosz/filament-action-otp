<?php

namespace Jtargosz\FilamentActionOtp\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;
use Jtargosz\FilamentActionOtp\OtpScope;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the user to the confirm page of the panel until they typed a code
 * within the timeout. Added by RequiresOtpConfirmation, and made persistent
 * for Livewire by ActionOtpPlugin, so requests of an open page check again.
 */
class EnsureOtpConfirmed
{
    public static function using(string $panelId, int $seconds): string
    {
        return static::class.':'.$panelId.','.$seconds;
    }

    public function handle(Request $request, Closure $next, string $panelId, string $seconds): Response
    {
        $panel = Filament::getPanel($panelId);
        $plugin = $panel->hasPlugin(ActionOtpPlugin::ID) ? $panel->getPlugin(ActionOtpPlugin::ID) : null;

        // Fails closed on this page only, instead of at route registration for the whole app.
        if (! $plugin instanceof ActionOtpPlugin) {
            throw new LogicException("A page or resource in the panel [{$panelId}] uses RequiresOtpConfirmation, but the panel has no ActionOtpPlugin. Add ->plugin(ActionOtpPlugin::make()) to the panel.");
        }

        if (OtpScope::forPage($panelId)->isRemembered((int) $seconds)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('action-otp::action-otp.confirm_required')], 423);
        }

        // guest() keeps the URL of a GET request as the intended one.
        return redirect()->guest(route($panel->generateRouteName($plugin->getRouteName())));
    }
}
