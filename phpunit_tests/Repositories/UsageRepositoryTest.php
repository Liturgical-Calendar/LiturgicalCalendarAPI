<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(UsageRepository::class)]
final class UsageRepositoryTest extends RepositoryTestCase
{
    private const DAY = '2026-12-17';

    private UsageRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = new UsageRepository(self::$pdo);
    }

    /** @return array<string, int> route => requests */
    private function rows(): array
    {
        $stmt = self::$pdo->query('SELECT route, requests FROM usage_daily ORDER BY route');
        self::assertNotFalse($stmt);
        $out = [];
        /** @var array{route: string, requests: int|string} $row */
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['route']] = (int) $row['requests'];
        }

        return $out;
    }

    public function testAddAccumulates(): void
    {
        $this->repo->add(self::DAY, UsageSource::PROJECT, '11111111-1111-4111-8111-111111111111', 'calendar', 2);
        $this->repo->add(self::DAY, UsageSource::PROJECT, '11111111-1111-4111-8111-111111111111', 'calendar', 3);

        self::assertSame(['calendar' => 5], $this->rows());
    }

    public function testDifferentRoutesAreSeparateRows(): void
    {
        $this->repo->add(self::DAY, UsageSource::ANONYMOUS, '', 'calendar', 1);
        $this->repo->add(self::DAY, UsageSource::ANONYMOUS, '', 'events', 4);

        self::assertSame(['calendar' => 1, 'events' => 4], $this->rows());
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-17T12:00:00+00:00');
    }

    private function insertApiKey(string $applicationId, ?string $lastUsedAt = null): string
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO api_keys (application_id, key_hash, key_prefix, last_used_at) VALUES (:a, :h, :p, :l) RETURNING id'
        );
        $stmt->execute(['a' => $applicationId, 'h' => bin2hex(random_bytes(16)), 'p' => 'litcal_x', 'l' => $lastUsedAt]);

        return (string) $stmt->fetchColumn();
    }

    private function insertClientKey(string $component): string
    {
        $stmt = self::$pdo->prepare(
            "INSERT INTO client_keys (key_hash, key_prefix, environment, component, component_version, created_by)
             VALUES (:h, 'litclient_x', 'live', :c, '1.0.0', 'tester') RETURNING id"
        );
        $stmt->execute(['h' => bin2hex(random_bytes(16)), 'c' => $component]);

        return (string) $stmt->fetchColumn();
    }

    private function insertInstallation(string $host, string $firstKey, ?string $lastKey = null, bool $blocked = false, string $lastSeen = '2026-12-10T00:00:00+00:00'): string
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO installations (host, first_client_key_id, last_client_key_id, last_seen_at, is_blocked)
             VALUES (:h, :f, :l, :s, CAST(:b AS boolean)) RETURNING id'
        );
        $stmt->execute(['h' => $host, 'f' => $firstKey, 'l' => $lastKey ?? $firstKey, 's' => $lastSeen, 'b' => $blocked ? 'true' : 'false']);

        return (string) $stmt->fetchColumn();
    }

    public function testMonthlySplit(): void
    {
        $app        = $this->insertApplication();
        $projectKey = $this->insertApiKey($app);
        $widget     = $this->insertClientKey('widget');
        $frontend   = $this->insertClientKey('frontend');

        $this->repo->add('2026-12-01', UsageSource::PROJECT, $projectKey, 'calendar', 1);
        $this->repo->add('2026-12-01', UsageSource::ANONYMOUS, '', 'calendar', 2);
        $this->repo->add('2026-12-01', UsageSource::CLIENT, $widget, 'calendar', 4);
        $this->repo->add('2026-12-02', UsageSource::SYSTEM, $projectKey, 'calendar', 8);
        $this->repo->add('2026-12-02', UsageSource::CLIENT, $frontend, 'events', 16);
        $this->repo->add('2026-12-03', UsageSource::SUBSCRIPTION, '', 'calendar', 32);

        $summary = $this->repo->publicSummary($this->now());

        self::assertSame('2026-12-01', $summary['since']);
        self::assertSame([['month' => '2026-12', 'external' => 7, 'own' => 24, 'subscriptions' => 32]], $summary['requests']['monthly']);
        $row = $summary['requests']['monthly'][0];
        self::assertSame(63, $row['external'] + $row['own'] + $row['subscriptions']);
    }

    public function testMonthsWithoutRequestsAreZero(): void
    {
        $this->repo->add('2026-10-15', UsageSource::ANONYMOUS, '', 'calendar', 5);
        $this->repo->add('2026-12-02', UsageSource::ANONYMOUS, '', 'calendar', 6);

        $months = $this->repo->publicSummary($this->now())['requests']['monthly'];

        self::assertSame(['2026-10', '2026-11', '2026-12'], array_column($months, 'month'));
        self::assertSame([5, 0, 6], array_column($months, 'external'));
    }

    public function testNoDataYet(): void
    {
        $summary = $this->repo->publicSummary($this->now());

        self::assertNull($summary['since']);
        self::assertSame([], $summary['requests']['monthly']);
        self::assertSame(0, $summary['applications']);
        self::assertSame(['total' => 0, 'active_30_days' => 0], $summary['websites']);
    }

    public function testApplicationsCountsApprovedActiveNonSystem(): void
    {
        $this->insertApplication();
        $this->insertApplication(['status' => 'pending']);
        $this->insertApplication(['is_active' => false]);
        $system = $this->insertApplication(['name' => 'System']);
        self::$pdo->exec("UPDATE applications SET is_system = TRUE WHERE id = '" . $system . "'");

        self::assertSame(1, $this->repo->publicSummary($this->now())['applications']);
    }

    public function testWebsitesLeavesOutBlockedAndOurOwn(): void
    {
        $widget   = $this->insertClientKey('widget');
        $frontend = $this->insertClientKey('frontend');

        $this->insertInstallation('plain.test', $widget);
        $this->insertInstallation('old.test', $widget, null, false, '2026-10-01T00:00:00+00:00');
        $this->insertInstallation('blocked.test', $widget, null, true);
        $this->insertInstallation('first.test', $frontend, $widget);
        $this->insertInstallation('last.test', $widget, $frontend);
        $viaUsage = $this->insertInstallation('usage.test', $widget);
        self::$pdo->prepare("INSERT INTO installation_usage_daily (installation_id, client_key_id, day, request_count) VALUES (:i, :k, '2026-12-01', 3)")
            ->execute(['i' => $viaUsage, 'k' => $frontend]);

        self::assertSame(['total' => 2, 'active_30_days' => 1], $this->repo->publicSummary($this->now())['websites']);
    }

    public function testWebsiteWithFrontendKeyOnlyInKeyHistoryIsOwn(): void
    {
        $widget   = $this->insertClientKey('widget');
        $frontend = $this->insertClientKey('frontend');

        // First and last keys are widget keys; the frontend key survives only in installation_client_keys.
        $site = $this->insertInstallation('history.test', $widget);
        $stmt = self::$pdo->prepare('INSERT INTO installation_client_keys (installation_id, client_key_id) VALUES (:i, :k)');
        $stmt->execute(['i' => $site, 'k' => $widget]);
        $stmt->execute(['i' => $site, 'k' => $frontend]);

        self::assertSame(['total' => 0, 'active_30_days' => 0], $this->repo->publicSummary($this->now())['websites']);
    }

    public function testDeletedKeysStayInTheTotals(): void
    {
        $gone = '99999999-9999-4999-8999-999999999999';
        $this->repo->add('2026-12-10', UsageSource::PROJECT, $gone, 'calendar', 12);

        $public = $this->repo->publicSummary($this->now());
        self::assertSame(12, $public['requests']['monthly'][0]['external']);

        $admin = $this->repo->adminSummary(30, $this->now());
        self::assertSame(12, $admin['deleted_keys']);
        self::assertSame([['route' => 'calendar', 'requests' => 12]], $admin['routes']);
    }

    public function testAdminSummaryOrdersHeaviestFirst(): void
    {
        $light    = $this->insertApplication(['name' => 'Light', 'zitadel_user_id' => 'owner-1']);
        $heavy    = $this->insertApplication(['name' => 'Heavy', 'zitadel_user_id' => 'owner-2']);
        $lightKey = $this->insertApiKey($light);
        $heavyKey = $this->insertApiKey($heavy, '2026-12-16 09:00:00');
        $heavy2   = $this->insertApiKey($heavy, '2026-12-17 09:00:00');
        $widget   = $this->insertClientKey('widget');

        $this->repo->add('2026-12-17', UsageSource::PROJECT, $lightKey, 'calendar', 3);
        $this->repo->add('2026-12-17', UsageSource::PROJECT, $heavyKey, 'calendar', 10);
        $this->repo->add('2026-12-16', UsageSource::PROJECT, $heavy2, 'events', 5);
        // Outside the 3-day window (17, 16, 15).
        $this->repo->add('2026-12-14', UsageSource::PROJECT, $heavyKey, 'calendar', 1000);
        $this->repo->add('2026-12-17', UsageSource::CLIENT, $widget, 'calendar', 7);
        $this->repo->add('2026-12-17', UsageSource::SUBSCRIPTION, '', 'calendar', 9);
        $this->repo->add('2026-12-17', UsageSource::ANONYMOUS, '', 'calendar', 2);

        $admin = $this->repo->adminSummary(3, $this->now());

        self::assertSame(3, $admin['days']);
        self::assertSame(['Heavy', 'Light'], array_column($admin['applications'], 'name'));
        self::assertSame([15, 3], array_column($admin['applications'], 'requests'));
        self::assertSame('owner-2', $admin['applications'][0]['owner_id']);
        self::assertFalse($admin['applications'][0]['is_system']);
        self::assertNotNull($admin['applications'][0]['last_used_at']);
        self::assertStringEndsWith('+00:00', $admin['applications'][0]['last_used_at']);
        self::assertNull($admin['applications'][1]['last_used_at']);
        self::assertSame([['component' => 'widget', 'requests' => 7]], $admin['components']);
        self::assertSame(['calendar' => 31, 'events' => 5], array_column($admin['routes'], 'requests', 'route'));
        self::assertSame(9, $admin['subscriptions']);
        self::assertSame(2, $admin['anonymous']);
        self::assertSame(0, $admin['deleted_keys']);
    }
}
