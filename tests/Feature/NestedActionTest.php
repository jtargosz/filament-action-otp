<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\NestedActionsTable;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\Post;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * A second modal opened from a protected one, such as "create option" of a
 * Select. Filament renders all open modals again then, so the code field of
 * the first one must keep reading its own action.
 */
class NestedActionTest extends TestCase
{
    public function test_the_code_field_of_a_record_action_stays_with_it(): void
    {
        $post = Post::query()->create(['title' => 'First']);

        $page = Livewire::test(NestedActionsTable::class)
            ->mountAction(TestAction::make('retag')->table($post));

        $this->createOption($page);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['retag:Fresh']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_the_code_field_of_a_bulk_action_stays_with_it(): void
    {
        $posts = [Post::query()->create(['title' => 'First']), Post::query()->create(['title' => 'Second'])];

        $page = Livewire::test(NestedActionsTable::class)
            ->selectTableRecords(array_map(fn (Post $post) => $post->getKey(), $posts))
            ->mountAction(TestAction::make('move')->table()->bulk());

        $this->createOption($page);

        $page->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['move:Fresh']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    /**
     * Opens "create option" on top of the mounted action, renders the first
     * modal as Filament does then, and saves the new option.
     */
    private function createOption(Testable $page): void
    {
        $page->mountAction(TestAction::make('createOption')->schemaComponent('category', schema: 'mountedActionSchema0'));

        // The test helpers do not render the modals below the last one.
        $html = $page->instance()->getSchema('mountedActionSchema0')->toHtml();

        $this->assertStringContainsString('We sent a verification code to a***@example.com.', $html);
        $this->assertStringNotContainsString('No active code', $html);

        $page->setActionData(['name' => 'Fresh'])->callMountedAction();
    }
}
