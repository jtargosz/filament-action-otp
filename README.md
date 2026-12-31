# Filament Action OTP

<div class="filament-hidden">

[![Tests](https://github.com/jtargosz/filament-action-otp/actions/workflows/tests.yml/badge.svg)](https://github.com/jtargosz/filament-action-otp/actions)
[![Latest version](https://img.shields.io/packagist/v/jtargosz/filament-action-otp.svg)](https://packagist.org/packages/jtargosz/filament-action-otp)
[![Downloads](https://img.shields.io/packagist/dt/jtargosz/filament-action-otp.svg)](https://packagist.org/packages/jtargosz/filament-action-otp)
[![Filament 4 | 5](https://img.shields.io/badge/filament-4%20%7C%205-FDAE4B.svg)](https://filamentphp.com)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/jtargosz/filament-action-otp/blob/main/LICENSE)

![Deleting a record in a Filament panel: the modal asks for the one-time code before the delete runs](art/demo.gif)

</div>

**Confirm dangerous Filament actions with a one-time code.** Add `->requiresOtp()` to a delete, export or bulk action. The user gets a code by mail (or SMS), types it into the modal, and only then the action runs.

```php
DeleteAction::make()->requiresOtp()
```

Filament's built-in MFA protects the login. This plugin protects single actions after login: deleting records, exporting customer data, refunding an order. Users who set up an authenticator app for the login can [confirm with its code](#codes-from-an-authenticator-app) instead of waiting for a mail. It can also guard whole pages and resources, like password confirmation but with a code, so users who sign in with a passkey, Socialite or SSO and have no password can confirm too.

> Built on [laravel-action-otp](https://github.com/jtargosz/laravel-action-otp), which handles code generation, expiry, attempt lockout, send cooldown and the translated mail. Use it directly for OTP flows outside Filament: registration, password reset, login 2FA.

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 11.57 or later, 12 or 13. Laravel 11 works with PHP 8.3 and 8.4 and gets no security fixes since March 12, 2026, so upgrade when you can.
- Filament 4 or 5. Actions need only `filament/actions`. The panel plugin (pages, resources and `protect()`) needs `filament/filament`.
- A persistent cache driver (file, database, redis). The array driver loses codes between requests.

## Install

```bash
composer require jtargosz/filament-action-otp
```

That's it for actions. The code is sent with the default mail of `laravel-action-otp`. To change it, publish its config: `php artisan vendor:publish --tag=action-otp-config`.

For pages, resources and `protect()`, also add the plugin to the panel:

```php
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(ActionOtpPlugin::make());
}
```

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

The confirmation is remembered per user, action, panel and session, not per record. Record, bulk and header actions are remembered separately, so confirming one row does not unlock the bulk delete. Without `rememberFor` every call needs a new code.

### Ask only when needed

`when` decides per call whether a code is needed:

```php
// Only for published posts
DeleteAction::make()->requiresOtp(when: fn (Post $record): bool => $record->is_published)

// Only for bulk deletes of more than 10 rows
DeleteBulkAction::make()->requiresOtp(when: fn (Collection $records): bool => $records->count() > 10)

// Only for refunds above a limit, from the modal form
Action::make('refund')
    ->schema([TextInput::make('amount')->numeric()->required()])
    ->action(fn (Order $record, array $data) => $record->refund($data['amount']))
    ->requiresOtp(when: fn (array $data): bool => ($data['amount'] ?? 0) > 1000)

// From a config flag
DeleteAction::make()->requiresOtp(when: config('app.confirm_deletes'))
```

The closure gets the usual action injections: `$record`, `$records`, `$data`, `$arguments`, `$livewire`. It is checked when the modal opens and again on submit. When it holds only once the form is submitted (the amount went up), the modal sends the code and stays open, before `before()` hooks and the action run. When it stops holding, the action runs without a code. `when: false` leaves the action without a code.

The form data and `$arguments` come from the browser, so a user can change them before submitting. Base the condition on data the action then really uses, as in the refund example: the amount that decides about the code is the amount that is refunded. Do not let a hidden field or an argument alone decide.

### Call it last

`requiresOtp()` wraps the action's `action()`, `schema()` and `mountUsing()`, and with a `when` closure also `before()`. `fillForm()` sets `mountUsing()`, and `form()` and `infolist()` set `schema()`. Calling one of these after it would remove the code check, so the plugin throws a `LogicException` when the action opens. Wizard actions are not supported.

## Protect every delete action in a panel

Instead of adding `requiresOtp()` to each action, cover action classes for the whole panel:

```php
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;

ActionOtpPlugin::make()
    ->protect([
        DeleteAction::class,
        DeleteBulkAction::class,
        ForceDeleteAction::class,
        ForceDeleteBulkAction::class,
        ExportAction::class,
        ExportBulkAction::class,
    ], rememberFor: 300)
```

Every action of these classes in this panel asks for a code, also subclasses, without changes in the resources. Other panels keep their actions as they are. List the bulk actions too: `DeleteBulkAction`, `ForceDeleteBulkAction` and `ExportBulkAction` extend `BulkAction`, not the record actions, so `DeleteAction::class` alone leaves bulk deletes without a code.

An action that calls `->requiresOtp()` itself keeps its own settings, also in the `setUp()` of a subclass or in a `configureUsing()` of the app. `->requiresOtp(when: false)` needs no code. An action without an `action()` closure, such as `ViewAction`, runs nothing, so `protect()` leaves it as it is.

`protect()` adds the check when an action is made, so the rest of its chain runs after it. Labels, notifications, `using()`, `before()` and `after()` are fine. A chain that replaces `action()`, `schema()` or `mountUsing()`, for example `DeleteAction::make()->action(...)`, would remove the check, so that action stops with a `LogicException` instead of running without a code. Add `->requiresOtp()` at the end of that chain.

In tests, boot the panel first, so its plugins run: `Filament::setCurrentPanel('admin'); Filament::bootCurrentPanel();`.

## Protect pages and resources

With the plugin in the panel, add the trait to a resource or page:

```php
use Jtargosz\FilamentActionOtp\RequiresOtpConfirmation;

class PayoutResource extends Resource
{
    use RequiresOtpConfirmation;

    protected static ?int $otpConfirmationTimeout = 300; // optional, seconds
}
```

Opening the resource (or page) shows a confirm page at `/admin/otp/confirm`, which sends a code once it loads in the browser. A refresh keeps the code, and a link prefetch in SPA mode sends none. After the right code the user lands on the page they opened. The confirmation lasts for the `$otpConfirmationTimeout` of the class, then the `confirmationTimeout()` of the plugin, then the `confirm_timeout` of laravel-action-otp (900 seconds). It is kept per user, panel and session. JSON requests get 423. Livewire requests of an open page check it too, so once it expires the page asks for a new code. A protected resource shows up in the global search only while the confirmation lasts.

Panels with multi-tenancy work too: the confirm page sits outside the tenant routes and returns to the tenant page. A confirmation counts for the whole panel, so switching tenants does not ask again.

![The confirm page of a protected resource: the code field, the address the code went to and a "Send a new code" link](art/page-confirm.png)

```php
ActionOtpPlugin::make()
    ->confirmationTimeout(600)
    ->routeUri('confirm-code')   // default: otp/confirm
    ->routeName('confirm-code')  // default: otp-confirm
```

A panel needs the plugin for its protected pages: without it, those pages stop with a `LogicException` that names `ActionOtpPlugin`, and the rest of the app keeps working. If the class overrides `getRouteMiddleware()`, that method replaces the one of the trait, so add `Jtargosz\FilamentActionOtp\Http\Middleware\EnsureOtpConfirmed::using($panel->getId(), $seconds)` there yourself.

Moving from [filament-password-confirmation](https://github.com/juliomotol/filament-password-confirmation): use `ActionOtpPlugin` instead of `FilamentPasswordConfirmationPlugin`, `RequiresOtpConfirmation` instead of `RequiresPasswordConfirmation`, and `$otpConfirmationTimeout` instead of `$passwordTimeout`.

## Codes from an authenticator app

Users who set up an authenticator app for the multi-factor login of the panel can confirm with a code from the app, and no code is sent:

```php
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Jtargosz\FilamentActionOtp\ActionOtpPlugin;

$panel
    ->multiFactorAuthentication([AppAuthentication::make()])
    ->plugin(ActionOtpPlugin::make()->authenticatorApp());
```

The modals of protected actions and the confirm page then ask for the code of the app. A "Send me a code instead" link sends a code as before, for a user who does not have the phone at hand. Users without an app get a sent code. Without `authenticatorApp()` nothing changes.

![A delete modal that asks for the code of the authenticator app, with a "Send me a code instead" link](art/authenticator-app.png)

- The app of Filament's multi-factor login is used first, then the one of Fortify's two-factor login (`laravel/fortify` with the `TwoFactorAuthenticatable` trait). Both reject a code that was already used, also one used to log in.
- The code is checked once, when the action runs. An error in another field of the form keeps it.
- Wrong codes of the app and wrong sent codes share the lockout of laravel-action-otp (`max_attempts`, `throttle_seconds`). An app accepts about three codes at a time, so guessing is easier than with a sent code. Lower `max_attempts` for actions that matter.
- Recovery codes are not accepted. Each one would be used up by a single action, and they are meant for getting back into the account.

For actions outside a panel, or another source of codes, set the check yourself. It gets the typed code and must reject codes that were already used:

```php
use Jtargosz\ActionOtp\Support\AuthenticatorApp;
use Jtargosz\FilamentActionOtp\FilamentActionOtp;

// AppServiceProvider::boot(). Null sends a code instead.
FilamentActionOtp::authenticatorUsing(fn (User $user) => AuthenticatorApp::fortify($user));
```

`authenticatorUsing()` turns the app on everywhere, also in panels without `authenticatorApp()`. Needs laravel-action-otp 2.6, which `composer update` installs.

## Audit log

`Jtargosz\FilamentActionOtp\Events\ActionConfirmed` is dispatched when a protected action passed the code check and is about to run, after a correct code or within a remembered confirmation. It is not dispatched for a wrong code or for a call that needs no code. With [spatie/laravel-activitylog](https://github.com/spatie/laravel-activitylog):

```php
use Illuminate\Support\Facades\Event;
use Jtargosz\FilamentActionOtp\Events\ActionConfirmed;

// AppServiceProvider::boot()
Event::listen(function (ActionConfirmed $event): void {
    activity('otp')
        ->causedBy($event->user)
        ->withProperties([
            'action' => $event->action,
            'model' => $event->model,
            'record' => $event->recordKey,
            'bulk' => $event->bulk,
            'remembered' => $event->remembered,
            'method' => $event->method,
        ])
        ->log("Confirmed {$event->action} with a one-time code");
});
```

The event carries the user, the identifier, the Livewire component class, the action name, the record key (null for bulk and header actions), the model class, `bulk`, `remembered`, the purpose and `method`: `code` for a sent code, `app` for a code of the authenticator app, null when `rememberFor` skipped the code. Listeners run before the action, so the record still exists. With `databaseTransaction()` on the action or the panel they run inside that transaction, so a log row a listener writes is rolled back when the action fails. For a bulk action the event does not list the records. The values are plain, so queued listeners work.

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

## PHPStan

The plugin ships a PHPStan extension (PHPStan 1.12 and 2), so `->requiresOtp()` is known with its parameters and returns the class it was called on: `DeleteAction::make()->requiresOtp()` stays a `DeleteAction`. With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) it loads by itself. Otherwise include it:

```neon
includes:
    - vendor/jtargosz/filament-action-otp/extension.neon
```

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

With `authenticatorApp()`, a test user with an app passes the current code of the app as `otp_code`, for example `app(\PragmaRX\Google2FA\Google2FA::class)->getCurrentOtp($secret)`. A test user without an app gets a sent code, as above.

To pass the confirm page of a protected page or resource in a test, call `sendCode()`, which the browser runs on load:

```php
use Jtargosz\FilamentActionOtp\Pages\ConfirmOtp;

Filament::setCurrentPanel('admin');

Livewire::test(ConfirmOtp::class)
    ->call('sendCode')
    ->fillForm(['code' => '123456'])
    ->call('confirm');

$this->get(CustomerResource::getUrl())->assertOk();
```

## Translations

`en`, `pl`, `de`, `es`, `fr`, `it`, `nl` and `pt`. Publish with `php artisan vendor:publish --tag=filament-action-otp-lang`. The confirm page uses the texts of laravel-action-otp.

## Security

- Codes are bound to the browser session, the user and the action (and record), and compared in constant time.
- Wrong codes count toward the lockout of the core package (`max_attempts`, `throttle_seconds`).
- The action itself runs in the request that verifies the code, so it never waits in the cache. The pending code does, with a marker action and the notifiable (by default the user model), encrypted with `APP_KEY` by the core package. It stays for up to `ttl_minutes` plus `expired_grace_minutes` (20 minutes by default). To cache only an address, return a route from `notifyUsing()`, for example `Notification::route('mail', $user->email)`. The mail is then sent in the app locale.
- Wrong codes still count, and a used code stays used, when the action runs in a database transaction that rolls back (`$panel->databaseTransactions()`).

Report vulnerabilities privately, see [SECURITY.md](https://github.com/jtargosz/filament-action-otp/blob/main/SECURITY.md).

## License

MIT. See [LICENSE](https://github.com/jtargosz/filament-action-otp/blob/main/LICENSE).
