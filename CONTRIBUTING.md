# Contributing

Bug reports and small focused pull requests are welcome.

Before opening a pull request, run:

```bash
vendor/bin/pint
vendor/bin/phpstan analyse
vendor/bin/phpunit
```

New user-facing strings need a key in every file under `lang/`. `tests/Unit/TranslationsTest.php` checks that.
