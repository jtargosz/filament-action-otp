<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Bus;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Note;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PlainNotesTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Panel\PlainPostsTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use LogicException;
use PHPUnit\Framework\Attributes\Group;

/**
 * ActionOtpPlugin::protect([...]) in the "admin" panel covers delete,
 * bulk delete, force delete and export actions that never call requiresOtp().
 */
#[Group('panel')]
class ProtectTest extends PanelTestCase
{
    public function test_a_record_delete_needs_a_code(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        $table = Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('delete')->table($post))
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($post);
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);

        $table->setActionData(['otp_code' => self::CODE])->callMountedAction();

        $this->assertModelMissing($post);
    }

    public function test_a_bulk_delete_needs_a_code(): void
    {
        $this->bootPanel('admin');
        $posts = collect(['A', 'B'])->map(fn (string $title) => Post::query()->create(['title' => $title]));

        $table = Livewire::test(PlainPostsTable::class)
            ->selectTableRecords($posts->pluck('id')->all())
            ->callAction(TestAction::make('delete')->table()->bulk())
            ->assertHasActionErrors(['otp_code']);

        $this->assertSame(2, Post::query()->count());

        $table->setActionData(['otp_code' => $this->otp->codeFor('ann@example.com', FilamentActionOtp::purpose(PlainPostsTable::class, 'delete', bulk: true))])
            ->callMountedAction();

        $this->assertSame(0, Post::query()->count());
    }

    public function test_a_force_delete_needs_a_code(): void
    {
        $this->bootPanel('admin');
        $note = Note::query()->create(['title' => 'Old']);
        $note->delete();

        $table = Livewire::test(PlainNotesTable::class)
            ->callAction(TestAction::make('forceDelete')->table($note))
            ->assertHasActionErrors(['otp_code']);

        $this->assertNotNull(Note::withTrashed()->find($note->getKey()));

        $table->setActionData(['otp_code' => self::CODE])->callMountedAction();

        $this->assertNull(Note::withTrashed()->find($note->getKey()));
    }

    public function test_an_export_needs_a_code(): void
    {
        Bus::fake();
        $this->bootPanel('admin');
        Post::query()->create(['title' => 'First']);

        Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('export')->table(), ['otp_code' => '000000'])
            ->assertHasActionErrors(['otp_code']);

        $this->assertDatabaseCount('exports', 0);

        Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('export')->table(), ['otp_code' => self::CODE]);

        $this->assertDatabaseCount('exports', 1);
    }

    public function test_an_explicit_call_replaces_the_protect_settings(): void
    {
        $this->bootPanel('admin');
        $first = Post::query()->create(['title' => 'First']);
        $second = Post::query()->create(['title' => 'Second']);

        $table = Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('deleteRemembered')->table($first), ['otp_code' => self::CODE]);

        $this->assertModelMissing($first);

        // rememberFor: 300 from the explicit call skips the second code.
        $table->callAction(TestAction::make('deleteRemembered')->table($second));

        $this->assertModelMissing($second);
        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_a_subclass_with_its_own_set_up_is_covered(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        $table = Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('archiveSubclass')->table($post))
            ->assertHasActionErrors(['otp_code']);

        $this->assertSame('First', $post->refresh()->title);

        $table->setActionData(['otp_code' => self::CODE])->callMountedAction();

        $this->assertSame('Archived by subclass', $post->refresh()->title);
    }

    public function test_an_action_without_an_action_closure_is_left_alone(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        // protect() used to throw here, because ViewAction has no action() closure.
        Livewire::test(PlainPostsTable::class)->assertSee($post->title);

        $this->otp->assertNothingSent();
    }

    public function test_an_action_that_calls_requires_otp_itself_keeps_its_settings(): void
    {
        $this->bootPanel('admin');
        $first = Post::query()->create(['title' => 'First']);
        $second = Post::query()->create(['title' => 'Second']);

        // protect() remembers for 300 seconds, the subclass asks every time.
        $table = Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('strictDelete')->table($first), ['otp_code' => self::CODE]);

        $this->assertModelMissing($first);

        $table->callAction(TestAction::make('strictDelete')->table($second))
            ->assertHasActionErrors(['otp_code']);

        $this->assertModelExists($second);
    }

    public function test_a_replaced_action_closure_is_rejected_when_the_modal_opens(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        try {
            Livewire::test(PlainPostsTable::class)
                ->callAction(TestAction::make('archive')->table($post), ['otp_code' => self::CODE]);

            $this->fail('The archive action ran without its code check.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('requiresOtp()', $exception->getMessage());
        }

        $this->assertSame('First', $post->refresh()->title);
    }

    public function test_a_chain_that_replaced_every_wrapper_is_stopped_before_it_runs(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        try {
            Livewire::test(PlainPostsTable::class)
                ->callAction(TestAction::make('replaced')->table($post), ['reason' => 'cleanup']);

            $this->fail('The replaced action ran without a code.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('protect()', $exception->getMessage());
        }

        $this->assertSame('First', $post->refresh()->title);
        $this->otp->assertNothingSent();
    }

    public function test_when_false_opts_an_action_out(): void
    {
        $this->bootPanel('admin');
        $post = Post::query()->create(['title' => 'First']);

        Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('unprotected')->table($post));

        $this->assertModelMissing($post);
        $this->otp->assertNothingSent();
    }

    public function test_a_panel_without_the_plugin_needs_no_code(): void
    {
        $this->bootPanel('plain');
        $post = Post::query()->create(['title' => 'First']);
        $other = Post::query()->create(['title' => 'Second']);

        Livewire::test(PlainPostsTable::class)
            ->callAction(TestAction::make('delete')->table($post))
            ->callAction(TestAction::make('archive')->table($other));

        $this->assertModelMissing($post);
        $this->assertSame('Archived', $other->refresh()->title);
        $this->otp->assertNothingSent();
    }

    private function bootPanel(string $id): void
    {
        Filament::setCurrentPanel($id);
        Filament::bootCurrentPanel();
    }
}
