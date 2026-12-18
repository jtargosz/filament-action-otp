<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Pages\ConfirmOtp;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use PragmaRX\Google2FA\Google2FA;

/**
 * ActionOtpPlugin::authenticatorApp() with the app of Filament's
 * multi-factor login, in the "mfa" panel.
 */
#[Group('panel')]
class PanelAuthenticatorAppTest extends PanelTestCase
{
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();

        $this->secret = AppAuthentication::make()->generateSecret();
        $this->user->saveAppAuthenticationSecret($this->secret);

        Filament::setCurrentPanel('mfa');
    }

    private function appCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp($this->secret);
    }

    public function test_an_action_takes_the_code_of_the_app(): void
    {
        $code = $this->appCode();

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalSee('Code from your authenticator app')
            ->setActionData(['otp_code' => $code])
            ->callMountedAction()
            ->assertSet('calls', ['delete']);

        // Filament rejects a used code.
        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => $code])
            ->assertNotified('Code not accepted')
            ->assertSet('calls', []);

        $this->otp->assertNothingSent();
    }

    public function test_a_user_without_the_app_gets_a_sent_code(): void
    {
        $this->user->saveAppAuthenticationSecret(null);

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalDontSee('Code from your authenticator app');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_the_admin_panel_without_the_option_sends_a_code(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ActionsPage::class)->mountAction('delete');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_the_confirm_page_takes_the_code_of_the_app(): void
    {
        $this->get('/mfa/secret-page')->assertRedirect('/mfa/otp/confirm');

        Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->assertSee('Code from your authenticator app')
            ->fillForm(['code' => $this->appCode()])
            ->call('confirm')
            ->assertHasNoFormErrors()
            ->assertRedirect('/mfa/secret-page');

        $this->otp->assertNothingSent();
        $this->get('/mfa/secret-page')->assertOk();
    }

    public function test_the_confirm_page_rejects_a_wrong_app_code(): void
    {
        Livewire::test(ConfirmOtp::class)
            ->call('sendCode')
            ->fillForm(['code' => '000000'])
            ->call('confirm')
            ->assertHasFormErrors(['code']);

        $this->get('/mfa/secret-page')->assertRedirect('/mfa/otp/confirm');
    }
}
