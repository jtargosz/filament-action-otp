<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Panel;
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

    public function test_the_confirm_page_sends_one_code_across_refreshes(): void
    {
        $this->get('/admin/otp/confirm')
            ->assertOk()
            ->assertSee('a***@example.com');

        $this->get('/admin/otp/confirm')->assertOk();

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier, string $purpose) => $identifier === 'ann@example.com'
            && $purpose === 'filament:page:admin');
    }

    public function test_the_resend_link_sends_a_new_code(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ConfirmOtp::class)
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

    public function test_the_trait_needs_the_plugin(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ActionOtpPlugin');

        PostResource::getRouteMiddleware(Panel::make()->id('bare'));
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
            ->fillForm(['code' => $code])
            ->call('confirm');
    }
}
