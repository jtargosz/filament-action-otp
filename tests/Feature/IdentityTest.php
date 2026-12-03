<?php

namespace Jtargosz\FilamentActionOtp\Tests\Feature;

use Illuminate\Support\Facades\Notification;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\ActionsPage;
use Jtargosz\FilamentActionOtp\Tests\Fixtures\User;
use Jtargosz\FilamentActionOtp\Tests\TestCase;
use Livewire\Livewire;
use LogicException;

class IdentityTest extends TestCase
{
    public function test_default_identifier_is_the_email(): void
    {
        Livewire::test(ActionsPage::class)->mountAction('delete');

        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier, string $purpose) => $identifier === 'ann@example.com'
            && $purpose === FilamentActionOtp::purpose(ActionsPage::class, 'delete'));
    }

    public function test_resolvers_pick_identifier_and_notifiable(): void
    {
        $route = Notification::route('vonage', '+48500100200');

        FilamentActionOtp::identifyUsing(fn (User $user) => 'user-'.$user->getKey());
        FilamentActionOtp::notifyUsing(fn () => $route);

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalSee('We sent you a verification code.');

        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier) => $identifier === 'user-'.$this->user->getKey());

        Livewire::test(ActionsPage::class)
            ->callAction('delete', ['otp_code' => $this->otp->codeFor('user-'.$this->user->getKey(), FilamentActionOtp::purpose(ActionsPage::class, 'delete'))])
            ->assertSet('calls', ['delete']);
    }

    public function test_phone_identifiers_are_masked(): void
    {
        FilamentActionOtp::identifyUsing(fn () => '+48 500 100 200');

        Livewire::test(ActionsPage::class)
            ->mountAction('delete')
            ->assertMountedActionModalSee('***200');
    }

    public function test_user_resolver_overrides_the_guard(): void
    {
        $other = User::query()->create(['name' => 'Bob', 'email' => 'bob@example.com', 'password' => 'x']);

        FilamentActionOtp::userUsing(fn () => $other);

        Livewire::test(ActionsPage::class)->mountAction('delete');

        $this->otp->assertSent(OtpConfirmation::class, fn ($action, $message, string $identifier) => $identifier === 'bob@example.com');
    }

    public function test_guest_gets_a_clear_error(): void
    {
        auth()->logout();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('requiresOtp() needs a logged-in user');

        Livewire::test(ActionsPage::class)->mountAction('delete');
    }
}
