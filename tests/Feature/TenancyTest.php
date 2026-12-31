<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Facades\Filament;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Pages\ConfirmOtp;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\Team;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\TenantPanelProvider;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\TenantUser;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;

/**
 * Page protection in a panel with multi-tenancy.
 */
#[Group('panel')]
class TenancyTest extends PanelTestCase
{
    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::query()->create(['name' => 'Acme']);
        $this->user = TenantUser::query()->findOrFail($this->user->getKey());
        $this->actingAs($this->user);
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), TenantPanelProvider::class];
    }

    public function test_a_protected_tenant_page_opens_after_the_code(): void
    {
        $url = "/app/{$this->team->getKey()}/secret-page";

        $this->get($url)->assertRedirect('/app/otp/confirm');

        // The confirm page renders outside the tenant routes.
        $this->get('/app/otp/confirm')->assertOk()->assertSee('Verification code');

        Filament::setCurrentPanel('app');

        Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->fillForm(['code' => self::CODE])
            ->call('confirm')
            ->assertHasNoFormErrors()
            ->assertRedirect($url);

        $this->get($url)->assertOk();

        // The confirmation is per panel, so another tenant does not ask again.
        $other = Team::query()->create(['name' => 'Globex']);

        $this->get("/app/{$other->getKey()}/secret-page")->assertOk();
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_confirming_without_an_intended_page_goes_to_the_tenant(): void
    {
        Filament::setCurrentPanel('app');

        Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->fillForm(['code' => self::CODE])
            ->call('confirm')
            ->assertRedirectContains('/app/'.$this->team->getKey());
    }

    public function test_an_open_tenant_page_checks_again_after_the_timeout(): void
    {
        Filament::setCurrentPanel('app');

        Livewire::test(ConfirmOtp::class)->call('sendCode')->fillForm(['code' => self::CODE])->call('confirm');

        Filament::setCurrentPanel(null);

        $html = (string) $this->get("/app/{$this->team->getKey()}/secret-page")->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $snapshot = null;

        foreach ($matches[1] as $raw) {
            $decoded = html_entity_decode($raw, ENT_QUOTES);

            // Livewire 3 and 4 name the component differently.
            $name = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) (json_decode($decoded, true)['memo']['name'] ?? '')));

            if (str_contains($name, 'secretpage')) {
                $snapshot = $decoded;
            }
        }

        $this->assertNotNull($snapshot, 'No Livewire snapshot of the secret page.');

        $update = fn () => $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [['snapshot' => $snapshot, 'updates' => (object) [], 'calls' => []]],
        ]);

        $this->assertSame(200, $update()->getStatusCode());

        // The page's own timeout is 60 seconds.
        $this->travel(61)->seconds();
        app('livewire')->flushState();

        $this->assertNotSame(200, $update()->getStatusCode());
    }
}
