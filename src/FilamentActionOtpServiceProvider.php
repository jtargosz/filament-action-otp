<?php

namespace Jtargosz\FilamentActionOtp;

use Closure;
use Filament\Actions\Action;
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

        Action::macro('requiresOtp', function (?int $rememberFor = null): Action {
            /** @var Action $this */ // @phpstan-ignore varTag.nativeType
            $raw = ActionInternals::read($this);

            return RequireOtp::apply(
                $this,
                $rememberFor,
                $raw['schema'] instanceof Closure || is_array($raw['schema']) ? $raw['schema'] : null,
                $raw['mount'] instanceof Closure ? $raw['mount'] : null,
                $raw['confirmation'] === true || $raw['confirmation'] instanceof Closure,
            );
        });
    }
}
