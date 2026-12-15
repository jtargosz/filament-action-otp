<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Jtargosz\FilamentActionOtp\Http\Middleware\EnsureOtpConfirmed;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Pages\ConfirmOtp;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PanelUser;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PostResource;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Group;

#[Group('panel')]
class PageProtectionTest extends PanelTestCase
{
    public function test_a_protected_resource_redirects_to_the_confirm_page(): void
    {
        $this->get('/admin/posts')->assertRedirect('/admin/otp/confirm');

        $this->assertSame('http://localhost/admin/posts', session('url.intended'));
        $this->otp->assertNothingSent();
    }

    public function test_loading_the_confirm_page_sends_nothing_until_it_runs_in_the_browser(): void
    {
        // A plain GET and a wire:navigate prefetch only fetch the HTML.
        $this->get('/admin/otp/confirm')
            ->assertOk()
            ->assertSee('wire:init="sendCode"', false)
            ->assertDontSee('a***@example.com');

        $this->withHeaders(['X-Livewire-Navigate' => '1'])->get('/admin/otp/confirm')->assertOk();
        $this->withHeaders(['X-Livewire-Navigate' => '1'])->get('/admin/posts')->assertRedirect('/admin/otp/confirm');

        $this->otp->assertNothingSent();
    }

    public function test_the_confirm_page_sends_one_code_across_refreshes(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ConfirmOtp::class)
            ->assertDontSee('No active code')
            ->call('sendCode')
            ->assertSee('a***@example.com');

        Livewire::test(ConfirmOtp::class)
            ->assertSee('a***@example.com')
            ->call('sendCode');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier, string $purpose) => $identifier === 'ann@example.com'
            && $purpose === 'filament:page:admin');
    }

    public function test_the_resend_link_sends_a_new_code(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->callAction(TestAction::make('resendOtp')->schemaComponent('code', schema: 'form'))
            ->assertNotified('Code sent')
            ->fillForm(['code' => self::CODE])
            ->call('confirm')
            ->assertHasNoFormErrors();

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
        $this->get('/admin/posts')->assertOk();
    }

    public function test_a_wrong_code_shows_an_error(): void
    {
        $this->get('/admin/posts');

        $this->confirmPage('000000')->assertHasFormErrors(['code']);

        $this->get('/admin/posts')->assertRedirect('/admin/otp/confirm');
    }

    public function test_the_right_code_opens_the_intended_page(): void
    {
        $this->get('/admin/posts');

        $this->confirmPage(self::CODE)
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/posts');

        $this->get('/admin/posts')->assertOk();
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_the_confirmation_expires(): void
    {
        $this->confirmPage(self::CODE);

        $this->travel(299)->seconds();
        $this->get('/admin/posts')->assertOk();

        $this->travel(2)->seconds();
        $this->get('/admin/posts')->assertRedirect('/admin/otp/confirm');
    }

    public function test_a_timeout_on_the_page_beats_the_plugin_timeout(): void
    {
        $this->confirmPage(self::CODE);

        $this->get('/admin/secret-page')->assertOk();

        $this->travel(61)->seconds();

        $this->get('/admin/secret-page')->assertRedirect('/admin/otp/confirm');
        $this->get('/admin/posts')->assertOk();
    }

    public function test_another_user_must_confirm_again(): void
    {
        $this->confirmPage(self::CODE);

        $this->actingAs(PanelUser::query()->create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']));

        $this->get('/admin/posts')->assertRedirect('/admin/otp/confirm');
    }

    public function test_json_requests_get_423(): void
    {
        $this->getJson('/admin/posts')
            ->assertStatus(423)
            ->assertJson(['message' => __('action-otp::action-otp.confirm_required')]);
    }

    public function test_a_panel_without_the_plugin_fails_on_the_page_only(): void
    {
        // Route registration must not throw, or one panel would take the whole app down.
        $middleware = PostResource::getRouteMiddleware(Filament::getPanel('plain'));

        $this->assertContains(EnsureOtpConfirmed::using('plain', 900), $middleware);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ActionOtpPlugin');

        app(EnsureOtpConfirmed::class)->handle(request(), fn () => response('ok'), 'plain', '900');
    }

    public function test_livewire_requests_of_an_open_page_check_again(): void
    {
        $this->assertContains(EnsureOtpConfirmed::class, Livewire::getPersistentMiddleware());

        $this->confirmPage(self::CODE);
        Filament::setCurrentPanel(null);

        $html = (string) $this->get('/admin/posts')->assertOk()->getContent();
        $snapshot = $this->snapshotOf($html, 'listposts');

        $update = fn () => $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), [
            '_token' => csrf_token(),
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => (object) [],
                'calls' => [],
            ]],
        ]);

        $this->assertSame(200, $update()->getStatusCode());

        $this->travel(301)->seconds();

        // A new request starts with fresh Livewire state, as in production.
        app('livewire')->flushState();

        $this->assertNotSame(200, $update()->getStatusCode());
    }

    public function test_a_protected_resource_joins_the_global_search_after_the_code(): void
    {
        Filament::setCurrentPanel('admin');

        $this->assertFalse(PostResource::canGloballySearch());

        $this->confirmPage(self::CODE);

        $this->assertTrue(PostResource::canGloballySearch());
    }

    private function snapshotOf(string $html, string $name): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $raw) {
            $decoded = html_entity_decode($raw, ENT_QUOTES);
            $data = json_decode($decoded, true);

            if (str_contains(strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['memo']['name'] ?? ''))), $name)) {
                return $decoded;
            }
        }

        $this->fail("No Livewire snapshot of [{$name}] on the page.");
    }

    public function test_an_unprotected_page_opens_without_a_code(): void
    {
        $this->get('/admin/open-page')->assertOk();

        $this->otp->assertNothingSent();
    }

    private function confirmPage(string $code): mixed
    {
        Filament::setCurrentPanel('admin');

        return Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->fillForm(['code' => $code])
            ->call('confirm');
    }
}
