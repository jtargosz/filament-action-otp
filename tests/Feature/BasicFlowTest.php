<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Action;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

class BasicFlowTest extends TestCase
{
    public function test_macro_is_registered(): void
    {
        $this->assertTrue(Action::hasMacro('requiresOtp'));
    }

    public function test_mounting_sends_one_code(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertActionMounted('delete')
            ->assertMountedActionModalSee('a***@example.com');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier) => $identifier === 'ann@example.com');
    }

    public function test_wrong_code_keeps_the_action_from_running(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', []);
    }

    public function test_correct_code_runs_the_action_once(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->setActionData(['otp_code' => $this->codeFor(ActionsPage::class, 'delete')])
            ->callMountedAction()
            ->assertSet('calls', ['delete']);

        $this->otp->assertVerified(OtpConfirmation::class);

        $page->mountAction('delete')
            ->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['delete', 'delete']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
    }

    public function test_a_used_code_is_consumed(): void
    {
        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => self::CODE])
            ->assertSet('calls', ['delete']);

        $purpose = FilamentActionOtp::purpose(ActionsPage::class, 'delete');
        $challenge = $this->otp->challengeFor('ann@example.com', $purpose);

        $this->assertSame(
            OtpStatus::Empty,
            ActionOtp::to('ann@example.com')->for($purpose)->withChallenge($challenge)->peek(self::CODE)->status
        );
    }

    public function test_reopening_the_modal_does_not_send_another_code(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->unmountAction()
            ->mountAction('delete')
            ->unmountAction()
            ->mountAction('delete');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_code_field_is_not_passed_to_the_action_data(): void
    {
        Livewire::test(ActionsPage::class)
            ->callAction('reason', ['reason' => 'cleanup', 'otp_code' => self::CODE])
            ->assertSet('calls', ['reason:cleanup:reason']);
    }

    public function test_an_invalid_form_keeps_the_code(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->mountAction('reason')
            ->setActionData(['reason' => 'x', 'otp_code' => self::CODE])
            ->callMountedAction()
            ->assertHasActionErrors(['reason'])
            ->assertSet('calls', []);

        $page->setActionData(['reason' => 'cleanup', 'otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['reason:cleanup:reason']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_an_action_without_a_form_gets_a_confirmation_modal(): void
    {
        $page = Livewire::test(ActionsPage::class)->mountAction('delete');

        $this->assertTrue($page->instance()->getMountedAction()->isConfirmationRequired());
    }

    public function test_calling_action_after_requires_otp_is_rejected(): void
    {
        $this->expectExceptionMessage('Call requiresOtp() last');

        Livewire::test(ActionsPage::class)->mountAction('wrongOrder');
    }
}
