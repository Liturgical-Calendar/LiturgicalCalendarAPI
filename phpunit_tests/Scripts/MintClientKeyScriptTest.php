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
    use RunsMintScript;

    private const VALID_KEY = 'litclient_live_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /**
     * Run the script from a sandbox with no database at all, so that a key it fails to refuse can reach no database,
     * whatever the developer's .env files say: the child gets no DB_* variable from this process either.
     * {@see self::testTheChildHasNoDatabase()} checks this before the case under test runs.
     *
     * @param list<string> $extra further arguments
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runScript(string $key, array $extra = []): array
    {
        return $this->runMintScript('mint-client-key.php', ['--component=phpunit', '--version=1.0.0', '--key=' . $key, ...$extra]);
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

    public function testIfAbsentWithoutAKeyIsRefused(): void
    {
        $this->testTheChildHasNoDatabase();

        $result = $this->runMintScript('mint-client-key.php', ['--component=phpunit', '--version=1.0.0', '--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--if-absent needs --key', $result['stderr']);
    }

    public function testIfAbsentDoesNotRelaxKeyValidation(): void
    {
        $this->testTheChildHasNoDatabase();

        $result = $this->runScript('litclient_live_nothex', ['--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--key is not a well-formed client key', $result['stderr']);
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
