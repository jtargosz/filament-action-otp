# Changelog

## 1.0.0 - 2026-11-30

- First release for Filament 4 and 5, Laravel 12 and 13, PHP 8.3 to 8.5
- `->requiresOtp(?int $rememberFor = null)` on any Filament action: code sent on mount, code field with one-time-code autofill and a resend link, verified before the action runs
- Separate code per record for record actions, bulk and export actions supported, the action's own form kept
- `FilamentActionOtp::userUsing()`, `identifyUsing()` and `notifyUsing()`
- Translations: en, pl, de, es, fr, it, nl, pt
