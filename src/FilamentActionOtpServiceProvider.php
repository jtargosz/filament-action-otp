<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\Events\ActionCalling;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class FilamentActionOtpServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'filament-action-otp');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../lang' => lang_path('vendor/filament-action-otp'),
            ], 'filament-action-otp-lang');
        }

        Action::macro('requiresOtp', function (?int $rememberFor = null, bool|Closure $when = true): Action {
            /** @var Action $this */ // @phpstan-ignore varTag.nativeType
            return RequireOtp::configure($this, $rememberFor, $when);
        });

        // ActionOtpPlugin::protect() adds the code check when an action is
        // made. This stops a covered action whose chain removed it again.
        // Filament dispatches it by class name with the action as the payload.
        // An ActionCalling object works too, in case a release dispatches one.
        Event::listen(ActionCalling::class, static function (mixed $payload): void {
            $action = $payload instanceof ActionCalling ? $payload->getAction() : $payload;

            if ($action instanceof Action) {
                RequireOtp::guard($action);
            }
        });
    }
}
