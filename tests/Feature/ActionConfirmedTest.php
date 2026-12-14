<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Jtargosz\FilamentActionOtp\Events\ActionConfirmed;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\PostsTable;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

class ActionConfirmedTest extends TestCase
{
    public function test_a_verified_record_action_is_announced(): void
    {
        Event::fake([ActionConfirmed::class]);

        $post = Post::query()->create(['title' => 'First']);

        Livewire::test(PostsTable::class)
            ->callAction(TestAction::make('delete')->table($post), ['otp_code' => self::CODE]);

        Event::assertDispatchedTimes(ActionConfirmed::class, 1);
        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => $event->user->is($this->user)
            && $event->identifier === 'ann@example.com'
            && $event->livewire === PostsTable::class
            && $event->action === 'delete'
            && $event->recordKey === (string) $post->getKey()
            && $event->model === Post::class
            && ! $event->bulk
            && ! $event->remembered
            && $event->purpose === FilamentActionOtp::purpose(PostsTable::class, 'delete', $post->getKey()));
    }

    public function test_a_verified_bulk_action_is_announced(): void
    {
        Event::fake([ActionConfirmed::class]);

        $posts = collect(['A', 'B'])->map(fn (string $title) => Post::query()->create(['title' => $title]));

        Livewire::test(PostsTable::class)
            ->selectTableRecords($posts->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk(), ['otp_code' => self::CODE]);

        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => $event->bulk
            && $event->recordKey === null
            && $event->purpose === FilamentActionOtp::purpose(PostsTable::class, 'delete', bulk: true));
    }

    public function test_a_remembered_pass_is_announced_as_remembered(): void
    {
        Event::fake([ActionConfirmed::class]);

        Livewire::test(ActionsPage::class)
            ->callAction('remember', ['otp_code' => self::CODE])
            ->callAction('remember')
            ->assertSet('calls', ['remember', 'remember']);

        Event::assertDispatchedTimes(ActionConfirmed::class, 2);
        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => ! $event->remembered);
        Event::assertDispatched(ActionConfirmed::class, fn (ActionConfirmed $event): bool => $event->remembered
            && $event->recordKey === null
            && $event->model === null);
    }

    public function test_a_wrong_code_is_not_announced(): void
    {
        Event::fake([ActionConfirmed::class]);

        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        Event::assertNotDispatched(ActionConfirmed::class);
    }

    public function test_a_call_without_a_code_is_not_announced(): void
    {
        Event::fake([ActionConfirmed::class]);

        $page = Livewire::test(ActionsPage::class)
            ->callAction('pay', ['amount' => 100])
            ->callAction('off')
            ->mountAction('pay')
            ->setActionData(['amount' => 5000])
            ->callMountedAction()
            ->assertActionHalted('pay');

        Event::assertNotDispatched(ActionConfirmed::class);

        $page->setActionData(['amount' => 5000, 'otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['before', 'pay:100', 'off', 'before', 'pay:5000']);

        Event::assertDispatchedTimes(ActionConfirmed::class, 1);
    }

    public function test_listeners_run_before_the_action(): void
    {
        $post = Post::query()->create(['title' => 'First']);
        $existed = null;

        Event::listen(ActionConfirmed::class, function () use ($post, &$existed): void {
            $existed = Post::query()->whereKey($post->getKey())->exists();
        });

        Livewire::test(PostsTable::class)
            ->callAction(TestAction::make('delete')->table($post), ['otp_code' => self::CODE]);

        $this->assertTrue($existed);
        $this->assertModelMissing($post);
    }

    public function test_the_event_survives_serialization_for_queued_listeners(): void
    {
        $event = new ActionConfirmed($this->user, 'ann@example.com', PostsTable::class, 'delete', '7', Post::class, false, false, 'purpose');

        $restored = unserialize(serialize($event));

        $this->assertInstanceOf(ActionConfirmed::class, $restored);
        $this->assertTrue($restored->user->is($this->user));
        $this->assertSame('7', $restored->recordKey);
    }
}
