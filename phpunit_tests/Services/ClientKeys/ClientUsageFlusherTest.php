<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use LiturgicalCalendar\Tests\Repositories\RepositoryTestCase;
use LiturgicalCalendar\Tests\Support\InMemoryKeyValueStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ClientUsageFlusher::class)]
final class ClientUsageFlusherTest extends RepositoryTestCase
{
    private const DAY = '2026-12-05';

    private InMemoryKeyValueStore $store;
    private InstallationRepository $repo;
    private string $keyId;
    private string $installationId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryKeyValueStore();
        $this->repo  = new InstallationRepository(self::$pdo);
        $this->keyId = (string) ( new ClientKeyRepository(self::$pdo) )->generate('c', '1', 'test', null, 'cli')['record']['id'];
        $origin      = SiteOrigin::fromHeader('https://a.example.org');
        self::assertNotNull($origin);
        $registered = $this->repo->findOrRegister($origin, $this->keyId, 100);
        self::assertNotNull($registered);
        $this->installationId = $registered['id'];
    }

    private function field(): string
    {
        return $this->installationId . ':' . $this->keyId;
    }

    /**
     * The persisted count for the fixture day, read directly: `usageForInstallation()` only looks back 30 days from
     * the database clock, so a fixed fixture day would drop out of it as time passes.
     */
    private function storedCount(string $day = self::DAY): int
    {
        $stmt = self::$pdo->prepare(
            'SELECT request_count FROM installation_usage_daily
             WHERE installation_id = :installation_id AND client_key_id = :client_key_id AND day = CAST(:day AS date)'
        );
        $stmt->execute(['installation_id' => $this->installationId, 'client_key_id' => $this->keyId, 'day' => $day]);
        $count = $stmt->fetchColumn();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function testFlushMovesCountsToPostgres(): void
    {
        $this->store->hIncrBy('litcal:client-usage:' . self::DAY, $this->field(), 7);

        self::assertSame(1, ( new ClientUsageFlusher($this->store, $this->repo) )->flush());

        self::assertSame(7, $this->storedCount());
        self::assertSame([], $this->store->keys('litcal:client-usage:*'));
    }

    public function testFailedFlushIsRetried(): void
    {
        $this->store->hIncrBy('litcal:client-usage:' . self::DAY, $this->field(), 5);
        $failing = new class (self::$pdo) extends InstallationRepository {
            public bool $failOnce = true;

            public function addUsage(string $day, string $installationId, string $clientKeyId, int $count): bool
            {
                if ($this->failOnce) {
                    $this->failOnce = false;
                    throw new \RuntimeException('db down');
                }
                return parent::addUsage($day, $installationId, $clientKeyId, $count);
            }
        };
        $flusher = new ClientUsageFlusher($this->store, $failing);

        try {
            $flusher->flush();
            self::fail('The DB error should propagate.');
        } catch (\RuntimeException) {
            // expected
        }
        self::assertSame(0, $this->storedCount());
        self::assertCount(1, $this->store->keys('litcal:client-usage:flushing:*'));

        self::assertSame(1, $flusher->flush());
        self::assertSame(5, $this->storedCount());
        self::assertSame([], $this->store->keys('litcal:client-usage:*'));
    }

    public function testCountsAddedDuringFlushAreKept(): void
    {
        $this->store->hIncrBy('litcal:client-usage:' . self::DAY, $this->field(), 3);
        $store  = $this->store;
        $field  = $this->field();
        $during = new class (self::$pdo, $store, $field) extends InstallationRepository {
            public function __construct(\PDO $pdo, private InMemoryKeyValueStore $store, private string $field)
            {
                parent::__construct($pdo);
            }

            public function addUsage(string $day, string $installationId, string $clientKeyId, int $count): bool
            {
                // A request arrives mid-flush: it lands in a fresh day key.
                $this->store->hIncrBy('litcal:client-usage:' . $day, $this->field, 2);
                return parent::addUsage($day, $installationId, $clientKeyId, $count);
            }
        };

        ( new ClientUsageFlusher($this->store, $during) )->flush();
        self::assertSame(3, $this->storedCount());
        self::assertSame([$this->field() => '2'], $this->store->hGetAll('litcal:client-usage:' . self::DAY));

        ( new ClientUsageFlusher($this->store, $this->repo) )->flush();
        self::assertSame(5, $this->storedCount());
    }

    public function testNothingToFlush(): void
    {
        self::assertSame(0, ( new ClientUsageFlusher($this->store, $this->repo) )->flush());
    }

    public function testBadAndOrphanFieldsAreSkippedAndTheRestFlushed(): void
    {
        $origin = SiteOrigin::fromHeader('https://gone.example.org');
        self::assertNotNull($origin);
        $gone = $this->repo->findOrRegister($origin, $this->keyId, 100);
        self::assertNotNull($gone);
        self::$pdo->exec("DELETE FROM installations WHERE id = '" . $gone['id'] . "'");

        $key = 'litcal:client-usage:' . self::DAY;
        $this->store->hIncrBy($key, 'not-a-uuid:' . $this->keyId, 1);
        $this->store->hIncrBy($key, $gone['id'] . ':' . $this->keyId, 4);
        $this->store->hIncrBy($key, $this->field(), 6);

        $flusher = new ClientUsageFlusher($this->store, $this->repo);
        self::assertSame(1, $flusher->flush());
        self::assertSame(2, $flusher->skipped());
        self::assertSame(6, $this->storedCount());
        self::assertSame([], $this->store->keys('litcal:client-usage:*'));
    }

    public function testAFailingKeyDoesNotStopALaterDay(): void
    {
        $this->store->hIncrBy('litcal:client-usage:2026-12-04', $this->field(), 2);
        $this->store->hIncrBy('litcal:client-usage:2026-12-05', $this->field(), 9);
        $failing = new class (self::$pdo) extends InstallationRepository {
            public function addUsage(string $day, string $installationId, string $clientKeyId, int $count): bool
            {
                if ($day === '2026-12-04') {
                    throw new \RuntimeException('db down');
                }

                return parent::addUsage($day, $installationId, $clientKeyId, $count);
            }
        };

        try {
            ( new ClientUsageFlusher($this->store, $failing) )->flush();
            self::fail('The first failure should be rethrown.');
        } catch (\RuntimeException) {
            // expected
        }
        self::assertSame(9, $this->storedCount());
        self::assertCount(1, $this->store->keys('litcal:client-usage:flushing:*'));
    }
}
