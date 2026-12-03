<?php

namespace Jtargosz\FilamentActionOtp\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        foreach (glob(__DIR__.'/../../lang/*/filament-action-otp.php') ?: [] as $file) {
            yield basename(dirname($file)) => [$file];
        }
    }

    #[DataProvider('locales')]
    public function test_locale_matches_english_keys_and_placeholders(string $file): void
    {
        /** @var array<string, string> $en */
        $en = require __DIR__.'/../../lang/en/filament-action-otp.php';
        /** @var array<string, string> $lines */
        $lines = require $file;

        $this->assertSame(array_keys($en), array_keys($lines));

        foreach ($lines as $key => $text) {
            preg_match_all('/:[a-z]+/', $en[$key], $expected);
            preg_match_all('/:[a-z]+/', $text, $actual);

            $this->assertSame($expected[0], $actual[0], "Placeholders differ for {$key}.");
        }
    }

    public function test_all_core_locales_are_present(): void
    {
        $this->assertCount(8, iterator_to_array(self::locales()));
    }
}
