<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Scripts;

use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Tests\Repositories\RepositoryTestCase;

/**
 * Registering a given key with the mint scripts, against the test database: the key is stored by its hash, never printed,
 * and a second run either changes nothing and succeeds (`--if-absent`) or fails, as it always has.
 */
final class MintKeyScriptsRegistrationTest extends RepositoryTestCase
{
    use RunsMintScript;

    private const OFFICIAL_KEY = 'litcal_test_0123456789abcdef0123456789abcdef';
    private const CLIENT_KEY   = 'litclient_test_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /** @return array<string, string> */
    private static function databaseEnv(): array
    {
        $env = [];
        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
            $value = self::env($name);
            if ($value !== null) {
                $env[$name] = $value;
            }
        }

        return $env;
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function official(array $args): array
    {
        return $this->runMintScript('mint-official-key.php', ['--name=phpunit', '--owner=local-stack', ...$args], self::databaseEnv());
    }

    /**
     * @param list<string> $args
     * @return array{stdout: string, stderr: string, exitCode: int}
     */
    private function client(array $args): array
    {
        return $this->runMintScript('mint-client-key.php', ['--component=phpunit', '--version=1.0.0', ...$args], self::databaseEnv());
    }

    private function countRows(string $table): int
    {
        return (int) self::$pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }

    public function testOfficialScriptRegistersAGivenKeyUnderTheSystemApplication(): void
    {
        $result = $this->official(['--key=' . self::OFFICIAL_KEY, '--rate-limit=777']);

        self::assertSame(0, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringNotContainsString(self::OFFICIAL_KEY, $result['stdout'] . $result['stderr'], 'The key is never printed');
        self::assertStringContainsString(substr(self::OFFICIAL_KEY, 0, 20), $result['stdout']);

        $row = self::$pdo->query('SELECT k.key_hash, k.key_prefix, k.scope, k.rate_limit_per_hour, k.is_active, a.is_system, a.zitadel_user_id FROM api_keys k JOIN applications a ON a.id = k.application_id')->fetch();
        self::assertIsArray($row);
        self::assertSame(hash('sha256', self::OFFICIAL_KEY), $row['key_hash']);
        self::assertSame(substr(self::OFFICIAL_KEY, 0, 20), $row['key_prefix']);
        self::assertSame('read', $row['scope']);
        self::assertSame(777, $row['rate_limit_per_hour']);
        self::assertTrue($row['is_active']);
        self::assertTrue($row['is_system']);
        self::assertSame('local-stack', $row['zitadel_user_id']);

        // The stored key validates like any other.
        self::assertNotNull(new ApiKeyRepository(self::$pdo)->validate(self::OFFICIAL_KEY));
    }

    public function testOfficialScriptIfAbsentSucceedsAndChangesNothingOnASecondRun(): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent'])['exitCode']);

        $second = $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent']);

        self::assertSame(0, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('already registered', $second['stdout']);
        self::assertStringNotContainsString(self::OFFICIAL_KEY, $second['stdout'] . $second['stderr']);
        self::assertSame(1, $this->countRows('api_keys'));
        self::assertSame(1, $this->countRows('applications'));
    }

    public function testOfficialScriptWithoutIfAbsentFailsOnASecondRun(): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);

        $second = $this->official(['--key=' . self::OFFICIAL_KEY]);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('already registered', $second['stderr']);
        self::assertStringNotContainsString(self::OFFICIAL_KEY, $second['stdout'] . $second['stderr']);
        self::assertSame(1, $this->countRows('api_keys'));
    }

    public function testClientScriptRegistersAGivenKeyAndNeverPrintsIt(): void
    {
        $result = $this->client(['--key=' . self::CLIENT_KEY]);

        self::assertSame(0, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringNotContainsString(self::CLIENT_KEY, $result['stdout'] . $result['stderr']);
        self::assertSame(hash('sha256', self::CLIENT_KEY), self::$pdo->query('SELECT key_hash FROM client_keys')->fetchColumn());
    }

    public function testClientScriptIfAbsentSucceedsAndChangesNothingOnASecondRun(): void
    {
        self::assertSame(0, $this->client(['--key=' . self::CLIENT_KEY, '--if-absent'])['exitCode']);

        $second = $this->client(['--key=' . self::CLIENT_KEY, '--if-absent']);

        self::assertSame(0, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('already registered', $second['stdout']);
        self::assertStringNotContainsString(self::CLIENT_KEY, $second['stdout'] . $second['stderr']);
        self::assertSame(1, $this->countRows('client_keys'));
    }

    public function testClientScriptWithoutIfAbsentFailsOnASecondRun(): void
    {
        self::assertSame(0, $this->client(['--key=' . self::CLIENT_KEY])['exitCode']);

        $second = $this->client(['--key=' . self::CLIENT_KEY]);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('already registered', $second['stderr']);
        self::assertSame(1, $this->countRows('client_keys'));
    }

    private function ordinaryApplicationId(): string
    {
        $stmt = self::$pdo->query(
            "INSERT INTO applications (zitadel_user_id, name, status, requested_scope, is_active, is_system)
             VALUES ('someone', 'Someone''s app', 'approved', 'read', TRUE, FALSE) RETURNING id"
        );

        return (string) $stmt->fetchColumn();
    }

    public function testOfficialIfAbsentFailsForARevokedKey(): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);
        self::$pdo->exec('UPDATE api_keys SET is_active = FALSE');

        $second = $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent']);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('revoked or expired', $second['stderr']);
        self::assertStringNotContainsString(self::OFFICIAL_KEY, $second['stdout'] . $second['stderr']);
    }

    public function testOfficialIfAbsentFailsForAnExpiredKey(): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);
        self::$pdo->exec("UPDATE api_keys SET expires_at = now() - interval '1 day'");

        $second = $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent']);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('revoked or expired', $second['stderr']);
    }

    public function testOfficialIfAbsentFailsForAKeyUnderAnotherApplication(): void
    {
        $app = $this->ordinaryApplicationId();
        new ApiKeyRepository(self::$pdo)->register(self::OFFICIAL_KEY, $app, null, 'read', 1);

        $result = $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('another application', $result['stderr']);
        self::assertSame(1, $this->countRows('api_keys'));
    }

    public function testClientIfAbsentFailsForARevokedKey(): void
    {
        self::assertSame(0, $this->client(['--key=' . self::CLIENT_KEY])['exitCode']);
        self::$pdo->exec("UPDATE client_keys SET is_active = FALSE, revoked_at = now(), revoked_by = 'x', revoked_reason = 'x'");

        $second = $this->client(['--key=' . self::CLIENT_KEY, '--if-absent']);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('revoked', $second['stderr']);
        self::assertStringNotContainsString(self::CLIENT_KEY, $second['stdout'] . $second['stderr']);
    }

    public function testClientIfAbsentFailsForAnotherComponent(): void
    {
        self::assertSame(0, $this->runMintScript('mint-client-key.php', ['--component=other', '--version=1.0.0', '--key=' . self::CLIENT_KEY], self::databaseEnv())['exitCode']);

        $second = $this->client(['--key=' . self::CLIENT_KEY, '--if-absent']);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('registered for component other', $second['stderr']);
    }

    public function testClientIfAbsentSucceedsForTheSameComponentWithAnotherVersion(): void
    {
        self::assertSame(0, $this->runMintScript('mint-client-key.php', ['--component=phpunit', '--version=0.9.0', '--key=' . self::CLIENT_KEY], self::databaseEnv())['exitCode']);

        $second = $this->client(['--key=' . self::CLIENT_KEY, '--if-absent']);

        self::assertSame(0, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString('registered with version 0.9.0, not 1.0.0', $second['stdout']);
        self::assertSame(1, $this->countRows('client_keys'));
    }

    /** @return array<string, array{string, string}> */
    public static function unusableOfficialApplications(): array
    {
        return [
            'inactive'     => ['is_active = FALSE', 'not approved and active'],
            'not approved' => ["status = 'rejected'", 'not approved and active'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableOfficialApplications')]
    public function testOfficialIfAbsentFailsWhenTheOfficialApplicationIsUnusable(string $set, string $message): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);
        self::$pdo->exec('UPDATE applications SET ' . $set);

        $second = $this->official(['--key=' . self::OFFICIAL_KEY, '--if-absent']);

        self::assertSame(1, $second['exitCode'], "STDOUT: {$second['stdout']}\nSTDERR: {$second['stderr']}");
        self::assertStringContainsString($message, $second['stderr']);
        self::assertSame(1, $this->countRows('api_keys'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableOfficialApplications')]
    public function testOfficialFirstRegistrationRefusesAnUnusableOfficialApplication(string $set, string $message): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);
        self::$pdo->exec('UPDATE applications SET ' . $set);
        $other = 'litcal_test_fedcba9876543210fedcba9876543210';

        $result = $this->official(['--key=' . $other, '--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString($message, $result['stderr']);
        self::assertSame(1, $this->countRows('api_keys'), 'no key was inserted');
        self::assertSame(1, (int) self::$pdo->query('SELECT COUNT(*) FROM applications WHERE ' . $set)->fetchColumn(), 'not reactivated');
    }

    public function testOfficialIfAbsentFailsForAKeyUnderADifferentSystemApplication(): void
    {
        self::assertSame(0, $this->official(['--key=' . self::OFFICIAL_KEY])['exitCode']);
        $stmt     = self::$pdo->query(
            "INSERT INTO applications (zitadel_user_id, name, status, requested_scope, is_active, is_system)
             VALUES ('someone', 'Another System App', 'approved', 'read', TRUE, TRUE) RETURNING id"
        );
        $otherApp = (string) $stmt->fetchColumn();
        $foreign  = 'litcal_test_fedcba9876543210fedcba9876543210';
        new ApiKeyRepository(self::$pdo)->register($foreign, $otherApp, null, 'read', 1);

        $result = $this->official(['--key=' . $foreign, '--if-absent']);

        self::assertSame(1, $result['exitCode'], "STDOUT: {$result['stdout']}\nSTDERR: {$result['stderr']}");
        self::assertStringContainsString('another application', $result['stderr']);
        self::assertSame(2, $this->countRows('api_keys'));
    }
}
