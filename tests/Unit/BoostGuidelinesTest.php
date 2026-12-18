<?php

namespace Jtargosz\FilamentActionOtp\Tests\Unit;

use Illuminate\Support\Facades\Blade;
use Jtargosz\FilamentActionOtp\Tests\TestCase;

/**
 * Laravel Boost renders resources/boost/guidelines/core.blade.php with Blade
 * on boost:install. The snippets must come out as written.
 */
class BoostGuidelinesTest extends TestCase
{
    private function rendered(): string
    {
        $path = __DIR__.'/../../resources/boost/guidelines/core.blade.php';

        $this->assertFileExists($path);

        return Blade::render((string) file_get_contents($path));
    }

    public function test_guidelines_render_with_blade(): void
    {
        $text = $this->rendered();

        $this->assertStringNotContainsString('@verbatim', $text);
        $this->assertStringNotContainsString('@endverbatim', $text);

        foreach ([
            '->requiresOtp()',
            'rememberFor: 300',
            'when: fn (array $data)',
            'ActionOtpPlugin::make()',
            '->protect([',
            'use RequiresOtpConfirmation;',
            'ActionConfirmed $event',
            '"Confirmed {$event->action} with a one-time code"',
            "ActionOtp::fake('123456')",
            "['otp_code' => '123456']",
            '->authenticatorApp()',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_every_snippet_is_closed(): void
    {
        $text = $this->rendered();

        $this->assertSame(substr_count($text, '<code-snippet'), substr_count($text, '</code-snippet>'));
        $this->assertGreaterThanOrEqual(6, substr_count($text, '<code-snippet'));
    }
}
