<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\SchemaActionsPage;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;

/**
 * requiresOtp() on actions of schema components, such as infolist entries,
 * sections and form fields.
 */
class SchemaActionsTest extends TestCase
{
    public function test_a_header_action_of_a_section(): void
    {
        Livewire::test(SchemaActionsPage::class)
            ->mountAction(TestAction::make('rotate')->schemaComponent('api', schema: 'content'))
            ->setActionData(['otp_code' => '000000'])
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->setActionData(['otp_code' => self::CODE])
            ->callMountedAction()
            ->assertSet('calls', ['rotate']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }

    public function test_a_hint_action_built_by_a_closure_with_a_second_modal(): void
    {
        $page = Livewire::test(SchemaActionsPage::class)
            ->mountAction(TestAction::make('reveal')->schemaComponent('apiKey', schema: 'content'))
            ->callAction(TestAction::make('resendOtp')->schemaComponent('otp_code', schema: 'mountedActionSchema0'))
            ->assertNotified('Code sent')
            ->mountAction(TestAction::make('createOption')->schemaComponent('reason', schema: 'mountedActionSchema0'));

        // The test helpers do not render the modals below the last one.
        $html = $page->instance()->getSchema('mountedActionSchema0')->toHtml();
        $this->assertStringContainsString('We sent a verification code to a***@example.com.', $html);

        $page->setActionData(['name' => 'Ticket'])
            ->callMountedAction()
            ->setActionData(['otp_code' => $this->codeFor(SchemaActionsPage::class, 'reveal')])
            ->callMountedAction()
            ->assertSet('calls', ['reveal:Ticket']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
    }
}
