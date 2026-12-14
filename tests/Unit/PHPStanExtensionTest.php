<?php

namespace Jtargosz\FilamentActionOtp\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

/**
 * Runs PHPStan on small files that call requiresOtp(), with and without extension.neon.
 */
class PHPStanExtensionTest extends TestCase
{
    public function test_the_extension_knows_the_macro_and_returns_the_called_class(): void
    {
        $this->assertSame([], $this->analyse('usage.php', withExtension: true));
    }

    public function test_without_the_extension_the_macro_is_unknown(): void
    {
        $errors = $this->analyse('usage.php', withExtension: false);

        $this->assertNotEmpty($errors);
        $this->assertStringContainsString('Call to an undefined method Filament\Actions\DeleteAction::requiresOtp()', $errors[0]);
    }

    public function test_a_wrong_argument_is_reported(): void
    {
        $errors = $this->analyse('wrong-argument.php', withExtension: true);

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('$rememberFor', $errors[0]);
        $this->assertStringContainsString('expects int|null', $errors[0]);
    }

    /**
     * @return list<string>
     */
    private function analyse(string $fixture, bool $withExtension): array
    {
        $root = dirname(__DIR__, 2);
        $tmp = sys_get_temp_dir().'/fao-phpstan-'.bin2hex(random_bytes(6));
        mkdir($tmp);

        $includes = $withExtension ? "includes:\n    - {$root}/extension.neon\n" : '';
        file_put_contents("{$tmp}/phpstan.neon", $includes."parameters:\n    level: 8\n    tmpDir: {$tmp}/cache\n");

        $process = new Process([
            PHP_BINARY, "{$root}/vendor/bin/phpstan", 'analyse', '--no-progress', '--error-format=json', '--memory-limit=1G',
            '-c', "{$tmp}/phpstan.neon", "{$root}/tests/PHPStan/fixtures/{$fixture}",
        ], $root);
        $process->setTimeout(300);
        $process->run();

        $this->removeDirectory($tmp);

        $result = json_decode($process->getOutput(), true);

        $this->assertIsArray($result, 'PHPStan gave no JSON: '.$process->getOutput().$process->getErrorOutput());

        $messages = [];

        foreach ($result['files'] ?? [] as $file) {
            foreach ($file['messages'] as $message) {
                $messages[] = (string) $message['message'];
            }
        }

        foreach ($result['errors'] ?? [] as $error) {
            $messages[] = (string) $error;
        }

        return $messages;
    }

    private function removeDirectory(string $directory): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
