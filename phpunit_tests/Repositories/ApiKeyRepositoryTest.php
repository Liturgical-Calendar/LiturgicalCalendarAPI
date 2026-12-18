<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ApiKeyRepository::class)]
final class ApiKeyRepositoryTest extends RepositoryTestCase
{
    private ApiKeyRepository $repo;
    private string $appId;
    private string $ownerUserId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo        = new ApiKeyRepository(self::$pdo);
        $this->ownerUserId = 'user_' . bin2hex(random_bytes(4));
        $this->appId       = $this->insertApplication([
            'zitadel_user_id' => $this->ownerUserId,
            'status'          => 'approved',
            'is_active'       => true,
        ]);
    }

    public function testGenerateReturnsPlainKeyAndStoresRecord(): void
    {
        $result = $this->repo->generate($this->appId, 'CI key', 'read', 500);

        self::assertNotEmpty($result['key']);
        // Default APP_ENV in tests isn't 'production', so the env tag is 'test'.
        self::assertStringStartsWith('litcal_test_', $result['key']);
        self::assertIsArray($result['record']);
        self::assertSame('CI key', $result['record']['name']);
        self::assertSame('read', $result['record']['scope']);
        self::assertSame(500, $result['record']['rate_limit_per_hour']);
        self::assertTrue((bool) $result['record']['is_active']);
        // key_prefix is the first 20 chars of the plaintext key.
        self::assertSame(substr($result['key'], 0, 20), $result['record']['key_prefix']);
    }

    public function testValidateReturnsRowForActiveApprovedKey(): void
    {
        $generated = $this->repo->generate($this->appId);
        $row       = $this->repo->validate($generated['key']);

        self::assertNotNull($row);
        self::assertSame($this->appId, $row['application_id']);
        self::assertSame($this->ownerUserId, $row['zitadel_user_id']);
        // First validate() reads the row first and then updates last_used_at,
        // so the returned snapshot still has it null. Re-validate to confirm
        // the timestamp was actually written.
        self::assertNull($row['last_used_at']);
        $secondPass = $this->repo->validate($generated['key']);
        self::assertNotNull($secondPass);
        self::assertNotNull($secondPass['last_used_at']);
    }

    public function testValidateReturnsUuidStringIdsAndIntRateLimit(): void
    {
        $generated = $this->repo->generate($this->appId, 'typed', 'read', 750);
        $row       = $this->repo->validate($generated['key']);

        self::assertNotNull($row);
        self::assertIsString($row['id']);
        self::assertIsString($row['application_id']);
        self::assertIsInt($row['rate_limit_per_hour']);
        self::assertSame(750, $row['rate_limit_per_hour']);
    }

    public function testLastUsedIsThrottled(): void
    {
        // A non-UTC session timezone proves the throttle compares like with like.
        self::$pdo->exec("SET TIME ZONE 'Pacific/Auckland'");

        try {
            $generated = $this->repo->generate($this->appId);
            $this->repo->validate($generated['key']);
            $first = $this->lastUsedAt();
            self::assertNotNull($first);

            // Second validate within the minute must not rewrite the timestamp.
            $this->repo->validate($generated['key']);
            self::assertSame($first, $this->lastUsedAt());

            // Once the stored value is older than a minute it is refreshed.
            self::$pdo->exec("UPDATE api_keys SET last_used_at = LOCALTIMESTAMP - interval '2 minutes'");
            $stale = $this->lastUsedAt();
            $this->repo->validate($generated['key']);
            self::assertNotSame($stale, $this->lastUsedAt());
        } finally {
            self::$pdo->exec('RESET TIME ZONE');
        }
    }

    private function lastUsedAt(): ?string
    {
        $value = self::$pdo->query('SELECT last_used_at FROM api_keys LIMIT 1')->fetchColumn();

        return is_string($value) ? $value : null;
    }

    public function testValidateRejectsUnknownKey(): void
    {
        self::assertNull($this->repo->validate('litcal_test_does_not_exist'));
    }

    public function testValidateRejectsRevokedKey(): void
    {
        $generated = $this->repo->generate($this->appId);
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        self::assertTrue($this->repo->revoke($id, $this->ownerUserId));
        self::assertNull($this->repo->validate($generated['key']));
    }

    public function testValidateRejectsKeyWhoseApplicationIsInactive(): void
    {
        $generated = $this->repo->generate($this->appId);
        self::$pdo->prepare('UPDATE applications SET is_active = FALSE WHERE id = :id')
            ->execute(['id' => $this->appId]);

        self::assertNull($this->repo->validate($generated['key']));
    }

    public function testValidateRejectsKeyWhoseApplicationIsNotApproved(): void
    {
        // Pending applications shouldn't be issuing live traffic even if they
        // somehow already have keys generated.
        $pendingApp = $this->insertApplication([
            'zitadel_user_id' => $this->ownerUserId,
            'status'          => 'pending',
            'is_active'       => true,
        ]);
        $generated  = $this->repo->generate($pendingApp);

        self::assertNull($this->repo->validate($generated['key']));
    }

    public function testValidateRejectsExpiredKey(): void
    {
        $past      = new \DateTimeImmutable('2000-01-01 00:00:00', new \DateTimeZone('Europe/Vatican'));
        $generated = $this->repo->generate($this->appId, null, 'read', 1000, $past);

        self::assertNull($this->repo->validate($generated['key']));
    }

    public function testGetByApplicationReturnsKeysInsertedNewestFirst(): void
    {
        $first = $this->repo->generate($this->appId, 'first');
        usleep(2000);
        $second = $this->repo->generate($this->appId, 'second');

        $rows = $this->repo->getByApplication($this->appId);

        self::assertCount(2, $rows);
        self::assertSame('second', $rows[0]['name']);
        self::assertSame('first', $rows[1]['name']);
        // No raw hashes are leaked via this read path.
        foreach ($rows as $row) {
            self::assertArrayNotHasKey('key_hash', $row);
        }
    }

    public function testGetByIdReturnsRowOrNull(): void
    {
        $generated = $this->repo->generate($this->appId);
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        $row = $this->repo->getById($id);
        self::assertNotNull($row);
        self::assertSame($id, $row['id']);
        self::assertSame($this->ownerUserId, $row['zitadel_user_id']);

        self::assertNull($this->repo->getById('00000000-0000-0000-0000-000000000000'));
    }

    public function testRevokeFailsForNonOwner(): void
    {
        $generated = $this->repo->generate($this->appId);
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        self::assertFalse($this->repo->revoke($id, 'stranger'));
        $row = $this->repo->getById($id);
        self::assertNotNull($row);
        self::assertTrue((bool) $row['is_active']);
    }

    public function testDeleteRequiresOwnerAndCorrectApp(): void
    {
        $generated = $this->repo->generate($this->appId);
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        self::assertFalse($this->repo->delete($id, 'stranger', $this->appId));
        self::assertFalse($this->repo->delete($id, $this->ownerUserId, '00000000-0000-0000-0000-000000000000'));
        self::assertTrue($this->repo->delete($id, $this->ownerUserId, $this->appId));
        self::assertNull($this->repo->getById($id));
    }

    public function testRotateRevokesOldAndIssuesNew(): void
    {
        $original = $this->repo->generate($this->appId, 'original', 'read', 250);
        /** @var array<string,mixed> $record */
        $record = $original['record'];
        /** @var string $oldId */
        $oldId = $record['id'];

        $rotated = $this->repo->rotate($oldId, $this->ownerUserId);

        self::assertNotNull($rotated);
        self::assertNotSame($original['key'], $rotated['key']);
        // Old key is now revoked.
        $oldRow = $this->repo->getById($oldId);
        self::assertNotNull($oldRow);
        self::assertFalse((bool) $oldRow['is_active']);
        // New key preserves scope/limit and tags the rotation in its name.
        self::assertIsArray($rotated['record']);
        self::assertSame('original (rotated)', $rotated['record']['name']);
        // The successor names the key it replaced, in the record and in the application's key list.
        self::assertSame($oldId, $rotated['record']['rotated_from']);
        self::assertNull($record['rotated_from'], 'A key created directly replaced none');
        $listed = array_column($this->repo->getByApplication($this->appId), 'rotated_from', 'id');
        self::assertSame($oldId, $listed[$rotated['record']['id']]);
        self::assertNull($listed[$oldId]);
        self::assertSame(250, $rotated['record']['rate_limit_per_hour']);
        self::assertSame('read', $rotated['record']['scope']);
    }

    public function testRotateRefusesNonOwner(): void
    {
        $generated = $this->repo->generate($this->appId);
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        self::assertNull($this->repo->rotate($id, 'stranger'));
    }

    public function testCountActiveByApplicationOnlyCountsActive(): void
    {
        $a = $this->repo->generate($this->appId, 'a');
        $this->repo->generate($this->appId, 'b');
        /** @var array<string,mixed> $aRecord */
        $aRecord = $a['record'];
        /** @var string $aId */
        $aId = $aRecord['id'];
        $this->repo->revoke($aId, $this->ownerUserId);

        self::assertSame(1, $this->repo->countActiveByApplication($this->appId));
    }

    public function testCountActiveByApplicationsBatchReturnsAllRequestedIdsEvenIfZero(): void
    {
        $other = $this->insertApplication(['zitadel_user_id' => $this->ownerUserId]);
        $this->repo->generate($this->appId, 'k1');
        $this->repo->generate($this->appId, 'k2');

        $counts = $this->repo->countActiveByApplications([$this->appId, $other]);

        self::assertSame(2, $counts[$this->appId]);
        self::assertSame(0, $counts[$other]);
    }

    public function testCountActiveByApplicationsHandlesEmptyInput(): void
    {
        self::assertSame([], $this->repo->countActiveByApplications([]));
    }

    public function testGetUsageStatsReturnsSummaryOrEmpty(): void
    {
        $generated = $this->repo->generate($this->appId, 'stats');
        /** @var array<string,mixed> $record */
        $record = $generated['record'];
        /** @var string $id */
        $id = $record['id'];

        $stats = $this->repo->getUsageStats($id);
        self::assertSame($id, $stats['key_id']);
        // key_prefix is the first 20 chars of the plaintext key.
        self::assertSame(substr($generated['key'], 0, 20), $stats['key_prefix']);
        self::assertTrue((bool) $stats['is_active']);

        self::assertSame([], $this->repo->getUsageStats('00000000-0000-0000-0000-000000000000'));
    }

    public function testSetRateLimitUpdatesTheKey(): void
    {
        $generated = $this->repo->generate($this->appId, 'k', 'read', 100);
        /** @var string $id */
        $id = $generated['record']['id'];

        $updated = $this->repo->setRateLimit($id, 5000);
        self::assertNotNull($updated, 'The update returns the row it wrote');
        self::assertSame($id, $updated['id']);
        self::assertSame(5000, $updated['rate_limit_per_hour']);
        self::assertArrayNotHasKey('key_hash', $updated);
        self::assertArrayNotHasKey('zitadel_user_id', $updated);
        $row = $this->repo->getById($id);
        self::assertNotNull($row);
        self::assertSame(5000, $row['rate_limit_per_hour']);
        self::assertNull($this->repo->setRateLimit('00000000-0000-0000-0000-000000000000', 5000));
    }

    public function testIsLiveNeedsAnActiveUnexpiredKey(): void
    {
        $future = ( new \DateTimeImmutable('+1 day', new \DateTimeZone('Europe/Vatican')) )->format('Y-m-d H:i:s');
        $past   = ( new \DateTimeImmutable('-1 day', new \DateTimeZone('Europe/Vatican')) )->format('Y-m-d H:i:s');

        self::assertTrue(ApiKeyRepository::isLive(['is_active' => true, 'expires_at' => null]));
        self::assertTrue(ApiKeyRepository::isLive(['is_active' => 't', 'expires_at' => $future]));
        self::assertFalse(ApiKeyRepository::isLive(['is_active' => false, 'expires_at' => null]));
        self::assertFalse(ApiKeyRepository::isLive(['is_active' => 'f', 'expires_at' => null]));
        self::assertFalse(ApiKeyRepository::isLive(['is_active' => true, 'expires_at' => $past]));
    }

    public function testLockByIdReadsTheKeyInsideATransaction(): void
    {
        $generated = $this->repo->generate($this->appId, 'k', 'read', 100);
        /** @var string $id */
        $id = $generated['record']['id'];

        $row = $this->repo->transactional(fn (): ?array => $this->repo->lockById($id));
        self::assertNotNull($row);
        self::assertSame(100, $row['rate_limit_per_hour']);
        self::assertSame($this->ownerUserId, $row['zitadel_user_id']);
        self::assertNull($this->repo->transactional(fn (): ?array => $this->repo->lockById('00000000-0000-0000-0000-000000000000')));
    }

    /**
     * Rotating a key retires it: rotating it again is refused, so one raised limit is never handed to two active keys.
     */
    public function testRotatingTheSameKeyTwiceIsRefusedAndLeavesOneActiveKey(): void
    {
        $generated = $this->repo->generate($this->appId, 'k', 'read', 100);
        /** @var string $id */
        $id = $generated['record']['id'];
        $this->repo->setRateLimit($id, 5000);

        $first = $this->repo->rotate($id, $this->ownerUserId);
        self::assertNotNull($first);

        try {
            $this->repo->rotate($id, $this->ownerUserId);
            self::fail('A revoked key must not be rotated again');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->getCode());
        }

        self::assertSame(1, $this->repo->countActiveByApplication($this->appId), 'Only the first successor is active');
        $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM api_keys WHERE application_id = :app AND rate_limit_per_hour = 5000');
        $stmt->execute(['app' => $this->appId]);
        self::assertSame(2, (int) $stmt->fetchColumn(), 'The retired key and its one successor; no second successor');

        // The successor itself can be rotated in turn.
        self::assertIsArray($first['record']);
        /** @var string $successorId */
        $successorId = $first['record']['id'];
        self::assertNotNull($this->repo->rotate($successorId, $this->ownerUserId));
        self::assertSame(1, $this->repo->countActiveByApplication($this->appId));
    }

    public function testRotatingARevokedKeyIsRefused(): void
    {
        $generated = $this->repo->generate($this->appId, 'k');
        /** @var string $id */
        $id = $generated['record']['id'];
        $this->repo->revoke($id, $this->ownerUserId);

        $this->expectException(ConflictException::class);
        $this->repo->rotate($id, $this->ownerUserId);
    }

    public function testRotatingAnExpiredKeyIsRefusedAndIssuesNothing(): void
    {
        $generated = $this->repo->generate($this->appId, 'k', 'read', 1000, new \DateTimeImmutable('-1 day', new \DateTimeZone('Europe/Vatican')));
        /** @var string $id */
        $id = $generated['record']['id'];

        try {
            $this->repo->rotate($id, $this->ownerUserId);
            self::fail('An expired key must not be rotated');
        } catch (ConflictException) {
            $stmt = self::$pdo->prepare('SELECT COUNT(*) FROM api_keys WHERE application_id = :app');
            $stmt->execute(['app' => $this->appId]);
            self::assertSame(1, (int) $stmt->fetchColumn(), 'No successor was inserted');
            $row = $this->repo->getById($id);
            self::assertNotNull($row);
            self::assertTrue((bool) $row['is_active'], 'The refused rotation changed nothing');
        }
    }

    public function testRotateKeepsALimitAdministratorsRaisedAboveTheCap(): void
    {
        $generated = $this->repo->generate($this->appId, 'k', 'read', 100);
        /** @var string $id */
        $id = $generated['record']['id'];
        $this->repo->setRateLimit($id, 5000);

        $rotated = $this->repo->rotate($id, $this->ownerUserId);

        self::assertNotNull($rotated);
        self::assertIsArray($rotated['record']);
        self::assertSame(5000, $rotated['record']['rate_limit_per_hour']);
    }

    public function testMaxDeveloperRateLimitReadsTheSettingAndFallsBackTo100(): void
    {
        $savedEnv     = $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] ?? null;
        $savedProcess = getenv('API_KEY_DEFAULT_RATE_LIMIT');
        try {
            putenv('API_KEY_DEFAULT_RATE_LIMIT');
            unset($_ENV['API_KEY_DEFAULT_RATE_LIMIT']);
            self::assertSame(100, ApiKeyRepository::maxDeveloperRateLimit());
            $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = '250';
            self::assertSame(250, ApiKeyRepository::maxDeveloperRateLimit());
            $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = '0';
            self::assertSame(100, ApiKeyRepository::maxDeveloperRateLimit());
            $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = 'lots';
            self::assertSame(100, ApiKeyRepository::maxDeveloperRateLimit());

            // A worker that exposes the setting only to getenv() still enforces it, and getenv() wins, as for REQUIRE_API_KEY.
            unset($_ENV['API_KEY_DEFAULT_RATE_LIMIT']);
            putenv('API_KEY_DEFAULT_RATE_LIMIT=300');
            self::assertSame(300, ApiKeyRepository::maxDeveloperRateLimit());
            $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = '250';
            self::assertSame(300, ApiKeyRepository::maxDeveloperRateLimit());
        } finally {
            if ($savedEnv === null) {
                unset($_ENV['API_KEY_DEFAULT_RATE_LIMIT']);
            } else {
                $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] = $savedEnv;
            }
            putenv($savedProcess === false ? 'API_KEY_DEFAULT_RATE_LIMIT' : 'API_KEY_DEFAULT_RATE_LIMIT=' . $savedProcess);
        }
    }

    private const GIVEN_KEY = 'litcal_test_0123456789abcdef0123456789abcdef';

    public function testRegisterStoresAGivenKeyByItsHash(): void
    {
        $record = $this->repo->register(self::GIVEN_KEY, $this->appId, 'given', 'read', 42);

        self::assertSame(substr(self::GIVEN_KEY, 0, 20), $record['key_prefix']);
        self::assertSame(42, $record['rate_limit_per_hour']);
        self::assertNotNull($this->repo->validate(self::GIVEN_KEY));
    }

    public function testRegisterThrowsConflictWhenTheHashExists(): void
    {
        $this->repo->register(self::GIVEN_KEY, $this->appId, 'given', 'read', 42);

        $this->expectException(ConflictException::class);
        $this->repo->register(self::GIVEN_KEY, $this->appId, 'again', 'read', 99);
    }

    public function testRegisterRefusesAMalformedKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->repo->register('litcal_test_nothex', $this->appId, null, 'read', 1);
    }

    public function testFindByKeyReportsLivenessAndWhetherTheApplicationIsSystem(): void
    {
        self::assertNull($this->repo->findByKey(self::GIVEN_KEY));

        $record = $this->repo->register(self::GIVEN_KEY, $this->appId, null, 'read', 1);
        $found  = $this->repo->findByKey(self::GIVEN_KEY);
        self::assertNotNull($found);
        self::assertTrue($found['live']);
        self::assertFalse($found['is_system']);
        self::assertSame($this->appId, $found['application_id']);

        self::$pdo->prepare('UPDATE api_keys SET is_active = FALSE WHERE id = ?')->execute([$record['id']]);
        $revoked = $this->repo->findByKey(self::GIVEN_KEY);
        self::assertNotNull($revoked);
        self::assertFalse($revoked['live']);
    }

    /** @return array<string, array{string}> */
    public static function unusableApplications(): array
    {
        return ['inactive' => ['is_active = FALSE'], 'not approved' => ["status = 'rejected'"]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unusableApplications')]
    public function testRegisterRefusesAnApplicationThatIsNotApprovedAndActive(string $set): void
    {
        self::$pdo->exec('UPDATE applications SET ' . $set);

        try {
            $this->repo->register(self::GIVEN_KEY, $this->appId, null, 'read', 1);
            self::fail('A key was registered under an unusable application.');
        } catch (\DomainException) {
            self::assertNull($this->repo->findByKey(self::GIVEN_KEY));
        }
    }

    public function testRegisterRefusesAnUnknownApplication(): void
    {
        $this->expectException(\DomainException::class);
        $this->repo->register(self::GIVEN_KEY, '00000000-0000-0000-0000-000000000000', null, 'read', 1);
    }

    public function testAnExistingKeyIsAConflictEvenWhenItsApplicationIsNowUnusable(): void
    {
        $this->repo->register(self::GIVEN_KEY, $this->appId, null, 'read', 1);
        self::$pdo->exec('UPDATE applications SET is_active = FALSE');

        $this->expectException(ConflictException::class);
        $this->repo->register(self::GIVEN_KEY, $this->appId, null, 'read', 1);
    }

    /**
     * The insert returns no row although the key is absent and the application usable: only a concurrent change explains
     * it, which a real database cannot be made to do on demand, so the statements are stubbed in the order they run.
     */
    public function testRegisterReportsAConcurrentChangeWhenNothingExplainsTheMissingRow(): void
    {
        $statement = function (mixed $fetch, mixed $fetchColumn): \PDOStatement {
            $stmt = $this->createStub(\PDOStatement::class);
            $stmt->method('execute')->willReturn(true);
            $stmt->method('fetch')->willReturn($fetch);
            $stmt->method('fetchColumn')->willReturn($fetchColumn);

            return $stmt;
        };
        // insert (no row), findByKey (no row), application usable.
        $queue = [$statement(false, false), $statement(false, false), $statement(false, 1)];
        $pdo   = $this->createStub(\PDO::class);
        $pdo->method('prepare')->willReturnCallback(static function () use (&$queue): \PDOStatement {
            $next = array_shift($queue);
            self::assertNotNull($next, 'more statements than expected');

            return $next;
        });

        $this->expectException(\LiturgicalCalendar\Api\Repositories\ConcurrentKeyChangeException::class);
        new ApiKeyRepository($pdo)->register(self::GIVEN_KEY, $this->appId, null, 'read', 1);
    }
}
