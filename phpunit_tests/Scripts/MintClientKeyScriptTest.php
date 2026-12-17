<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Scripts;

use PHPUnit\Framework\TestCase;

/**
 * The script's own validation of `--key`, which runs before it touches any database: a key it refuses never reaches
 * {@see \LiturgicalCalendar\Api\Repositories\ClientKeyRepository::register()}.
 */
final class MintClientKeyScriptTest extends TestCase
{
    private const VALID_KEY = 'litclient_live_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /**
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runScript(string $key): array
    {
        $script = dirname(__DIR__, 2) . '/scripts/mint-client-key.php';
        self::assertFileExists($script);

        // An argument vector, not a shell line: the trailing LF reaches the script exactly as given. No database
        // settings are passed, so a key the script did not refuse would stop at "database is not configured" (or at
        // whatever the developer's .env files configure), never at the key error.
        $env     = [
            'PATH' => getenv('PATH') === false ? '/usr/bin:/bin' : getenv('PATH'),
            'HOME' => getenv('HOME') === false ? sys_get_temp_dir() : getenv('HOME'),
        ];
        $process = proc_open(
            [PHP_BINARY, $script, '--component=phpunit', '--version=1.0.0', '--key=' . $key],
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

    public function testAKeyFollowedByANewlineIsRefusedBeforeAnythingElse(): void
    {
        $result = $this->runScript(self::VALID_KEY . "\n");

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--key is not a well-formed client key', $result['stderr']);
        self::assertStringNotContainsString(self::VALID_KEY, $result['stdout'] . $result['stderr'], 'The key is never printed');
    }
}
