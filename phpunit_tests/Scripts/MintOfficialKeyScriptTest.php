<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Scripts;

use PHPUnit\Framework\TestCase;

/**
 * The script's own validation of its arguments, which runs before it touches any database.
 */
final class MintOfficialKeyScriptTest extends TestCase
{
    use RunsMintScript;

    private const VALID_KEY = 'litcal_test_0123456789abcdef0123456789abcdef';

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function runOfficial(array $args): array
    {
        return $this->runMintScript('mint-official-key.php', $args);
    }

    /**
     * Fail closed: a key the script accepts reaches the database check and stops there, so a regression of the checks
     * below could never write to a real database.
     */
    public function testTheChildHasNoDatabase(): void
    {
        $result = $this->runOfficial(['--name=phpunit', '--key=' . self::VALID_KEY]);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('database is not configured', $result['stderr']);
    }

    /** @return array<string, array{string}> */
    public static function malformedKeys(): array
    {
        return [
            'client key'    => ['litclient_live_' . str_repeat('a', 64)],
            'too short'     => ['litcal_test_0123'],
            'too long'      => [self::VALID_KEY . '0'],
            'uppercase hex' => ['litcal_test_0123456789ABCDEF0123456789ABCDEF'],
            'unknown env'   => ['litcal_prod_0123456789abcdef0123456789abcdef'],
            'trailing LF'   => [self::VALID_KEY . "\n"],
            'empty'         => [''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedKeys')]
    public function testAMalformedKeyIsRefusedBeforeAnyDatabaseAccess(string $key): void
    {
        $this->testTheChildHasNoDatabase();

        $result = $this->runOfficial(['--name=phpunit', '--key=' . $key]);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--key is not a well-formed API key', $result['stderr']);
        self::assertStringNotContainsString('database is not configured', $result['stderr']);
        self::assertStringNotContainsString(self::VALID_KEY, $result['stdout'] . $result['stderr'], 'The key is never printed');
    }

    public function testIfAbsentWithoutAKeyIsRefused(): void
    {
        $this->testTheChildHasNoDatabase();

        $result = $this->runOfficial(['--name=phpunit', '--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--if-absent needs --key', $result['stderr']);
        self::assertStringNotContainsString('database is not configured', $result['stderr']);
    }

    public function testAKeyGivenWithoutAValueSeparatorIsNotIgnored(): void
    {
        $this->testTheChildHasNoDatabase();

        // `--key VALUE` must not fall through to minting a fresh key.
        $result = $this->runOfficial(['--name=phpunit', '--key', self::VALID_KEY]);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('--key needs a value', $result['stderr']);
        self::assertStringNotContainsString(self::VALID_KEY, $result['stdout'] . $result['stderr'], 'The key is never printed');
    }

    public function testAnUnknownOptionIsRefused(): void
    {
        $this->testTheChildHasNoDatabase();

        $result = $this->runOfficial(['--name=phpunit', '--bogus=1']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('unknown or malformed argument', $result['stderr']);
    }

    public function testDotenvValuesSurviveAnApostropheQuoteBackslashAndDollar(): void
    {
        $value  = "pa'ss\"w\\ord\$HOME\${X} #end";
        $parsed = \Dotenv\Dotenv::parse('K=' . self::dotenvValue($value) . "\n");

        self::assertSame(['K' => $value], $parsed);
    }
}
