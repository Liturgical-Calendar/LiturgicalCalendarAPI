<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Scripts;

/**
 * Runs a copy of a script from `scripts/` out of a sandbox of the test's own: the script, and a link to vendor/, but no
 * developer .env files. The child gets only PATH and HOME; the settings a test passes reach it through the sandbox's `.env.local`,
 * because the PHP CLI does not fill `$_ENV` from the process environment (`variables_order`), only the script's Dotenv does.
 */
trait RunsMintScript
{
    private ?string $sandbox = null;

    /** @var list<string> */
    private array $sandboxScripts = [];

    protected function tearDown(): void
    {
        if ($this->sandbox !== null && str_starts_with(basename($this->sandbox), 'litcal-mint-script-')) {
            // unlink() removes the link itself, never the vendor/ folder it points to.
            @unlink($this->sandbox . '/vendor');
            @unlink($this->sandbox . '/.env.local');
            foreach ($this->sandboxScripts as $script) {
                @unlink($this->sandbox . '/scripts/' . $script);
            }
            @rmdir($this->sandbox . '/scripts');
            @rmdir($this->sandbox);
        }
        $this->sandbox        = null;
        $this->sandboxScripts = [];
        parent::tearDown();
    }

    /**
     * A value as phpdotenv reads it back unchanged: double-quoted, with the characters it treats specially (backslash,
     * double quote, and `$` which starts a variable reference) escaped by a backslash.
     */
    private static function dotenvValue(string $value): string
    {
        return '"' . addcslashes($value, '\\"$') . '"';
    }

    /**
     * @param list<string>          $args the script's arguments, one per element (no shell is involved)
     * @param array<string, string> $settings written to the sandbox's .env.local, for example DB_* settings
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runMintScript(string $scriptName, array $args, array $settings = []): array
    {
        $projectRoot = dirname(__DIR__, 2);
        $script      = $projectRoot . '/scripts/' . $scriptName;
        self::assertFileExists($script);

        if ($this->sandbox === null) {
            $sandbox = sys_get_temp_dir() . '/litcal-mint-script-' . bin2hex(random_bytes(6));
            self::assertTrue(mkdir($sandbox . '/scripts', 0700, true));
            $this->sandbox = $sandbox;
            self::assertTrue(symlink($projectRoot . '/vendor', $sandbox . '/vendor'));
        }
        if (!in_array($scriptName, $this->sandboxScripts, true)) {
            self::assertTrue(copy($script, $this->sandbox . '/scripts/' . $scriptName));
            $this->sandboxScripts[] = $scriptName;
        }

        if ($settings !== []) {
            $lines = [];
            foreach ($settings as $name => $value) {
                $lines[] = $name . '=' . self::dotenvValue($value);
            }
            self::assertNotFalse(file_put_contents($this->sandbox . '/.env.local', implode("\n", $lines) . "\n"));
        }

        $env = [
            'PATH' => getenv('PATH') === false ? '/usr/bin:/bin' : getenv('PATH'),
            'HOME' => getenv('HOME') === false ? sys_get_temp_dir() : getenv('HOME'),
        ];

        $process = proc_open(
            [PHP_BINARY, $this->sandbox . '/scripts/' . $scriptName, ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $env
        );
        self::assertIsResource($process, 'could not start the mint script');

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['stdout' => $stdout, 'stderr' => $stderr, 'exitCode' => proc_close($process)];
    }
}
