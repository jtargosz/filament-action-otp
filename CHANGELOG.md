# Changelog

## 1.4.2 - 2026-12-31

Fixes:
- Opening a second modal from a protected action, such as "create option" of a Select, no longer fails with an error for a bulk action with a `when:` condition on `$records`. The code field of the first modal read the action of the second one, so it also said that no code was pending

## 1.4.1 - 2026-12-29

Fixes:
- The label of the authenticator app field fits on one line next to "Send me a code instead" in the default modal width. English, German and French labels were longer and wrapped. The English label is now "Authenticator app code"

## 1.4.0 - 2026-12-18

Added:
- `ActionOtpPlugin::make()->authenticatorApp()` lets users who set up an authenticator app for the multi-factor login of the panel confirm with a code from the app, in action modals and on the confirm page. No code is sent. A "Send me a code instead" link sends one as before. The app of Filament's multi-factor login is used first, then the one of Fortify's two-factor login. Both reject a code that was already used. Users without an app get a sent code, and panels without the option work as before
- `FilamentActionOtp::authenticatorUsing(fn (User $user) => ...)` sets the check for the app yourself, also for actions outside panels
- `ActionConfirmed` has a `method`: `code` for a sent code, `app` for a code of the app, null when `rememberFor` skipped the code. It is the last constructor argument, with a default
- Translations of the new texts in all 8 languages

Changed:
- Requires laravel-action-otp 2.6, which adds `verifyWith()`. Codes of the app and sent codes share its lockout

## 1.3.1 - 2026-12-15

Security fixes:
- A protected page or resource that is already open stops working once its confirmation expires. Its Livewire requests now check the confirmation too, as the starter kits do with `RequirePassword`. Before, the timeout only applied when the page was opened
- A protected resource joins the global search only while the confirmation lasts. Before, the global search listed its records without a code
- The README and Boost example of `protect()` lists `ForceDeleteBulkAction` and `ExportBulkAction`. They extend `BulkAction`, not the record actions, so the old example left the permanent bulk delete and the bulk export without a code
- A remembered action confirmation (`rememberFor`) counts only in the panel where the code was typed. Before, two panels that show the same page or resource class shared it. A pending code still works in both panels. Confirmations remembered before the update are asked for again once

Fixes:
- The confirm page sends the code once it loads in the browser, not when the server renders it. In SPA mode with prefetching, hovering a link to a protected page fetched the confirm page in the background and emailed a code the user had not asked for. Browser preloads did the same. Tests that open the confirm page with `Livewire::test(ConfirmOtp::class)` call `sendCode()` first
- `protect()` keeps the settings of an action that calls `requiresOtp()` itself, in the `setUp()` of a subclass or in a `configureUsing()` of the app. Before, `protect(rememberFor: ...)` replaced a stricter setting
- `protect()` leaves actions without an `action()` closure as they are, such as `ViewAction`. Before, every page that showed one stopped with a `LogicException`
- A page or resource with `RequiresOtpConfirmation` in a panel without `ActionOtpPlugin` stops with a `LogicException` when it is opened. Before, route registration threw, which took down the whole app
- The README says that `fillForm()`, `form()` and `infolist()` after `requiresOtp()` also replace the code check, that `when` conditions must not rely only on data the browser controls, and that `ActionConfirmed` listeners run inside the database transaction of the action
- CI also runs the tests without `filament/filament` (actions only, no panels) and the PHPStan extension tests on PHPStan 1.12

## 1.3.0 - 2026-12-14

Added:
- `requiresOtp(when: ...)` asks for a code only when a condition holds, for example for important records, for bulk actions on more than a few rows or for amounts above a limit. The closure gets the usual action injections (`$record`, `$records`, `$data`, `$arguments`). When the condition holds only once the form is submitted, the modal sends the code and stays open, before `before()` hooks and the action run. `when: false` leaves the action as it is
- PHPStan extension: `requiresOtp()` is known with its parameters and returns the class it was called on, so `DeleteAction::make()->requiresOtp()` stays a `DeleteAction`. With `phpstan/extension-installer` it loads by itself, otherwise include `vendor/jtargosz/filament-action-otp/extension.neon`
- `Jtargosz\FilamentActionOtp\Events\ActionConfirmed` is dispatched when a protected action passed the code check and is about to run, after a correct code or within a remembered confirmation. It carries the user, the identifier, the Livewire component, the action name, the record key, the model class, `bulk`, `remembered` and the purpose, for an audit log
- Page and resource protection: with `ActionOtpPlugin::make()` in the panel, a page or resource that uses `RequiresOtpConfirmation` opens only after a code typed on a confirm page. The confirmation lasts `confirmationTimeout()` seconds (default: `confirm_timeout` of laravel-action-otp, 900), and a page or resource can set its own with `protected static ?int $otpConfirmationTimeout`. JSON requests get 423. Needs `filament/filament`, which is now suggested; actions alone still work without it
- `ActionOtpPlugin::make()->protect([DeleteAction::class, ...], rememberFor: ...)` adds `requiresOtp()` to every action of these classes in the panel, also to subclasses. An action can call `->requiresOtp()` with its own settings or `->requiresOtp(when: false)` to need no code. An action whose chain replaces `action()`, `schema()` or `mountUsing()` afterwards stops with a `LogicException` instead of running without a code
- Calling `requiresOtp()` twice wraps the action once, with the settings of the last call
- Laravel Boost guidelines in `resources/boost/guidelines/core.blade.php`, loaded by `php artisan boost:install`

## 1.2.1 - 2026-12-12

- Requires laravel-action-otp 2.4.1, which fixes two rollback bugs that a Filament action with `databaseTransaction()` can hit: with a `failover` cache store that lists the database store first, a rolled back action undid wrong tries, the lockout and used codes, and a failed delivery left the send cooldown behind, so "Send a new code" was blocked
- GitHub Actions are pinned to commit SHAs, and Dependabot waits 7 days before proposing a new version

## 1.2.0 - 2026-12-11

- Laravel 11 support (11.57 or later, PHP 8.3 and 8.4, Filament 4 and 5). Laravel 11 gets no security fixes since March 12, 2026, so upgrade when you can
- Requires laravel-action-otp 2.4, which adds Laravel 11 and fixes two rollback bugs with the database cache store on Laravel 12 and 13: a wrong try made in a nested transaction that committed was lost when the outer transaction rolled back, and a rollback could run the after-commit callbacks of the rolled back transaction

## 1.1.0 - 2026-12-09

Security fixes:

- Record, bulk and header actions get separate codes and remembered confirmations, even when they share a name. With `rememberFor` on `DeleteAction` and `DeleteBulkAction`, confirming one row no longer skips the code of the bulk delete, and a header `ExportAction` no longer shares its pending code with an `ExportBulkAction`
- Pending codes and remembered confirmations in the session belong to the user they were sent to. Another user on the same session (impersonation, a login without a new session) needs their own code

Fixes:

- Create and edit actions that get their form from the page (resource pages with modal forms, relation managers) keep their modal instead of turning into a confirmation modal
- When the send cooldown or the lockout of the core package holds a code back, the notification asks to wait and use "Send a new code", and the field says there is no active code. Before, they said "Too many attempts" and "We sent a verification code"
- "Send a new code" extends the lifetime the field shows along with the new code
- The modal names a masked destination only when the code goes there: not when a `notifyUsing()` notifiable routes elsewhere, and a numeric identifier such as a user id is no longer shown as a phone number
- README: the cache holds the notifiable (by default the user model), not only a marker
- `filament/schemas` is a direct dependency, and `launch/` is left out of the package archive
- Requires laravel-action-otp 2.3: wrong codes count and used codes stay used when the action runs in a database transaction that rolls back, codes work with `cache.serializable_classes` set to `false` (Laravel 13 skeleton), and pending records are encrypted in the cache

Upgrade notes:

- Codes and remembered confirmations from 1.0.0 are not read after the upgrade, so a modal that is open during the deploy needs a new code
- Tests that read the code of a bulk action pass `bulk: true`: `FilamentActionOtp::purpose(ListCustomers::class, 'delete', bulk: true)`. Record purposes now contain `:record:`, which matters only if you compare purpose strings yourself
- New translation keys `no_code` and `retry`. Published translation files fall back to the package for them

## 1.0.0 - 2026-11-30

- First release for Filament 4 and 5, Laravel 12 and 13, PHP 8.3 to 8.5
- `->requiresOtp(?int $rememberFor = null)` on any Filament action: code sent on mount, code field with one-time-code autofill and a resend link, verified before the action runs
- Separate code per record for record actions, bulk and export actions supported, the action's own form kept
- `FilamentActionOtp::userUsing()`, `identifyUsing()` and `notifyUsing()`
- Translations: en, pl, de, es, fr, it, nl, pt
