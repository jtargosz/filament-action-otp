<?php

namespace Jtargosz\FilamentActionOtp\Tests;

use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\AdminPanelProvider;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\MfaPanelProvider;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PanelUser;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PlainPanelProvider;

/**
 * Registers two Filament panels: "admin" at /admin with ActionOtpPlugin,
 * and "plain" at /plain without it. Needs filament/filament, which the
 * plugin only suggests.
 */
abstract class PanelTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->user = PanelUser::query()->findOrFail($this->user->getKey());
        $this->actingAs($this->user);
    }

    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            AdminPanelProvider::class,
            PlainPanelProvider::class,
            MfaPanelProvider::class,
        ];
    }
}
