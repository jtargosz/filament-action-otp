<?php

namespace Jtargosz\FilamentActionOtp\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Testing\ActionOtpFake;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Base;

abstract class TestCase extends Base
{
    use RefreshDatabase;

    protected const CODE = '482913';

    protected ActionOtpFake $otp;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->otp = ActionOtp::fake(self::CODE);

        $this->user = User::query()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'x']);
        $this->actingAs($this->user);
    }

    protected function getPackageProviders($app): array
    {
        return array_values(array_filter([
            'Livewire\LivewireServiceProvider',
            'BladeUI\Icons\BladeIconsServiceProvider',
            'BladeUI\Heroicons\BladeHeroiconsServiceProvider',
            'RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider',
            'Kirschbaum\PowerJoins\PowerJoinsServiceProvider',
            'Filament\Support\SupportServiceProvider',
            'Filament\Schemas\SchemasServiceProvider',
            'Filament\Forms\FormsServiceProvider',
            'Filament\Infolists\InfolistsServiceProvider',
            'Filament\Actions\ActionsServiceProvider',
            'Filament\Notifications\NotificationsServiceProvider',
            'Filament\QueryBuilder\QueryBuilderServiceProvider',
            'Filament\Tables\TablesServiceProvider',
            // filament/filament is only suggested. When it is installed, as for the page tests, boot it like an app does.
            'Filament\Widgets\WidgetsServiceProvider',
            'Filament\FilamentServiceProvider',
            'Jtargosz\ActionOtp\ActionOtpServiceProvider',
            'Jtargosz\FilamentActionOtp\FilamentActionOtpServiceProvider',
        ], 'class_exists'));
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('action-otp.send_cooldown', 0);
        $app['config']->set('action-otp.max_attempts', 3);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    /**
     * @param  class-string  $livewire
     */
    protected function codeFor(string $livewire, string $action, string|int|null $recordKey = null): string
    {
        return $this->otp->codeFor('ann@example.com', FilamentActionOtp::purpose($livewire, $action, $recordKey));
    }
}
