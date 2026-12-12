# Filament Action OTP

<div class="filament-hidden">

[![Tests](https://github.com/jtargosz/filament-action-otp/actions/workflows/tests.yml/badge.svg)](https://github.com/jtargosz/filament-action-otp/actions)
[![Latest version](https://img.shields.io/packagist/v/jtargosz/filament-action-otp.svg)](https://packagist.org/packages/jtargosz/filament-action-otp)
[![Downloads](https://img.shields.io/packagist/dt/jtargosz/filament-action-otp.svg)](https://packagist.org/packages/jtargosz/filament-action-otp)
[![Filament 4 | 5](https://img.shields.io/badge/filament-4%20%7C%205-FDAE4B.svg)](https://filamentphp.com)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

![Deleting a record in a Filament panel: the modal asks for the one-time code before the delete runs](art/demo.gif)

</div>

**Confirm dangerous Filament actions with a one-time code.** Add `->requiresOtp()` to a delete, export or bulk action. The user gets a code by mail (or SMS), types it into the modal, and only then the action runs.

```php
DeleteAction::make()->requiresOtp()
```

Filament's built-in MFA protects the login. This plugin protects single actions after login: deleting records, exporting customer data, refunding an order.

> Built on [laravel-action-otp](https://github.com/jtargosz/laravel-action-otp), which handles code generation, expiry, attempt lockout, send cooldown and the translated mail. Use it directly for OTP flows outside Filament: registration, password reset, login 2FA.

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 11.57 or later, 12 or 13. Laravel 11 works with PHP 8.3 and 8.4 and gets no security fixes since March 12, 2026, so upgrade when you can.
- Filament 4 or 5
- A persistent cache driver (file, database, redis). The array driver loses codes between requests.

## Install

```bash
composer require jtargosz/filament-action-otp
```

That's it. The code is sent with the default mail of `laravel-action-otp`. To change it, publish its config: `php artisan vendor:publish --tag=action-otp-config`.

## Usage

Call `requiresOtp()` last in the chain:

```php
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;

public function table(Table $table): Table
{
    return $table
        ->headerActions([
            ExportAction::make()->exporter(CustomerExporter::class)->requiresOtp(),
        ])
        ->recordActions([
            DeleteAction::make()->requiresOtp(),
        ])
        ->toolbarActions([
            DeleteBulkAction::make()->requiresOtp(),
        ]);
}
```

It works on any action with an `action()` closure:

```php
Action::make('refund')
    ->schema([TextInput::make('reason')->required()])
    ->action(fn (Order $record, array $data) => $record->refund($data['reason']))
    ->requiresOtp();
```

What happens:

1. Opening the modal sends a code to the logged-in user. Reopening it does not send another one while the code is valid. Within the send cooldown of the core package no code goes out: the modal says so, and "Send a new code" works once the cooldown is over.
2. The modal shows the action's own form (if any) plus a code field with one-time-code autofill and a "Send a new code" link.
3. A wrong code is a field error and counts as an attempt. An error in another field keeps the code.
4. The correct code is consumed and the action runs once.

A record action gets a separate code per record, so a code sent for one row never deletes another. Record, bulk and header actions never share a code, even with the same name (`DeleteAction` and `DeleteBulkAction` are both called `delete`).

### Remember the confirmation

Skip the code for the same action for a while, for example when deleting several rows one by one:

```php
DeleteAction::make()->requiresOtp(rememberFor: 300) // seconds
```

The confirmation is remembered per user, action and session, not per record. Record, bulk and header actions are remembered separately, so confirming one row does not unlock the bulk delete. Without `rememberFor` every call needs a new code.

### Call it last

`requiresOtp()` wraps the action's `action()`, `schema()` and `mountUsing()`. Calling one of these after it would remove the code check, so the plugin throws a `LogicException` when the action opens. Wizard actions are not supported.

## Who gets the code

By default the current user: `getEmailForVerification()`, then `getAuthIdentifier()` as the identifier, and the user itself as the notifiable. Change it in a service provider:

```php
use Jtargosz\FilamentActionOtp\FilamentActionOtp;

FilamentActionOtp::identifyUsing(fn (User $user) => $user->phone);
FilamentActionOtp::notifyUsing(fn (User $user) => Notification::route('vonage', $user->phone));
FilamentActionOtp::userUsing(fn () => Filament::auth()->user()); // default: auth()->user(), then the panel guard
```

The modal names the destination in masked form (`a***@example.com`, `***200`) only when the code goes to the identifier: always with the default notifiable, and with `notifyUsing()` when one of the notifiable's routes is the identifier, as in the example above. Otherwise it says "We sent you a verification code."

For SMS, point the `notification` config of the core package at your SMS notification, see [Notifications and SMS](https://github.com/jtargosz/laravel-action-otp#notifications-and-sms).

## Settings

Code length, format, lifetime, attempts and cooldown come from `config/action-otp.php` of the core package. Throttling is per user identifier across all actions.

## Testing

`ActionOtp::fake()` records the codes instead of sending them:

```php
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\FilamentActionOtp\OtpConfirmation;

public function test_deleting_a_customer_needs_the_code(): void
{
    ActionOtp::fake('123456');
    $customer = Customer::factory()->create();

    Livewire::test(ListCustomers::class)
        ->callAction(TestAction::make('delete')->table($customer), ['otp_code' => '123456']);

    ActionOtp::assertSent(OtpConfirmation::class);
    $this->assertModelMissing($customer);
}
```

For random codes use `ActionOtp::fake()` and `ActionOtp::codeFor($email, FilamentActionOtp::purpose(ListCustomers::class, 'delete', $customer->getKey()))`. For a bulk action pass `bulk: true` instead of the record key.

## Translations

`en`, `pl`, `de`, `es`, `fr`, `it`, `nl` and `pt`. Publish with `php artisan vendor:publish --tag=filament-action-otp-lang`.

## Security

- Codes are bound to the browser session, the user and the action (and record), and compared in constant time.
- Wrong codes count toward the lockout of the core package (`max_attempts`, `throttle_seconds`).
- The action itself runs in the request that verifies the code, so it never waits in the cache. The pending code does, with a marker action and the notifiable (by default the user model), encrypted with `APP_KEY` by the core package. It stays for up to `ttl_minutes` plus `expired_grace_minutes` (20 minutes by default). To cache only an address, return a route from `notifyUsing()`, for example `Notification::route('mail', $user->email)`. The mail is then sent in the app locale.
- Wrong codes still count, and a used code stays used, when the action runs in a database transaction that rolls back (`$panel->databaseTransactions()`).

Report vulnerabilities privately, see [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
