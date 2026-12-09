<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Bus;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ManagePostsTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\PostsTable;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

class RecordsTest extends TestCase
{
    public function test_record_action_needs_the_code_of_that_record(): void
    {
        $first = Post::query()->create(['title' => 'First']);
        $second = Post::query()->create(['title' => 'Second']);

        $table = Livewire::test(PostsTable::class)
            ->mountAction(TestAction::make('delete')->table($first));

        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, $identifier, string $purpose) => $purpose === FilamentActionOtp::purpose(PostsTable::class, 'delete', $first->getKey()));

        $table->unmountAction()
            ->mountAction(TestAction::make('delete')->table($second))
            ->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($second);

        $table->setActionData(['otp_code' => $this->codeFor(PostsTable::class, 'delete', $second->getKey())])
            ->callMountedAction();

        $this->assertModelMissing($second);
        $this->assertModelExists($first);
    }

    public function test_code_sent_for_one_record_does_not_delete_another(): void
    {
        $first = Post::query()->create(['title' => 'First']);
        $second = Post::query()->create(['title' => 'Second']);

        // Random codes, so each record gets a different one.
        $this->otp = ActionOtp::fake();

        $table = Livewire::test(PostsTable::class)->mountAction(TestAction::make('delete')->table($first));
        $firstCode = $this->codeFor(PostsTable::class, 'delete', $first->getKey());

        $table->unmountAction()
            ->mountAction(TestAction::make('delete')->table($second));

        $this->assertNotSame($firstCode, $this->codeFor(PostsTable::class, 'delete', $second->getKey()));

        $table->setActionData(['otp_code' => $firstCode])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($second);
        $this->assertModelExists($first);
    }

    public function test_bulk_action(): void
    {
        $posts = collect(['A', 'B', 'C'])->map(fn (string $title) => Post::query()->create(['title' => $title]));

        Livewire::test(PostsTable::class)
            ->selectTableRecords($posts->take(2)->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk(), ['otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        $this->assertSame(3, Post::query()->count());

        Livewire::test(PostsTable::class)
            ->selectTableRecords($posts->take(2)->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk(), ['otp_code' => self::CODE]);

        $this->assertSame(['C'], Post::query()->pluck('title')->all());
    }

    public function test_export_action_keeps_its_own_form(): void
    {
        Bus::fake();
        Post::query()->create(['title' => 'First']);

        Livewire::test(PostsTable::class)
            ->mountAction(TestAction::make('export')->table())
            ->assertMountedActionModalSee('a***@example.com')
            ->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code']);

        $this->assertDatabaseCount('exports', 0);

        Livewire::test(PostsTable::class)
            ->callAction(TestAction::make('export')->table(), ['otp_code' => self::CODE]);

        $this->assertDatabaseCount('exports', 1);
    }

    public function test_header_and_bulk_actions_with_one_name_get_separate_codes(): void
    {
        $post = Post::query()->create(['title' => 'First']);

        Livewire::test(ManagePostsTable::class)
            ->mountAction(TestAction::make('export')->table())
            ->unmountAction()
            ->selectTableRecords([$post->getKey()])
            ->mountAction(TestAction::make('export')->table()->bulk());

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, $identifier, string $purpose) => $purpose === FilamentActionOtp::purpose(ManagePostsTable::class, 'export'));
        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, $identifier, string $purpose) => $purpose === FilamentActionOtp::purpose(ManagePostsTable::class, 'export', bulk: true));
    }

    public function test_edit_action_keeps_the_form_and_modal_of_the_page(): void
    {
        $post = Post::query()->create(['title' => 'First']);

        $table = Livewire::test(ManagePostsTable::class)
            ->mountAction(TestAction::make('edit')->table($post))
            ->assertActionDataSet(['title' => 'First'])
            ->assertMountedActionModalSee('a***@example.com');

        $this->assertFalse($table->instance()->getMountedAction()->isConfirmationRequired());

        $table->setActionData(['title' => 'Changed', 'otp_code' => self::CODE])
            ->callMountedAction();

        $this->assertSame('Changed', $post->refresh()->title);
    }
}
