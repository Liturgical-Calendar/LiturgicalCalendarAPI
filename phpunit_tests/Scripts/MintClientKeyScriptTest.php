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

    /** A project folder of the test's own: the script, and a link to vendor/, but no .env files. */
    private ?string $sandbox = null;

    protected function tearDown(): void
    {
        if ($this->sandbox !== null && str_starts_with(basename($this->sandbox), 'litcal-mint-script-')) {
            // unlink() removes the link itself, never the vendor/ folder it points to.
            @unlink($this->sandbox . '/vendor');
            @unlink($this->sandbox . '/scripts/mint-client-key.php');
            @rmdir($this->sandbox . '/scripts');
            @rmdir($this->sandbox);
        }
        $this->sandbox = null;
        parent::tearDown();
    }

    /**
     * Run a copy of the script from a sandbox with no database at all, so that a key it fails to refuse can reach no
     * database, whatever the developer's .env files say:
     * - the script reads its .env files from its own project folder, and the sandbox has none;
     * - the child gets only PATH and HOME, so no DB_* variable reaches it from this process either.
     * {@see self::testTheChildHasNoDatabase()} checks this before the case under test runs.
     *
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runScript(string $key): array
    {
        $projectRoot = dirname(__DIR__, 2);
        $script      = $projectRoot . '/scripts/mint-client-key.php';
        self::assertFileExists($script);

        if ($this->sandbox === null) {
            $sandbox = sys_get_temp_dir() . '/litcal-mint-script-' . bin2hex(random_bytes(6));
            self::assertTrue(mkdir($sandbox . '/scripts', 0700, true));
            $this->sandbox = $sandbox;
            self::assertTrue(copy($script, $sandbox . '/scripts/mint-client-key.php'));
            self::assertTrue(symlink($projectRoot . '/vendor', $sandbox . '/vendor'));
        }

        // An argument vector, not a shell line: the trailing LF reaches the script exactly as given.
        $env     = [
            'PATH' => getenv('PATH') === false ? '/usr/bin:/bin' : getenv('PATH'),
            'HOME' => getenv('HOME') === false ? sys_get_temp_dir() : getenv('HOME'),
        ];
        $process = proc_open(
            [PHP_BINARY, $this->sandbox . '/scripts/mint-client-key.php', '--component=phpunit', '--version=1.0.0', '--key=' . $key],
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
        // Fail closed: only run the case under test once a child is shown to have no database.
        $this->testTheChildHasNoDatabase();

        $result = $this->runScript(self::VALID_KEY . "\n");

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--key is not a well-formed client key', $result['stderr']);
        self::assertStringNotContainsString(self::VALID_KEY, $result['stdout'] . $result['stderr'], 'The key is never printed');
    }

    /**
     * The guard the test above relies on: a key the script accepts reaches the database check and stops there, so a
     * regression of the key check could never write to a real database.
     */
    public function testTheChildHasNoDatabase(): void
    {
        $result = $this->runScript(self::VALID_KEY);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('database is not configured', $result['stderr']);
    }
}
