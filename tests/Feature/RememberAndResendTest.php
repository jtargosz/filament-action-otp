<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ManagePostsTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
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

    public function test_record_and_bulk_actions_with_one_name_are_remembered_separately(): void
    {
        [$a, $b, $c, $d] = collect(['A', 'B', 'C', 'D'])
            ->map(fn (string $title) => Post::query()->create(['title' => $title]))
            ->all();

        $table = Livewire::test(ManagePostsTable::class)
            ->callAction(TestAction::make('delete')->table($a), ['otp_code' => self::CODE])
            ->callAction(TestAction::make('delete')->table($b));

        $this->assertModelMissing($a);
        $this->assertModelMissing($b);

        $table->selectTableRecords([$c->getKey(), $d->getKey()])
            ->callAction(TestAction::make('delete')->table()->bulk())
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($c);
        $this->assertModelExists($d);
        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
    }

    public function test_a_code_held_back_by_the_cooldown_is_announced(): void
    {
        $this->app['config']->set('action-otp.send_cooldown', 30);

        $page = Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->unmountAction()
            ->mountAction('reason')
            ->assertMountedActionModalSee('No active code. Use “Send a new code” to get one.')
            ->assertNotified(Notification::make()->warning()->title('Code not sent')->body('Wait a moment, then use “Send a new code”.'));

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $this->travel(31)->seconds();

        $page->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'))
            ->assertNotified('Code sent')
            ->assertMountedActionModalSee('a***@example.com');

        $page->setActionData(['reason' => 'cleanup', 'otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['reason:cleanup:reason']);
    }

    public function test_a_resent_code_keeps_the_field_in_step(): void
    {
        $page = Livewire::test(ActionsPage::class)->mountAction('delete');

        $this->travel(14)->minutes();

        $page->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'))
            ->assertNotified('Code sent');

        // Past the lifetime of the first code, within the one of the new code.
        $this->travel(2)->minutes();

        $page->call('$refresh')
            ->assertMountedActionModalSee('a***@example.com')
            ->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['delete']);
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
