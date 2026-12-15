<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Filament\Facades\Filament;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\PanelTestCase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;

/**
 * Two panels can show the same page class. A remembered confirmation counts
 * only in the panel where the code was typed.
 */
#[Group('panel')]
class SharedPanelsTest extends PanelTestCase
{
    public function test_a_remembered_confirmation_belongs_to_the_panel(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ActionsPage::class)
            ->callAction('remember', ['otp_code' => self::CODE])
            ->callAction('remember')
            ->assertSet('calls', ['remember', 'remember']);

        Filament::setCurrentPanel('plain');

        Livewire::test(ActionsPage::class)
            ->mountAction('remember')
            ->callMountedAction()
            ->assertHasActionErrors(['otp_code'])
            ->assertSet('calls', []);

        $this->otp->assertSentTimes(OtpConfirmation::class, 2);
    }

    public function test_a_pending_code_works_in_either_panel(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::test(ActionsPage::class)->mountAction('remember');

        Filament::setCurrentPanel('plain');

        Livewire::test(ActionsPage::class)
            ->callAction('remember', ['otp_code' => self::CODE])
            ->assertSet('calls', ['remember']);

        $this->otp->assertSentTimes(OtpConfirmation::class, 1);
    }
}
