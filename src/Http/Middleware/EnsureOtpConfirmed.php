<?php

namespace Jtargosz\FilamentActionOtp\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;
use Jtargosz\FilamentActionOtp\OtpScope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the user to the confirm page of the panel until they typed a code
 * within the timeout. Added by RequiresOtpConfirmation.
 */
class EnsureOtpConfirmed
{
    public static function using(string $panelId, int $seconds): string
    {
        return static::class.':'.$panelId.','.$seconds;
    }

    public function handle(Request $request, Closure $next, string $panelId, string $seconds): Response
    {
        if (OtpScope::forPage($panelId)->isRemembered((int) $seconds)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('action-otp::action-otp.confirm_required')], 423);
        }

        $panel = Filament::getPanel($panelId);
        $plugin = $panel?->getPlugin(ActionOtpPlugin::ID);
        $routeName = $plugin instanceof ActionOtpPlugin ? $plugin->getRouteName() : 'otp-confirm';

        // guest() keeps the URL of a GET request as the intended one.
        return redirect()->guest(route($panel?->generateRouteName($routeName) ?? $routeName));
    }
}
