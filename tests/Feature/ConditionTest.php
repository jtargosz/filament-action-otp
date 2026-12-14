<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ConditionalPostsTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

class ConditionTest extends TestCase
{
    public function test_record_condition_skips_the_code_for_other_records(): void
    {
        $draft = Post::query()->create(['title' => 'Draft']);
        $important = Post::query()->create(['title' => 'Important report']);

        Livewire::test(ConditionalPostsTable::class)
            ->callAction(TestAction::make('delete')->table($draft));

        $this->assertModelMissing($draft);
        $this->otp->assertNothingSent();

        $table = Livewire::test(ConditionalPostsTable::class)
            ->callAction(TestAction::make('delete')->table($important))
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($important);
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $table->setActionData(['otp_code' => $this->codeFor(ConditionalPostsTable::class, 'delete', $important->getKey())])
            ->callMountedAction();

        $this->assertModelMissing($important);
    }

    public function test_bulk_condition_counts_the_selected_records(): void
    {
        $posts = collect(range(1, 5))->map(fn (int $i) => Post::query()->create(['title' => "Post {$i}"]));

        Livewire::test(ConditionalPostsTable::class)
            ->selectTableRecords($posts->take(2)->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertSame(3, Post::query()->count());
        $this->otp->assertNothingSent();

        $table = Livewire::test(ConditionalPostsTable::class)
            ->selectTableRecords($posts->skip(2)->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk())
            ->assertHasActionErrors(['otp_code']);

        $this->assertSame(3, Post::query()->count());
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $table->setActionData(['otp_code' => $this->otp->codeFor('ann@example.com', FilamentActionOtp::purpose(ConditionalPostsTable::class, 'delete', bulk: true))])
            ->callMountedAction();

        $this->assertSame(0, Post::query()->count());
    }

    public function test_form_condition_reads_the_typed_data(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('pay')
            ->assertMountedActionModalDontSee('Send a new code')
            ->setActionData(['amount' => 100])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:100']);

        $this->otp->assertNothingSent();
    }

    public function test_a_condition_that_holds_only_on_submit_sends_the_code_first(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->mountAction('pay')
            ->setActionData(['amount' => 5000])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertActionHalted('pay')
            ->assertNotified('Code sent')
            ->assertSet('calls', []);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $page->assertMountedActionModalSee('a***@example.com')
            ->setActionData(['amount' => 5000, 'otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:5000']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_a_condition_that_holds_when_the_modal_opens_sends_the_code_then(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->mountAction('pay', ['amount' => 5000])
            ->assertMountedActionModalSee('a***@example.com');

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $page->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', []);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:5000']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_a_condition_that_stops_holding_runs_without_the_code(): void
    {
        Livewire::test(ActionsPage::class)
            ->mountAction('pay', ['amount' => 5000])
            ->setActionData(['amount' => 100])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:100']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
        $this->otp->assertNotVerified(OtpConfirmation::class);
    }

    public function test_remember_for_counts_only_confirmed_calls(): void
    {
        $page = Livewire::test(ActionsPage::class)
            ->callAction('payRemembered', ['amount' => 100])
            ->assertSet('calls', ['pay:100']);

        $this->otp->assertNothingSent();

        // The small payment confirmed nothing, so the large one needs a code.
        $page->mountAction('payRemembered', ['amount' => 5000])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code']);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['pay:100', 'pay:5000']);

        $page->mountAction('payRemembered', ['amount' => 7000])
            ->callMountedAction()
            ->assertSet('calls', ['pay:100', 'pay:5000', 'pay:7000']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_false_turns_the_check_off(): void
    {
        Livewire::test(ActionsPage::class)
            ->callAction('off')
            ->assertSet('calls', ['off']);

        $this->otp->assertNothingSent();
    }

    public function test_calling_before_after_requires_otp_with_a_condition_is_rejected(): void
    {
        $this->expectExceptionMessage('Call requiresOtp() last');

        Livewire::test(ActionsPage::class)->mountAction('wrongOrderWhen');
    }
}
