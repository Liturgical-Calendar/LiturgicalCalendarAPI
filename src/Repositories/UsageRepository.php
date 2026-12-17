<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use PDO;

/**
 * Daily request totals per caller kind, credential and route (`usage_daily`). Carries no IP address.
 */
class UsageRepository
{
    use TransactionalTrait;

    /** Rows deleted per batch by {@see self::purgeApiRequestAudit()}. */
    public const PURGE_BATCH_SIZE = 5000;

    /** Seconds {@see self::purgeApiRequestAudit()} keeps starting batches; the job's timeout is 60. */
    public const PURGE_BUDGET_SECONDS = 45.0;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    /** Add `$count` to the total for the day, source, credential and route, creating the row when new. */
    public function add(string $day, UsageSource $source, string $credentialId, string $route, int $count): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO usage_daily (day, source, credential_id, route, requests)
             VALUES (CAST(:day AS date), :source, :credential_id, :route, :count)
             ON CONFLICT (day, source, credential_id, route)
             DO UPDATE SET requests = usage_daily.requests + EXCLUDED.requests'
        );
        $stmt->bindValue('day', $day);
        $stmt->bindValue('source', $source->value);
        $stmt->bindValue('credential_id', $credentialId);
        $stmt->bindValue('route', $route);
        $stmt->bindValue('count', $count, PDO::PARAM_INT);
        $stmt->execute();
    }

    /** Whether the migration that introduced the totals (and deleted the `api_request` rows once) has run. */
    public function totalsTableExists(): bool
    {
        $exists = $this->db->query("SELECT to_regclass('public.usage_daily') IS NOT NULL");

        return $exists !== false && $exists->fetchColumn() === true;
    }

    /**
     * Delete `api_request` rows from `audit_log`: they carry the client IP and are no longer written. The migration
     * that introduced the totals deleted them once; this repeats it, so rows an older release wrote during a rollback
     * do not survive a later forward deploy (which would not rerun the migration).
     *
     * Deletes in batches of at most `$batchSize` rows, each in its own short transaction with statement and lock
     * timeouts, so a large backlog makes progress run after run: committed batches stay deleted even if a later one
     * times out. Stops when a batch comes up short, or when `$budgetSeconds` have passed (the rest waits for the next
     * run). Callers that must not delete ahead of the migration check {@see self::totalsTableExists()} first.
     *
     * @param bool  $dryRun  Count the rows instead of deleting them.
     * @param int   $deleted Receives the rows committed so far, kept up to date so a caller can report them when this throws.
     * @return int Rows deleted, or, on a dry run, rows that would be.
     * @throws \Throwable When a statement fails or times out; earlier batches stay deleted.
     */
    public function purgeApiRequestAudit(
        bool $dryRun = false,
        int &$deleted = 0,
        int $batchSize = self::PURGE_BATCH_SIZE,
        float $budgetSeconds = self::PURGE_BUDGET_SECONDS,
        int $statementTimeoutMs = 5000,
        int $lockTimeoutMs = 2000
    ): int {
        $deleted   = 0;
        $batchSize = max(1, $batchSize);
        $deadline  = microtime(true) + $budgetSeconds;

        do {
            $rows     = $this->transactional(function () use ($dryRun, $batchSize, $statementTimeoutMs, $lockTimeoutMs): int {
                $this->db->exec('SET LOCAL statement_timeout = ' . max(1, $statementTimeoutMs));
                $this->db->exec('SET LOCAL lock_timeout = ' . max(1, $lockTimeoutMs));

                if ($dryRun) {
                    $count = $this->db->query("SELECT count(*) FROM audit_log WHERE action = 'api_request'");

                    return $count === false ? 0 : (int) $count->fetchColumn();
                }

                return $this->db->exec(
                    "DELETE FROM audit_log WHERE id IN (SELECT id FROM audit_log WHERE action = 'api_request' LIMIT {$batchSize})"
                ) ?: 0;
            });
            $deleted += $rows;
        } while (!$dryRun && $rows >= $batchSize && microtime(true) < $deadline);

        return $deleted;
    }

    private function scalar(string $sql): mixed
    {
        $stmt = $this->db->query($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Query failed');
        }

        return $stmt->fetchColumn();
    }

    /**
     * Run `$fn` against one snapshot of the data: a read-only REPEATABLE READ transaction, so the several queries of a
     * summary agree with each other. Joins a transaction already open on the connection.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function snapshot(callable $fn): mixed
    {
        if ($this->db->inTransaction()) {
            return $fn();
        }

        return $this->transactional(function () use ($fn): mixed {
            $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $fn();
        });
    }

    /**
     * Totals open to anyone holding a key: nothing that names an application, a website or an owner.
     *
     * `own` is what the project's own pages cause (source `system`, and client keys of the `frontend` component);
     * `external` is every other caller (project keys, other client keys, anonymous); `subscriptions` is calendar
     * subscription polling, kept apart. Months run from the first one with data to the current one, zero-filled.
     *
     * @return array{
     *     since: string|null,
     *     applications: int,
     *     websites: array{total: int, active_30_days: int},
     *     requests: array{monthly: list<array{month: string, external: int, own: int, subscriptions: int}>}
     * }
     */
    public function publicSummary(\DateTimeImmutable $now): array
    {
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));

        return $this->snapshot(function () use ($nowUtc): array {
            $since = $this->scalar('SELECT MIN(day)::text FROM usage_daily');
            $since = is_string($since) ? $since : null;

            $byMonth = [];
            $stmt    = $this->db->query(
                "SELECT to_char(u.day, 'YYYY-MM') AS month,
                        CASE
                            WHEN u.source = 'subscription' THEN 'subscriptions'
                            WHEN u.source = 'system' OR (u.source = 'client' AND ck.component = 'frontend') THEN 'own'
                            ELSE 'external'
                        END AS kind,
                        SUM(u.requests) AS requests
                 FROM usage_daily u
                 LEFT JOIN client_keys ck ON u.source = 'client' AND ck.id::text = u.credential_id
                 GROUP BY 1, 2"
            );
            if ($stmt !== false) {
                /** @var array{month: string, kind: string, requests: int|string} $row */
                foreach ($stmt->fetchAll() as $row) {
                    $byMonth[$row['month']][$row['kind']] = (int) $row['requests'];
                }
            }

            $monthly = [];
            if ($since !== null) {
                $month = new \DateTimeImmutable(substr($since, 0, 7) . '-01', new \DateTimeZone('UTC'));
                $last  = max($month, new \DateTimeImmutable($nowUtc->format('Y-m') . '-01', new \DateTimeZone('UTC')));
                while ($month <= $last) {
                    $key       = $month->format('Y-m');
                    $monthly[] = [
                        'month'         => $key,
                        'external'      => $byMonth[$key]['external'] ?? 0,
                        'own'           => $byMonth[$key]['own'] ?? 0,
                        'subscriptions' => $byMonth[$key]['subscriptions'] ?? 0,
                    ];
                    $month     = $month->modify('+1 month');
                }
            }

            $applications = $this->scalar(
                "SELECT COUNT(*) FROM applications WHERE status = 'approved' AND is_active AND NOT is_system"
            );

            // A website is ours when it has used a `frontend` client key as its first or last key, on any day,
            // or at any time according to the durable key history (which survives when no daily counters were written).
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) AS total,
                        COUNT(*) FILTER (WHERE i.last_seen_at >= CAST(:now AS timestamptz) - INTERVAL '30 days') AS active
                 FROM installations i
                 WHERE NOT i.is_blocked
                   AND NOT EXISTS (
                       SELECT 1 FROM client_keys ck
                       WHERE ck.component = 'frontend'
                         AND (ck.id = i.first_client_key_id
                              OR ck.id = i.last_client_key_id
                              OR EXISTS (SELECT 1 FROM installation_usage_daily d WHERE d.installation_id = i.id AND d.client_key_id = ck.id)
                              OR EXISTS (SELECT 1 FROM installation_client_keys h WHERE h.installation_id = i.id AND h.client_key_id = ck.id))
                   )"
            );
            $stmt->bindValue('now', $nowUtc->format('Y-m-d\\TH:i:sP'));
            $stmt->execute();
            /** @var array{total: int|string, active: int|string}|false $sites */
            $sites = $stmt->fetch();

            return [
                'since'        => $since,
                'applications' => is_numeric($applications) ? (int) $applications : 0,
                'websites'     => [
                    'total'          => $sites === false ? 0 : (int) $sites['total'],
                    'active_30_days' => $sites === false ? 0 : (int) $sites['active'],
                ],
                'requests'     => ['monthly' => $monthly],
            ];
        });
    }

    /**
     * Per-application figures for administrators, over the last `$days` days (today included).
     *
     * @return array{
     *     days: int,
     *     applications: list<array{id: string, name: string, owner_id: string, is_system: bool, requests: int, last_used_at: string|null}>,
     *     components: list<array{component: string, requests: int}>,
     *     routes: list<array{route: string, requests: int}>,
     *     subscriptions: int,
     *     anonymous: int,
     *     deleted_keys: int
     * }
     */
    public function adminSummary(int $days, \DateTimeImmutable $now): array
    {
        $from = $now->setTimezone(new \DateTimeZone('UTC'))->modify('-' . ( max(1, $days) - 1 ) . ' days')->format('Y-m-d');

        return $this->snapshot(function () use ($days, $from): array {
            $applications = [];
            $stmt         = $this->db->prepare(
                "SELECT a.id::text AS id, a.name, a.zitadel_user_id AS owner_id, a.is_system,
                        COALESCE((
                            SELECT SUM(u.requests)
                            FROM usage_daily u JOIN api_keys k ON k.id::text = u.credential_id
                            WHERE k.application_id = a.id AND u.source IN ('project', 'system') AND u.day >= CAST(:from AS date)
                        ), 0) AS requests,
                        (SELECT EXTRACT(EPOCH FROM (MAX(k.last_used_at) AT TIME ZONE current_setting('TIMEZONE')))::bigint
                         FROM api_keys k WHERE k.application_id = a.id) AS last_used_at
                 FROM applications a
                 ORDER BY requests DESC, a.name, a.id"
            );
            $stmt->bindValue('from', $from);
            $stmt->execute();
            /** @var array{id: string, name: string, owner_id: string, is_system: bool|string, requests: int|string, last_used_at: int|string|null} $row */
            foreach ($stmt->fetchAll() as $row) {
                $applications[] = [
                    'id'           => $row['id'],
                    'name'         => $row['name'],
                    'owner_id'     => $row['owner_id'],
                    'is_system'    => $row['is_system'] === true || $row['is_system'] === 't' || $row['is_system'] === '1',
                    'requests'     => (int) $row['requests'],
                    'last_used_at' => $row['last_used_at'] === null ? null : new \DateTimeImmutable('@' . $row['last_used_at'])->format(\DATE_ATOM),
                ];
            }

            $components = [];
            $stmt       = $this->db->prepare(
                "SELECT ck.component, SUM(u.requests) AS requests
                 FROM usage_daily u JOIN client_keys ck ON ck.id::text = u.credential_id
                 WHERE u.source = 'client' AND u.day >= CAST(:from AS date)
                 GROUP BY ck.component
                 ORDER BY requests DESC, ck.component"
            );
            $stmt->bindValue('from', $from);
            $stmt->execute();
            /** @var array{component: string, requests: int|string} $row */
            foreach ($stmt->fetchAll() as $row) {
                $components[] = ['component' => $row['component'], 'requests' => (int) $row['requests']];
            }

            $routes = [];
            $stmt   = $this->db->prepare(
                'SELECT route, SUM(requests) AS requests FROM usage_daily WHERE day >= CAST(:from AS date)
                 GROUP BY route ORDER BY requests DESC, route'
            );
            $stmt->bindValue('from', $from);
            $stmt->execute();
            /** @var array{route: string, requests: int|string} $row */
            foreach ($stmt->fetchAll() as $row) {
                $routes[] = ['route' => $row['route'], 'requests' => (int) $row['requests']];
            }

            $stmt = $this->db->prepare(
                "SELECT
                    COALESCE(SUM(requests) FILTER (WHERE source = 'subscription'), 0) AS subscriptions,
                    COALESCE(SUM(requests) FILTER (WHERE source = 'anonymous'), 0) AS anonymous,
                    COALESCE(SUM(requests) FILTER (WHERE
                        (source IN ('project', 'system') AND NOT EXISTS (SELECT 1 FROM api_keys k WHERE k.id::text = credential_id))
                        OR (source = 'client' AND NOT EXISTS (SELECT 1 FROM client_keys c WHERE c.id::text = credential_id))
                    ), 0) AS deleted_keys
                 FROM usage_daily WHERE day >= CAST(:from AS date)"
            );
            $stmt->bindValue('from', $from);
            $stmt->execute();
            /** @var array{subscriptions: int|string, anonymous: int|string, deleted_keys: int|string}|false $totals */
            $totals = $stmt->fetch();

            return [
                'days'          => $days,
                'applications'  => $applications,
                'components'    => $components,
                'routes'        => $routes,
                'subscriptions' => $totals === false ? 0 : (int) $totals['subscriptions'],
                'anonymous'     => $totals === false ? 0 : (int) $totals['anonymous'],
                'deleted_keys'  => $totals === false ? 0 : (int) $totals['deleted_keys'],
            ];
        });
    }
}
