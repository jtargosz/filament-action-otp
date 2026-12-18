<?php

namespace Jtargosz\FilamentActionOtp;

use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Jtargosz\FilamentActionOtp\Http\Middleware\EnsureOtpConfirmed;
use Jtargosz\FilamentActionOtp\Pages\ConfirmOtp;
use Livewire\Livewire;

/**
 * Adds the page that asks for a one-time code to a panel. Pages and
 * resources that use RequiresOtpConfirmation redirect there until the user
 * confirms. Needs filament/filament.
 *
 *     $panel->plugin(ActionOtpPlugin::make())
 */
class ActionOtpPlugin implements Plugin
{
    public const ID = 'action-otp';

    protected string $routeUri = 'otp/confirm';

    protected string $routeName = 'otp-confirm';

    protected ?int $confirmationTimeout = null;

    /**
     * @var list<class-string<Action>>
     */
    protected array $protectedActions = [];

    protected ?int $protectRememberFor = null;

    protected bool $authenticatorApp = false;

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * The plugin of the current panel.
     */
    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(static::ID);

        return $plugin;
    }

    /**
     * The plugin of the current panel, or null outside a panel or without the plugin.
     */
    public static function current(): ?self
    {
        if (! app()->bound('filament')) {
            return null;
        }

        $panel = Filament::getCurrentPanel();

        if ($panel === null || ! $panel->hasPlugin(static::ID)) {
            return null;
        }

        $plugin = $panel->getPlugin(static::ID);

        return $plugin instanceof self ? $plugin : null;
    }

    public function getId(): string
    {
        return static::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->authenticatedRoutes(fn () => Route::get($this->routeUri, ConfirmOtp::class)->name($this->routeName));

        // Livewire requests of an open protected page run the check again,
        // so the page stops working once the confirmation expires.
        Livewire::addPersistentMiddleware([EnsureOtpConfirmed::class]);
    }

    /**
     * Runs for the panel of the current request only, so another panel
     * keeps its actions as they are.
     */
    public function boot(Panel $panel): void
    {
        $rememberFor = $this->protectRememberFor;

        foreach ($this->protectedActions as $class) {
            // Important configurations run after setUp() of every subclass.
            $class::configureUsing(
                static fn (Action $action): Action => RequireOtp::protect($action, $rememberFor),
                isImportant: true,
            );
        }
    }

    /**
     * Adds requiresOtp() to every action of these classes (and their
     * subclasses) in this panel, for example all delete actions. Bulk
     * actions are separate classes: DeleteBulkAction, ForceDeleteBulkAction
     * and ExportBulkAction extend BulkAction, not the record actions. An
     * action that calls ->requiresOtp() itself keeps its own settings, and
     * ->requiresOtp(when: false) needs no code.
     *
     * @param  array<int, string>  $actions  action classes, e.g. [DeleteAction::class, DeleteBulkAction::class]
     */
    public function protect(array $actions, ?int $rememberFor = null): static
    {
        $classes = [];

        foreach ($actions as $class) {
            if (! is_a($class, Action::class, true)) {
                throw new InvalidArgumentException("ActionOtpPlugin::protect() takes Filament action classes, [{$class}] is not one.");
            }

            $classes[] = $class;
        }

        $this->protectedActions = $classes;
        $this->protectRememberFor = $rememberFor;

        return $this;
    }

    public function protects(Action $action): bool
    {
        foreach ($this->protectedActions as $class) {
            if ($action instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * The path of the confirm page inside the panel. Default: otp/confirm.
     */
    public function routeUri(string $uri): static
    {
        $this->routeUri = $uri;

        return $this;
    }

    /**
     * The route name of the confirm page, without the panel prefix. Default: otp-confirm.
     */
    public function routeName(string $name): static
    {
        $this->routeName = $name;

        return $this;
    }

    /**
     * How long a confirmation lasts, in seconds. A page or resource can set
     * its own with a static $otpConfirmationTimeout property. Default:
     * the confirm_timeout of laravel-action-otp (900).
     */
    public function confirmationTimeout(?int $seconds): static
    {
        $this->confirmationTimeout = $seconds;

        return $this;
    }

    /**
     * Users who set up an authenticator app for the multi-factor login of
     * this panel (or for Fortify's two-factor login) confirm with a code from
     * the app, and no code is sent. A "Send me a code instead" link sends
     * one. Users without an app get a sent code as before.
     */
    public function authenticatorApp(bool $condition = true): static
    {
        $this->authenticatorApp = $condition;

        return $this;
    }

    public function usesAuthenticatorApp(): bool
    {
        return $this->authenticatorApp;
    }

    public function getRouteUri(): string
    {
        return $this->routeUri;
    }

    public function getRouteName(): string
    {
        return $this->routeName;
    }

    public function getConfirmationTimeout(): ?int
    {
        return $this->confirmationTimeout;
    }
}
