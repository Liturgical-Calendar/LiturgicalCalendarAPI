<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InstallationRepository::class)]
final class InstallationRepositoryTest extends RepositoryTestCase
{
    private InstallationRepository $repo;
    private string $keyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo  = new InstallationRepository(self::$pdo);
        $keys        = new ClientKeyRepository(self::$pdo);
        $this->keyId = (string) $keys->generate('c', '1', 'test', null, 'cli')['record']['id'];
    }

    private function origin(string $header): SiteOrigin
    {
        $o = SiteOrigin::fromHeader($header);
        self::assertNotNull($o);
        return $o;
    }

    public function testRegistrationCapRefusesNewHostsOnly(): void
    {
        $a = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 2);
        $b = $this->repo->findOrRegister($this->origin('https://b.example.org'), $this->keyId, 2);
        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertTrue($a['created']);
        self::assertFalse($a['is_blocked']);

        self::assertNull($this->repo->findOrRegister($this->origin('https://c.example.org'), $this->keyId, 2));

        $again = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 2);
        self::assertNotNull($again);
        self::assertFalse($again['created']);
        self::assertSame($a['id'], $again['id']);
    }

    public function testTwoOriginsOfOneWebsiteShareTheRow(): void
    {
        $a = $this->repo->findOrRegister($this->origin('https://example.org'), $this->keyId, 10);
        $b = $this->repo->findOrRegister($this->origin('https://www.example.org:8443'), $this->keyId, 10);
        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertSame($a['id'], $b['id']);
        self::assertFalse($b['created']);

        $this->repo->touch($b['id'], $this->origin('https://www.example.org:8443'), $this->keyId);

        $row = $this->repo->getById($a['id']);
        self::assertNotNull($row);
        self::assertSame('example.org', $row['host']);
        self::assertEqualsCanonicalizing(['https://example.org', 'https://www.example.org:8443'], $row['origins']);
    }

    public function testTouchIsThrottled(): void
    {
        $o = $this->origin('https://a.example.org');
        $r = $this->repo->findOrRegister($o, $this->keyId, 10);
        self::assertNotNull($r);
        self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '1 hour'");

        $this->repo->touch($r['id'], $o, $this->keyId);
        $afterFirst = $this->lastSeen($r['id']);
        self::assertTrue((bool) self::$pdo->query("SELECT '$afterFirst'::timestamptz > now() - interval '1 minute'")->fetchColumn());

        // A second touch right away must not move last_seen_at: pin it slightly in the past, still inside the window.
        self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '10 seconds'");
        $pinned = $this->lastSeen($r['id']);
        $this->repo->touch($r['id'], $o, $this->keyId);
        self::assertSame($pinned, $this->lastSeen($r['id']));
    }

    public function testTouchRecordsAKeyChangeWithinTheSameMinute(): void
    {
        $o    = $this->origin('https://a.example.org');
        $r    = $this->repo->findOrRegister($o, $this->keyId, 10);
        $keyB = $this->mintKey('other');
        self::assertNotNull($r);

        self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '10 seconds'");
        $this->repo->touch($r['id'], $o, $keyB);

        $stmt = self::$pdo->prepare('SELECT last_client_key_id FROM installations WHERE id = :id');
        $stmt->execute(['id' => $r['id']]);
        self::assertSame($keyB, $stmt->fetchColumn());
        $seen = self::$pdo->prepare('SELECT COUNT(*) FROM installation_client_keys WHERE installation_id = :id AND client_key_id = :k');
        $seen->execute(['id' => $r['id'], 'k' => $keyB]);
        self::assertSame(1, (int) $seen->fetchColumn());
    }

    public function testTouchWithTheSameKeyStaysThrottled(): void
    {
        $o = $this->origin('https://a.example.org');
        $r = $this->repo->findOrRegister($o, $this->keyId, 10);
        self::assertNotNull($r);

        self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '10 seconds'");
        $pinned = $this->lastSeen($r['id']);
        $this->repo->touch($r['id'], $o, $this->keyId);
        self::assertSame($pinned, $this->lastSeen($r['id']));
    }

    public function testSecondTouchWithinTheMinuteWritesNothing(): void
    {
        $o = $this->origin('https://a.example.org');
        $r = $this->repo->findOrRegister($o, $this->keyId, 10);
        self::assertNotNull($r);

        $before = $this->originRowVersion($o->origin);
        $this->repo->touch($r['id'], $o, $this->keyId);
        $this->repo->touch($r['id'], $o, $this->keyId);
        $after = $this->originRowVersion($o->origin);

        // Neither a new row version (xmin) nor a row lock (xmax) may have been taken within the minute.
        self::assertSame($before, $after);
        self::assertSame('0', $after['xmax']);
    }

    /** @return array{xmin: string, xmax: string} */
    private function originRowVersion(string $origin): array
    {
        $stmt = self::$pdo->prepare('SELECT xmin::text AS xmin, xmax::text AS xmax FROM installation_origins WHERE origin = :o');
        $stmt->execute(['o' => $origin]);
        /** @var array{xmin: string, xmax: string} $row */
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row;
    }

    private function lastSeen(string $id): string
    {
        return (string) self::$pdo->query("SELECT last_seen_at FROM installations WHERE id = '$id'")->fetchColumn();
    }

    public function testBlockAndBlockReason(): void
    {
        $r = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 10);
        self::assertNotNull($r);
        self::assertNull($this->repo->blockReason('a.example.org'));

        self::assertTrue($this->repo->block($r['id'], 'admin', ''));
        self::assertSame('blocked', $this->repo->blockReason('a.example.org'));
        self::assertSame(['a.example.org' => 'blocked'], $this->repo->blockedHosts());

        self::assertTrue($this->repo->unblock($r['id'], 'admin'));
        self::assertNull($this->repo->blockReason('a.example.org'));
        self::assertFalse($this->repo->unblock($r['id'], 'admin'));
        self::assertSame([], $this->repo->blockedHosts());
    }

    public function testBulkBlockOnlyHitsTheWindow(): void
    {
        $ids = [];
        foreach (['a', 'b', 'c'] as $h) {
            $r = $this->repo->findOrRegister($this->origin("https://$h.example.org"), $this->keyId, 10);
            self::assertNotNull($r);
            $ids[$h] = $r['id'];
        }
        self::$pdo->exec("UPDATE installations SET first_seen_at = '2026-01-01 12:00:00+00' WHERE id = '{$ids['a']}'");
        self::$pdo->exec("UPDATE installations SET first_seen_at = '2026-01-02 12:00:00+00' WHERE id = '{$ids['b']}'");
        self::$pdo->exec("UPDATE installations SET first_seen_at = '2026-01-03 12:00:00+00' WHERE id = '{$ids['c']}'");

        $count = $this->repo->bulkBlock(
            $this->keyId,
            new \DateTimeImmutable('2026-01-02T00:00:00+00:00'),
            new \DateTimeImmutable('2026-01-03T12:00:00+00:00'),
            'admin',
            'abuse'
        );
        self::assertSame(1, $count);
        self::assertSame(['b.example.org' => 'abuse'], $this->repo->blockedHosts());

        // already-blocked rows are not counted again
        self::assertSame(0, $this->repo->bulkBlock(
            $this->keyId,
            new \DateTimeImmutable('2026-01-02T00:00:00+00:00'),
            new \DateTimeImmutable('2026-01-03T12:00:00+00:00'),
            'admin',
            'abuse'
        ));
    }

    public function testAddUsageAccumulates(): void
    {
        $r = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 10);
        self::assertNotNull($r);
        $day = gmdate('Y-m-d');

        $this->repo->addUsage($day, $r['id'], $this->keyId, 5);
        $this->repo->addUsage($day, $r['id'], $this->keyId, 7);

        $usage = $this->repo->usageForInstallation($r['id']);
        self::assertCount(1, $usage);
        self::assertSame(12, $usage[0]['request_count']);
        self::assertSame($day, $usage[0]['day']);
        self::assertSame($this->keyId, $usage[0]['client_key_id']);

        $byKey = $this->repo->usageForClientKey($this->keyId);
        self::assertCount(1, $byKey);
        self::assertSame(12, $byKey[0]['request_count']);
    }

    public function testListFilters(): void
    {
        $a = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 10);
        $b = $this->repo->findOrRegister($this->origin('https://b.example.org'), $this->keyId, 10);
        self::assertNotNull($a);
        self::assertNotNull($b);
        $this->repo->block($b['id'], 'admin', 'x');

        self::assertCount(2, $this->repo->list([]));
        $blocked = $this->repo->list(['blocked' => true]);
        self::assertCount(1, $blocked);
        self::assertSame('b.example.org', $blocked[0]['host']);
        self::assertSame(['https://b.example.org'], $blocked[0]['origins']);
        self::assertCount(2, $this->repo->list(['client_key_id' => $this->keyId, 'component' => 'c']));
        self::assertCount(0, $this->repo->list(['component' => 'other']));
        self::assertCount(1, $this->repo->list([], 1, 1));
        self::assertCount(0, $this->repo->list(['first_seen_since' => '2999-01-01T00:00:00+00:00']));
    }

    /**
     * The admin list returns `origins` as plain strings, so the OpenAPI `Website` schema must say so: an object-item
     * schema would reject every real response and generate wrong client types.
     */
    public function testListedOriginsMatchTheOpenApiWebsiteSchema(): void
    {
        $r = $this->repo->findOrRegister($this->origin('https://a.example.org'), $this->keyId, 10);
        self::assertNotNull($r);

        $rows = $this->repo->list([]);
        self::assertSame(['https://a.example.org'], $rows[0]['origins']);

        /** @var array{components: array{schemas: array{Website: array{properties: array{origins: array{items: array{type: string}}}}}}} $openapi */
        $openapi = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/jsondata/schemas/openapi.json'), true, 512, JSON_THROW_ON_ERROR);
        $type    = $openapi['components']['schemas']['Website']['properties']['origins']['items']['type'];
        self::assertSame('string', $type);
    }

    public function testBulkBlockKeepsFractionalSecondsInBothBounds(): void
    {
        $ids = [];
        foreach (['before' => '12:00:00.1', 'inside' => '12:00:00.5', 'after' => '12:00:00.8'] as $h => $time) {
            $r = $this->repo->findOrRegister($this->origin("https://$h.example.org"), $this->keyId, 10);
            self::assertNotNull($r);
            self::$pdo->exec("UPDATE installations SET first_seen_at = '2026-01-02 {$time}+00' WHERE id = '{$r['id']}'");
            $ids[$h] = $r['id'];
        }

        $count = $this->repo->bulkBlock(
            $this->keyId,
            new \DateTimeImmutable('2026-01-02T12:00:00.200+00:00'),
            new \DateTimeImmutable('2026-01-02T12:00:00.700+00:00'),
            'admin',
            'burst'
        );
        self::assertSame(1, $count);
        self::assertSame(['inside.example.org' => 'burst'], $this->repo->blockedHosts());
    }

    /**
     * Two registrations of different new hosts for one key cannot both pass a cap of 1: the second waits for the
     * first's transaction (here held open on another connection) instead of counting a snapshot without it.
     */
    public function testConcurrentRegistrationsCannotBothPassTheCap(): void
    {
        $other = self::openSecondConnection();
        $other->beginTransaction();
        try {
            $first = new InstallationRepository($other)->findOrRegister($this->origin('https://first.example.org'), $this->keyId, 1);
            self::assertNotNull($first);
            self::assertTrue($first['created']);

            self::$pdo->exec("SET lock_timeout = '300ms'");
            try {
                $this->repo->findOrRegister($this->origin('https://second.example.org'), $this->keyId, 1);
                self::fail('The second registration must wait for the first transaction, not insert beside it.');
            } catch (\PDOException $e) {
                self::assertSame('55P03', $e->getCode(), $e->getMessage());
            } finally {
                self::$pdo->exec('RESET lock_timeout');
            }

            $other->commit();
        } finally {
            if ($other->inTransaction()) {
                $other->rollBack();
            }
        }

        self::assertNull($this->repo->findOrRegister($this->origin('https://second.example.org'), $this->keyId, 1));
        self::assertSame(1, (int) self::$pdo->query('SELECT COUNT(*) FROM installations')->fetchColumn());

        // An existing host is still returned when the cap is full.
        $again = $this->repo->findOrRegister($this->origin('https://first.example.org'), $this->keyId, 1);
        self::assertNotNull($again);
        self::assertFalse($again['created']);
    }

    private function mintKey(string $component, string $version = '1'): string
    {
        return (string) ( new ClientKeyRepository(self::$pdo) )->generate($component, $version, 'test', null, 'cli')['record']['id'];
    }

    /** Registers a website on a key and returns its id. */
    private function website(string $origin, string $keyId): string
    {
        $r = $this->repo->findOrRegister($this->origin($origin), $keyId, 100);
        self::assertNotNull($r);
        return $r['id'];
    }

    private function emptyTables(): void
    {
        self::$pdo->exec('TRUNCATE installation_client_keys, installation_usage_daily, installation_origins, installations, client_keys CASCADE');
    }

    public function testSummaryOfAnEmptyDatabaseIsAllZeros(): void
    {
        $this->emptyTables();
        $s = $this->repo->summary(30);
        self::assertSame(30, $s['days']);
        self::assertSame(gmdate('Y-m-d', strtotime('-30 days')), $s['since']);
        self::assertSame(['websites' => 0, 'blocked_websites' => 0, 'new_websites' => 0, 'active_websites' => 0, 'requests' => 0], $s['totals']);
        self::assertSame([], $s['components']);
    }

    public function testAWebsiteCountsUnderEveryComponentItUsed(): void
    {
        $this->emptyTables();
        $react1 = $this->mintKey('react');
        $react2 = $this->mintKey('react');
        $jq     = $this->mintKey('jquery');
        $this->mintKey('idle');
        $today = gmdate('Y-m-d');

        // a: first seen with react, then with jQuery: counted under both from its first and last keys, without any usage rows
        $a = $this->website('https://a.example.org', $react1);
        self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '1 hour'");
        $this->repo->touch($a, $this->origin('https://a.example.org'), $jq);
        // b: first seen with react1, used through react2: two react keys, still one react website
        $b = $this->website('https://b.example.org', $react1);
        $this->repo->addUsage($today, $b, $react2, 4);
        // c: jQuery only, blocked
        $c = $this->website('https://c.example.org', $jq);
        $this->repo->addUsage($today, $c, $jq, 5);
        $this->repo->block($c, 'admin', 'test');

        $s = $this->repo->summary(30);
        self::assertSame(3, $s['totals']['websites']);
        self::assertSame(1, $s['totals']['blocked_websites']);
        $by = array_column($s['components'], null, 'component');
        self::assertSame(2, $by['react']['websites']);
        self::assertSame(2, $by['jquery']['websites']);
        self::assertSame(0, $by['idle']['websites']);
        self::assertSame(['jquery', 'react', 'idle'], array_column($s['components'], 'component')); // websites desc, then name asc
        self::assertSame(4, $by['react']['requests']);
        self::assertSame(5, $by['jquery']['requests']);
        self::assertSame(9, $s['totals']['requests']);
    }

    public function testWindowSeparatesNewActiveAndOldWebsites(): void
    {
        $this->emptyTables();
        $key = $this->mintKey('react');
        $old = $this->website('https://old.example.org', $key);
        self::$pdo->exec("UPDATE installations SET first_seen_at = now() - interval '100 days', last_seen_at = now() - interval '100 days'");
        $this->repo->addUsage((string) self::$pdo->query('SELECT (CURRENT_DATE - 50)::text')->fetchColumn(), $old, $key, 3);
        $this->website('https://new.example.org', $key);

        $s = $this->repo->summary(30);
        self::assertSame(2, $s['totals']['websites']);
        self::assertSame(1, $s['totals']['new_websites']);
        self::assertSame(1, $s['totals']['active_websites']);
        self::assertSame(0, $s['totals']['requests']);
        $react = $s['components'][0];
        self::assertSame([2, 1, 1, 0], [$react['websites'], $react['new_websites'], $react['active_websites'], $react['requests']]);
        self::assertSame(3, $this->repo->summary(60)['totals']['requests']);
        self::assertSame(2, $this->repo->summary(60)['components'][0]['active_websites']);
    }

    public function testRevokedKeysStillCountTheirWebsites(): void
    {
        $this->emptyTables();
        $key = $this->mintKey('c');
        $this->website('https://a.example.org', $key);
        ( new ClientKeyRepository(self::$pdo) )->revoke($key, 'admin', 'test');

        $row = array_column($this->repo->summary(30)['components'], null, 'component')['c'];
        self::assertSame(0, $row['active_keys']);
        self::assertSame(1, $row['websites']);
        self::assertSame(['1'], $row['versions']);
    }

    public function testAKeyUsedBetweenTheFirstAndTheLatestStillCountsWithoutDailyCounts(): void
    {
        $this->emptyTables();
        $react = $this->mintKey('react');
        $jq    = $this->mintKey('jquery');
        $vue   = $this->mintKey('vue');
        $site  = $this->website('https://a.example.org', $react);
        foreach ([$jq, $vue] as $key) {
            self::$pdo->exec("UPDATE installations SET last_seen_at = now() - interval '1 hour'");
            $this->repo->touch($site, $this->origin('https://a.example.org'), $key);
        }

        // No daily counts at all, as without Redis: jQuery is neither the first key nor the latest.
        $by = array_column($this->repo->summary(30)['components'], null, 'component');
        self::assertSame([1, 1, 1], [$by['react']['websites'], $by['jquery']['websites'], $by['vue']['websites']]);
    }

    public function testAKeySeenOnlyInTheDailyCountsCounts(): void
    {
        $this->emptyTables();
        $react = $this->mintKey('react');
        $jq    = $this->mintKey('jquery');
        $site  = $this->website('https://a.example.org', $react);
        $this->repo->addUsage(gmdate('Y-m-d'), $site, $jq, 2);

        $by = array_column($this->repo->summary(30)['components'], null, 'component');
        self::assertSame(1, $by['jquery']['websites']);
        self::assertSame(1, $by['jquery']['active_websites']);
    }

    /**
     * Daily counts are kept by UTC date, so the window must start on a UTC date too, whatever the session time zone.
     * At any instant one of UTC+14 and UTC-12 is on another calendar date than UTC, so one of them catches a local bound.
     */
    public function testTheWindowStartsOnTheUtcDate(): void
    {
        try {
            foreach (['Etc/GMT-14', 'Etc/GMT+12'] as $zone) {
                self::$pdo->exec("SET timezone TO '{$zone}'");
                self::assertSame(gmdate('Y-m-d', strtotime('-7 days')), $this->repo->summary(7)['since'], $zone);
            }
        } finally {
            self::$pdo->exec("SET timezone TO 'Europe/Vatican'");
        }
    }

    public function testTheUsageRoutesUseTheUtcWindowToo(): void
    {
        $site   = $this->website('https://a.example.org', $this->keyId);
        $oldest = gmdate('Y-m-d', strtotime('-7 days'));
        $before = gmdate('Y-m-d', strtotime('-8 days'));
        $this->repo->addUsage($oldest, $site, $this->keyId, 1);
        $this->repo->addUsage($before, $site, $this->keyId, 1);
        try {
            foreach (['Etc/GMT-14', 'Etc/GMT+12'] as $zone) {
                self::$pdo->exec("SET timezone TO '{$zone}'");
                self::assertSame([$oldest], array_column($this->repo->usageForClientKey($this->keyId, 7), 'day'), $zone);
                self::assertSame([$oldest], array_column($this->repo->usageForInstallation($site, 7), 'day'), $zone);
            }
        } finally {
            self::$pdo->exec("SET timezone TO 'Europe/Vatican'");
        }
    }

    public function testNewWebsitesAreCountedFromUtcMidnight(): void
    {
        $this->emptyTables();
        $key    = $this->mintKey('react');
        $inside = $this->website('https://in.example.org', $key);
        $out    = $this->website('https://out.example.org', $key);
        $since  = gmdate('Y-m-d', strtotime('-7 days'));
        $set    = self::$pdo->prepare('UPDATE installations SET first_seen_at = CAST(:at AS timestamptz) WHERE id = :id');
        $set->execute(['at' => $since . ' 00:30:00+00', 'id' => $inside]);
        $set->execute(['at' => gmdate('Y-m-d', strtotime('-8 days')) . ' 23:30:00+00', 'id' => $out]);
        try {
            foreach (['Etc/GMT-14', 'Etc/GMT+12', 'Europe/Vatican'] as $zone) {
                self::$pdo->exec("SET timezone TO '{$zone}'");
                $s = $this->repo->summary(7);
                self::assertSame(1, $s['totals']['new_websites'], $zone);
                self::assertSame(1, $s['components'][0]['new_websites'], $zone);
            }
        } finally {
            self::$pdo->exec("SET timezone TO 'Europe/Vatican'");
        }
    }

    public function testSummaryMatchesTheOpenApiSchema(): void
    {
        $this->website('https://a.example.org', $this->keyId);
        $summary = $this->repo->summary(30);
        self::assertNotSame([], $summary['components']);

        /** @var \stdClass $openapi */
        $openapi = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/jsondata/schemas/openapi.json'), false, 512, JSON_THROW_ON_ERROR);
        $schema  = \Swaggest\JsonSchema\Schema::import($openapi->components->schemas->InstallationsSummaryResponse);
        $schema->in(json_decode(json_encode($summary, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR));
        self::addToAssertionCount(1);
    }
}
