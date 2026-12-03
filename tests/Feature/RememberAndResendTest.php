<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

class RememberAndResendTest extends TestCase
{
    public function test_remember_for_skips_the_code_within_the_window(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->callAction('remember', ['otp_code' => self::CODE])
            ->assertSet('calls', ['remember']);

        $page->mountAction('remember')
            ->assertActionMounted('remember')
            ->callMountedAction()
            ->assertSet('calls', ['remember', 'remember']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $this->travel(61)->seconds();

        $page->mountAction('remember')
            ->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', ['remember', 'remember']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
    }

    public function test_without_remember_for_every_call_needs_a_code(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => self::CODE])
            ->assertSet('calls', ['delete']);

        $page->mountAction('delete')
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', ['delete']);
    }

    public function test_remember_for_is_not_shared_between_actions(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->callAction('remember', ['otp_code' => self::CODE]);

        $page->mountAction('delete')
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', ['remember']);
    }

    public function test_resend_link_sends_a_new_code_and_honors_the_cooldown(): void
    {
        $this->app['config']->set('action-otp.send_cooldown', 30);

        $page = Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'));

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        $page->assertNotified(__('filament-action-otp::filament-action-otp.code_not_sent'));

        $this->travel(31)->seconds();

        $page->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'))
            ->assertNotified(__('filament-action-otp::filament-action-otp.code_sent'));

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['delete']);
    }
}
