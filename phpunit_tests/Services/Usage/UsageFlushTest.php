<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\Usage;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\Jobs\Catalog\ClientUsageFlushJob;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;
use LiturgicalCalendar\Api\Services\Usage\RedisUsageCounters;
use LiturgicalCalendar\Tests\Repositories\RepositoryTestCase;
use LiturgicalCalendar\Tests\Services\Jobs\Fixtures\RecordingLogger;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(RedisUsageCounters::class)]
#[CoversClass(ClientUsageFlushJob::class)]
final class UsageFlushTest extends RepositoryTestCase
{
    private const ID  = '11111111-1111-4111-8111-111111111111';
    private const DAY = '2026-12-17';

    /** @return array<string, int> "source:credential:route" => requests */
    private function stored(): array
    {
        $stmt = self::$pdo->query('SELECT source, credential_id, route, requests FROM usage_daily ORDER BY source, route');
        self::assertNotFalse($stmt);
        $out = [];
        /** @var array{source: string, credential_id: string, route: string, requests: int|string} $row */
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['source'] . ':' . $row['credential_id'] . ':' . $row['route']] = (int) $row['requests'];
        }

        return $out;
    }

    public function testFlushWritesTotalsAndSkipsUnknownSources(): void
    {
        $store = new InMemoryKeyValueStore();
        $key   = 'litcal:usage:' . self::DAY;
        $store->hIncrBy($key, 'project:' . self::ID . ':calendar', 5);
        $store->hIncrBy($key, 'subscription::calendar', 2);
        $store->hIncrBy($key, 'mystery::calendar', 9);
        $store->hIncrBy($key, 'garbage', 1);

        $flusher = RedisUsageCounters::flusher($store, new UsageRepository(self::$pdo));

        self::assertSame(2, $flusher->flush());
        self::assertSame(2, $flusher->skipped());
        self::assertSame(['project:' . self::ID . ':calendar' => 5, 'subscription::calendar' => 2], $this->stored());

        $flusher->flush();
        self::assertCount(2, $this->stored(), 'a second flush has nothing left to add');
    }

    public function testBothFlushersRunEvenWhenTheFirstFails(): void
    {
        $failing = new InMemoryKeyValueStore();
        $failing->failAll(true);
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:' . self::DAY, 'project:' . self::ID . ':calendar', 3);

        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });
        $job  = new ClientUsageFlushJob(
            new ClientUsageFlusher($failing, new InstallationRepository(self::$pdo)),
            RedisUsageCounters::flusher($store, new UsageRepository(self::$pdo))
        );

        try {
            $job->run($ctx);
            self::fail('The first failure should be rethrown');
        } catch (\Throwable $e) {
            self::assertSame('InMemoryKeyValueStore forced failure', $e->getMessage());
        }

        self::assertSame(['project:' . self::ID . ':calendar' => 3], $this->stored());
        self::assertSame(['client-usage-flush rows=unknown skipped=0 usage_rows=1 usage_skipped=0'], $said);
    }

    public function testTheLineReportsBothFlushers(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:' . self::DAY, 'anonymous::events', 1);
        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });

        ( new ClientUsageFlushJob(
            new ClientUsageFlusher($store, new InstallationRepository(self::$pdo)),
            RedisUsageCounters::flusher($store, new UsageRepository(self::$pdo))
        ) )->run($ctx);

        self::assertSame(['client-usage-flush rows=0 skipped=0 usage_rows=1 usage_skipped=0'], $said);
    }

    public function testEveryRunDeletesApiRequestAuditRows(): void
    {
        $insert = self::$pdo->prepare("INSERT INTO audit_log (action, resource_type, ip_address) VALUES (:action, 'api', '203.0.113.9')");
        $insert->execute(['action' => 'api_request']);
        $insert->execute(['action' => 'api_request']);
        $insert->execute(['action' => 'login']);

        $said = [];
        $ctx  = new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });
        $job  = new ClientUsageFlushJob(null, null, new UsageRepository(self::$pdo));

        $job->run($ctx);
        $job->run($ctx);

        self::assertSame(
            ['client-usage-flush: Redis unavailable, nothing flushed audit_purged=2', 'client-usage-flush: Redis unavailable, nothing flushed audit_purged=0'],
            $said
        );
        $left = self::$pdo->query("SELECT action FROM audit_log WHERE action IN ('api_request', 'login')");
        self::assertNotFalse($left);
        self::assertSame(['login'], $left->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function context(array &$said): JobContext
    {
        return new JobContext(false, static fn (): bool => false, new RecordingLogger(), function (string $line) use (&$said): void {
            $said[] = $line;
        });
    }

    public function testAFailingPurgeStillFlushesAndIsRethrownLast(): void
    {
        $store = new InMemoryKeyValueStore();
        $store->hIncrBy('litcal:usage:' . self::DAY, 'project:' . self::ID . ':calendar', 3);
        $failing = new class (self::$pdo) extends UsageRepository {
            public function purgeApiRequestAudit(int $statementTimeoutMs = 5000, int $lockTimeoutMs = 2000): ?int
            {
                throw new \RuntimeException('purge failed');
            }
        };

        $said = [];
        try {
            ( new ClientUsageFlushJob(
                new ClientUsageFlusher($store, new InstallationRepository(self::$pdo)),
                RedisUsageCounters::flusher($store, new UsageRepository(self::$pdo)),
                $failing
            ) )->run($this->context($said));
            self::fail('the purge failure must be rethrown');
        } catch (\RuntimeException $e) {
            self::assertSame('purge failed', $e->getMessage());
        }

        self::assertSame(['project:' . self::ID . ':calendar' => 3], $this->stored());
        self::assertSame(['client-usage-flush rows=0 skipped=0 usage_rows=1 usage_skipped=0 audit_purged=unknown'], $said);
    }

    public function testThePurgeWaitsForTheMigration(): void
    {
        self::$pdo->exec("INSERT INTO audit_log (action, resource_type) VALUES ('api_request', 'api')");
        self::$pdo->beginTransaction();
        try {
            self::$pdo->exec('ALTER TABLE usage_daily RENAME TO usage_daily_hidden');
            $said = [];
            ( new ClientUsageFlushJob(null, null, new UsageRepository(self::$pdo)) )->run($this->context($said));
        } finally {
            self::$pdo->rollBack();
        }

        self::assertSame(['client-usage-flush: Redis unavailable, nothing flushed audit_purged=skipped'], $said);
        $count = self::$pdo->query("SELECT count(*) FROM audit_log WHERE action = 'api_request'");
        self::assertNotFalse($count);
        self::assertSame(1, (int) $count->fetchColumn(), 'nothing was deleted before the migration');
    }

    public function testABlockedDeleteFailsFastOnTheLockTimeout(): void
    {
        $other = self::connect();
        self::assertNotNull($other);
        $other->beginTransaction();
        try {
            $other->exec('LOCK TABLE audit_log IN ACCESS EXCLUSIVE MODE');
            $started = microtime(true);
            try {
                ( new UsageRepository(self::$pdo) )->purgeApiRequestAudit(5000, 200);
                self::fail('the blocked DELETE should time out');
            } catch (\PDOException $e) {
                self::assertStringContainsString('lock timeout', $e->getMessage());
            }
            self::assertLessThan(3.0, microtime(true) - $started);
        } finally {
            $other->rollBack();
        }
        self::assertFalse(self::$pdo->inTransaction(), 'the failed purge rolled back');
    }
}
