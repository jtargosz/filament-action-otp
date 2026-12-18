<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Closure;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Jtargosz\FilamentActionOtp\Events\ActionConfirmed;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\User;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

/**
 * Actions that take the code of an authenticator app, with a check set
 * through FilamentActionOtp::authenticatorUsing(). No panel needed.
 */
class AuthenticatorAppTest extends TestCase
{
    private const APP_CODE = '135790';

    /**
     * @var list<string>
     */
    private array $checked = [];

    protected function setUp(): void
    {
        parent::setUp();

        FilamentActionOtp::authenticatorUsing(fn (User $user): ?Closure => $user->email === 'ann@example.com'
            ? function (string $code): bool {
                $this->checked[] = $code;

                // Like Fortify and Filament: a used code does not work again.
                return $code === self::APP_CODE && count(array_keys($this->checked, self::APP_CODE, true)) === 1;
            }
            : null);
    }

    public function test_the_modal_asks_for_the_app_code_and_sends_nothing(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalSee('Code from your authenticator app')
            ->assertMountedActionModalSee('Send me a code instead');

        $this->otp->assertNothingSent();
    }

    public function test_the_app_code_runs_the_action_once(): void
    {
        Event::fake([ActionConfirmed::class]);

        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => self::APP_CODE])
            ->assertSet('calls', ['delete']);

        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => self::APP_CODE])
            ->assertNotified('Code not accepted')
            ->assertSet('calls', []);

        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => $event->method === 'app' && ! $event->remembered);
        $this->otp->assertNothingSent();
    }

    public function test_a_wrong_app_code_counts_towards_the_lockout(): void
    {
        $page = Livewire::test(ActionsPage::class)->mountAction('delete');

        foreach (['000001', '000002', '000003'] as $wrong) {
            $page->setActionData(['otp_code' => $wrong])->callMountedAction()->assertSet('calls', []);
        }

        // Three wrong codes lock the identifier, so even the right one waits.
        $page->setActionData(['otp_code' => self::APP_CODE])
            ->callMountedAction()
            ->assertNotified('Code not accepted')
            ->assertSet('calls', []);

        $this->assertNotContains(self::APP_CODE, $this->checked);
    }

    public function test_an_error_in_another_field_keeps_the_app_code(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('reason')
            ->setActionData(['reason' => 'x', 'otp_code' => self::APP_CODE])
            ->callMountedAction()
            ->assertHasActionErrors(['reason'])
            ->setActionData(['reason' => 'cleanup', 'otp_code' => self::APP_CODE])
            ->callMountedAction()
            ->assertSet('calls', ['reason:cleanup:reason']);

        $this->assertSame([self::APP_CODE], $this->checked);
    }

    public function test_the_user_can_ask_for_a_sent_code_instead(): void
    {
        Event::fake([ActionConfirmed::class]);

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'))
            ->assertNotified('Code sent')
            ->assertMountedActionModalSee('Send a new code')
            ->assertMountedActionModalDontSee('Code from your authenticator app')
            ->setActionData(['otp_code' => $this->codeFor(ActionsPage::class, 'delete')])
            ->callMountedAction()
            ->assertSet('calls', ['delete']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => $event->method === 'code');
    }

    public function test_a_user_without_an_app_gets_a_sent_code(): void
    {
        $this->user->forceFill(['email' => 'bob@example.com'])->save();

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalDontSee('Code from your authenticator app');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_a_condition_on_submit_waits_for_the_app_code(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->mountAction('pay')
            ->assertMountedActionModalDontSee('Code from your authenticator app')
            ->setActionData(['amount' => 5000])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', [])
            ->assertMountedActionModalSee('Code from your authenticator app');

        $page->setActionData(['amount' => 5000, 'otp_code' => self::APP_CODE])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:5000']);

        $this->otp->assertNothingSent();
    }
}
