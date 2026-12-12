# Changelog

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
