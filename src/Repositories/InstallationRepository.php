<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use PDO;

/**
 * Repository for installations: the websites (one row per normalised Origin host) seen using public client keys.
 */
class InstallationRepository
{
    use TransactionalTrait;

    private const COLUMNS = 'id, host, first_client_key_id, last_client_key_id, first_seen_at, last_seen_at,
        is_blocked, blocked_at, blocked_by, blocked_reason';

    /**
     * The first day of a window of `:days` days, as a UTC date: daily counts are kept by UTC date (see
     * RedisClientKeyCounters), while the session time zone is Europe/Vatican, so `CURRENT_DATE` would move the bound
     * by a day for part of every day.
     */
    private const WINDOW_START = "(now() AT TIME ZONE 'UTC')::date - CAST(:days AS INTEGER)";

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    /**
     * Return the installation for the origin's website, registering it when new and under the hourly cap.
     * The cap applies to new hosts only; an existing host is always returned.
     *
     * Registrations for one key are serialised by a transaction-scoped advisory lock on the key, taken before the
     * count: otherwise two requests for two different new hosts could both count the same snapshot and both insert
     * (`ON CONFLICT (host)` cannot catch that, the hosts differ). The INSERT is a later statement than the lock, so
     * under READ COMMITTED its snapshot includes the registration the lock waited for.
     *
     * @return array{id: string, is_blocked: bool, created: bool}|null null when a new host exceeds the cap
     */
    public function findOrRegister(SiteOrigin $origin, string $clientKeyId, int $capPerHour): ?array
    {
        $existing = $this->selectByHost($origin->website);
        if ($existing !== null) {
            return $existing + ['created' => false];
        }

        $row = $this->transactional(function () use ($origin, $clientKeyId, $capPerHour): array|false {
            $lock = $this->db->prepare('SELECT pg_advisory_xact_lock(hashtextextended(:key_id, 0))');
            $lock->execute(['key_id' => $clientKeyId]);

            $stmt = $this->db->prepare(
                "INSERT INTO installations (host, first_client_key_id, last_client_key_id)
                 SELECT :host, :key_id, :key_id
                 WHERE (SELECT COUNT(*) FROM installations
                        WHERE first_client_key_id = :key_id AND first_seen_at > now() - interval '1 hour') < :cap
                 ON CONFLICT (host) DO NOTHING
                 RETURNING id, is_blocked"
            );
            $stmt->bindValue('host', $origin->website);
            $stmt->bindValue('key_id', $clientKeyId);
            $stmt->bindValue('cap', $capPerHour, PDO::PARAM_INT);
            $stmt->execute();
            /** @var array{id: string, is_blocked: bool|string}|false $inserted */
            $inserted = $stmt->fetch();
            if ($inserted !== false) {
                $this->recordKey($inserted['id'], $clientKeyId);
            }

            return $inserted;
        });

        if ($row === false) {
            // Either a concurrent request registered the host first, or the cap refused it.
            $existing = $this->selectByHost($origin->website);

            return $existing === null ? null : $existing + ['created' => false];
        }

        $this->upsertOrigin($row['id'], $origin);

        return ['id' => $row['id'], 'is_blocked' => self::toBool($row['is_blocked']), 'created' => true];
    }

    /**
     * Record that the installation was seen now, and with which key, at most once a minute.
     */
    public function touch(string $installationId, SiteOrigin $origin, string $clientKeyId): void
    {
        $stmt = $this->db->prepare(
            "WITH touched AS (
                 UPDATE installations SET last_seen_at = now(), last_client_key_id = CAST(:key_id AS uuid)
                 WHERE id = CAST(:id AS uuid)
                   AND (last_seen_at < now() - interval '1 minute' OR last_client_key_id IS DISTINCT FROM CAST(:key_id AS uuid))
                 RETURNING id
             )
             INSERT INTO installation_client_keys (installation_id, client_key_id)
             SELECT id, CAST(:key_id AS uuid) FROM touched
             ON CONFLICT DO NOTHING"
        );
        $stmt->execute(['id' => $installationId, 'key_id' => $clientKeyId]);

        $this->upsertOrigin($installationId, $origin);
    }

    public function blockReason(string $website): ?string
    {
        $stmt = $this->db->prepare('SELECT blocked_reason FROM installations WHERE host = :host AND is_blocked = TRUE');
        $stmt->execute(['host' => $website]);
        $reason = $stmt->fetchColumn();
        if ($reason === false) {
            return null;
        }

        return is_string($reason) && $reason !== '' ? $reason : 'blocked';
    }

    /**
     * @return array<string, string> website => reason
     */
    public function blockedHosts(): array
    {
        $stmt = $this->db->query('SELECT host, blocked_reason FROM installations WHERE is_blocked = TRUE');
        if ($stmt === false) {
            return [];
        }

        $hosts = [];
        /** @var array{host: string, blocked_reason: string|null} $row */
        foreach ($stmt->fetchAll() as $row) {
            $hosts[$row['host']] = $row['blocked_reason'] !== null && $row['blocked_reason'] !== '' ? $row['blocked_reason'] : 'blocked';
        }

        return $hosts;
    }

    public function block(string $id, string $by, string $reason): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE installations SET is_blocked = TRUE, blocked_at = now(), blocked_by = :by, blocked_reason = :reason
             WHERE id = :id AND is_blocked = FALSE'
        );
        $stmt->execute(['id' => $id, 'by' => $by, 'reason' => $reason]);

        return $stmt->rowCount() > 0;
    }

    public function unblock(string $id, string $by): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE installations SET is_blocked = FALSE, blocked_at = NULL, blocked_by = NULL, blocked_reason = NULL
             WHERE id = :id AND is_blocked = TRUE'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Block every not-yet-blocked installation first registered by the key within [from, until).
     *
     * @return int number of installations newly blocked
     */
    public function bulkBlock(string $clientKeyId, \DateTimeImmutable $from, \DateTimeImmutable $until, string $by, string $reason): int
    {
        $stmt = $this->db->prepare(
            'UPDATE installations SET is_blocked = TRUE, blocked_at = now(), blocked_by = :by, blocked_reason = :reason
             WHERE first_client_key_id = :key_id AND is_blocked = FALSE
               AND first_seen_at >= :from AND first_seen_at < :until'
        );
        $stmt->execute([
            'by'     => $by,
            'reason' => $reason,
            'key_id' => $clientKeyId,
            // Microseconds kept: the admin route accepts fractional seconds, and ATOM would truncate both bounds.
            'from'   => $from->format('Y-m-d\\TH:i:s.uP'),
            'until'  => $until->format('Y-m-d\\TH:i:s.uP'),
        ]);

        return $stmt->rowCount();
    }

    /**
     * @param array{client_key_id?: string, component?: string, blocked?: bool, first_seen_since?: string, first_seen_until?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function list(array $filters = [], int $limit = 100, int $offset = 0): array
    {
        $where  = [];
        $params = [];

        if (isset($filters['client_key_id'])) {
            $where[]                 = 'i.first_client_key_id = :client_key_id';
            $params['client_key_id'] = $filters['client_key_id'];
        }
        if (isset($filters['component'])) {
            $where[]             = 'k.component = :component';
            $params['component'] = $filters['component'];
        }
        if (isset($filters['blocked'])) {
            $where[] = $filters['blocked'] ? 'i.is_blocked = TRUE' : 'i.is_blocked = FALSE';
        }
        if (isset($filters['first_seen_since'])) {
            $where[]         = 'i.first_seen_at >= :since';
            $params['since'] = $filters['first_seen_since'];
        }
        if (isset($filters['first_seen_until'])) {
            $where[]         = 'i.first_seen_at < :until';
            $params['until'] = $filters['first_seen_until'];
        }

        $sql = 'SELECT i.id, i.host, i.first_client_key_id, i.last_client_key_id, i.first_seen_at, i.last_seen_at,
                       i.is_blocked, i.blocked_at, i.blocked_by, i.blocked_reason,
                       k.component, k.component_version
                FROM installations i
                JOIN client_keys k ON k.id = i.first_client_key_id'
            . ( $where === [] ? '' : ' WHERE ' . implode(' AND ', $where) )
            . ' ORDER BY i.first_seen_at DESC, i.id LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue('limit', max(0, $limit), PDO::PARAM_INT);
        $stmt->bindValue('offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        /** @var array<string, mixed> $row */
        foreach ($stmt->fetchAll() as $row) {
            $row['is_blocked'] = self::toBool($row['is_blocked']);
            $row['origins']    = $this->originsOf(is_string($row['id']) ? $row['id'] : '');
            $rows[]            = $row;
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::COLUMNS . ' FROM installations WHERE id = :id');
        $stmt->execute(['id' => $id]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $row['is_blocked'] = self::toBool($row['is_blocked']);
        $row['origins']    = $this->originsOf($id);

        return $row;
    }

    /**
     * Add `$count` to the day's usage row, creating it when needed. A vanished installation or client key (both
     * can be deleted, which cascades to usage) is skipped rather than an error.
     *
     * @return bool False when the installation or the client key no longer exists and nothing was written.
     */
    public function addUsage(string $day, string $installationId, string $clientKeyId, int $count): bool
    {
        $stmt = $this->db->prepare(
            'INSERT INTO installation_usage_daily (installation_id, client_key_id, day, request_count)
             SELECT CAST(:installation_id AS uuid), CAST(:client_key_id AS uuid), CAST(:day AS date), :count
             WHERE EXISTS (SELECT 1 FROM installations WHERE id = CAST(:installation_id AS uuid))
               AND EXISTS (SELECT 1 FROM client_keys WHERE id = CAST(:client_key_id AS uuid))
             ON CONFLICT (installation_id, client_key_id, day)
             DO UPDATE SET request_count = installation_usage_daily.request_count + EXCLUDED.request_count'
        );
        $stmt->bindValue('installation_id', $installationId);
        $stmt->bindValue('client_key_id', $clientKeyId);
        $stmt->bindValue('day', $day);
        $stmt->bindValue('count', $count, PDO::PARAM_INT);
        $stmt->execute();
        if ($stmt->rowCount() === 0) {
            return false;
        }
        $this->recordKey($installationId, $clientKeyId);

        return true;
    }

    /** Remember that the installation was seen with the key; the statistics count a website under every key it used. */
    private function recordKey(string $installationId, string $clientKeyId): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO installation_client_keys (installation_id, client_key_id)
             VALUES (CAST(:installation_id AS uuid), CAST(:client_key_id AS uuid))
             ON CONFLICT DO NOTHING'
        );
        $stmt->execute(['installation_id' => $installationId, 'client_key_id' => $clientKeyId]);
    }

    /**
     * @return list<array{day: string, client_key_id: string, request_count: int}>
     */
    public function usageForInstallation(string $id, int $days = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT day::text AS day, client_key_id, request_count
             FROM installation_usage_daily
             WHERE installation_id = :id AND day >= ' . self::WINDOW_START . '
             ORDER BY day DESC, client_key_id'
        );
        $stmt->bindValue('id', $id);
        $stmt->bindValue('days', max(0, $days), PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        /** @var array{day: string, client_key_id: string, request_count: int|string} $row */
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ['day' => $row['day'], 'client_key_id' => $row['client_key_id'], 'request_count' => (int) $row['request_count']];
        }

        return $rows;
    }

    /**
     * Daily totals for a key across all its installations.
     *
     * @return list<array{day: string, request_count: int}>
     */
    public function usageForClientKey(string $id, int $days = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT day::text AS day, SUM(request_count) AS request_count
             FROM installation_usage_daily
             WHERE client_key_id = :id AND day >= ' . self::WINDOW_START . '
             GROUP BY day
             ORDER BY day DESC'
        );
        $stmt->bindValue('id', $id);
        $stmt->bindValue('days', max(0, $days), PDO::PARAM_INT);
        $stmt->execute();

        $rows = [];
        /** @var array{day: string, request_count: int|string} $row */
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = ['day' => $row['day'], 'request_count' => (int) $row['request_count']];
        }

        return $rows;
    }

    /**
     * Totals, and counts per component, for the admin statistics page.
     *
     * A website counts under every component it was seen with, as recorded in `installation_client_keys`: so one website can
     * count under several components, and the component rows can add up to more than the total. That table is written on
     * registration and on every touch, with or without Redis; the daily request counts need Redis, so without it
     * `requests` is 0 and only the latest key's component counts as active, while the website counts stay right.
     *
     * When called inside a caller's open transaction, the snapshot guarantee holds only if that transaction's isolation level gives it;
     * REPEATABLE READ is set only when this method opens the transaction itself.
     *
     * The window starts `days` days before today's UTC date, the same bound as the daily usage routes, and at UTC midnight
     * for the timestamps compared against it.
     *
     * @return array{
     *     days: int,
     *     since: string,
     *     totals: array{websites: int, blocked_websites: int, new_websites: int, active_websites: int, requests: int},
     *     components: list<array{component: string, active_keys: int, versions: list<string>, websites: int, active_websites: int, new_websites: int, requests: int}>
     * }
     */
    public function summary(int $days = 30): array
    {
        $days = max(1, min(365, $days));

        // One snapshot for both reads, so the totals and the components agree; join the caller's transaction if it has one.
        $own = !$this->db->inTransaction();
        try {
            if ($own) {
                $this->db->beginTransaction();
                $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            }

            return $this->summaryWithin($days);
        } finally {
            if ($own && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    /**
     * @return array{
     *     days: int,
     *     since: string,
     *     totals: array{websites: int, blocked_websites: int, new_websites: int, active_websites: int, requests: int},
     *     components: list<array{component: string, active_keys: int, versions: list<string>, websites: int, active_websites: int, new_websites: int, requests: int}>
     * }
     */
    private function summaryWithin(int $days): array
    {
        $totals = $this->db->prepare(
            'WITH day0 AS (SELECT ' . self::WINDOW_START . ' AS since),
             win AS (SELECT since, since::timestamp AT TIME ZONE \'UTC\' AS since_at FROM day0)
             SELECT win.since::text AS since,
                    (SELECT COUNT(*) FROM installations) AS websites,
                    (SELECT COUNT(*) FROM installations WHERE is_blocked) AS blocked_websites,
                    (SELECT COUNT(*) FROM installations WHERE first_seen_at >= win.since_at) AS new_websites,
                    (SELECT COUNT(*) FROM installations WHERE last_seen_at >= win.since_at) AS active_websites,
                    (SELECT COALESCE(SUM(request_count), 0) FROM installation_usage_daily WHERE day >= win.since) AS requests
             FROM win'
        );
        $totals->bindValue('days', $days, PDO::PARAM_INT);
        $totals->execute();
        /** @var array{since: string, websites: int|string, blocked_websites: int|string, new_websites: int|string, active_websites: int|string, requests: int|string} $t */
        $t = $totals->fetch();

        $components = $this->db->prepare(
            'WITH day0 AS (SELECT ' . self::WINDOW_START . ' AS since),
             win AS (SELECT since, since::timestamp AT TIME ZONE \'UTC\' AS since_at FROM day0),
             seen AS (
                 SELECT DISTINCT ik.installation_id, k.component
                 FROM installation_client_keys ik JOIN client_keys k ON k.id = ik.client_key_id
             ),
             active AS (
                 SELECT u.installation_id, k.component
                 FROM installation_usage_daily u JOIN client_keys k ON k.id = u.client_key_id, win
                 WHERE u.day >= win.since
                 UNION
                 SELECT i.id, k.component
                 FROM installations i JOIN client_keys k ON k.id = i.last_client_key_id, win
                 WHERE i.last_seen_at >= win.since_at
             )
             SELECT k.component,
                    COUNT(DISTINCT k.id) FILTER (WHERE k.is_active AND k.revoked_at IS NULL) AS active_keys,
                    ARRAY_TO_JSON(ARRAY_AGG(DISTINCT k.component_version ORDER BY k.component_version)) AS versions,
                    (SELECT COUNT(*) FROM seen s WHERE s.component = k.component) AS websites,
                    (SELECT COUNT(*) FROM active a WHERE a.component = k.component) AS active_websites,
                    (SELECT COUNT(*) FROM seen s JOIN installations i ON i.id = s.installation_id, win
                      WHERE s.component = k.component AND i.first_seen_at >= win.since_at) AS new_websites,
                    (SELECT COALESCE(SUM(u.request_count), 0)
                       FROM installation_usage_daily u JOIN client_keys k2 ON k2.id = u.client_key_id, win
                      WHERE k2.component = k.component AND u.day >= win.since) AS requests
             FROM client_keys k
             GROUP BY k.component
             ORDER BY websites DESC, k.component ASC'
        );
        $components->bindValue('days', $days, PDO::PARAM_INT);
        $components->execute();

        $rows = [];
        /** @var array{component: string, active_keys: int|string, versions: string, websites: int|string, active_websites: int|string, new_websites: int|string, requests: int|string} $row */
        foreach ($components->fetchAll() as $row) {
            $versions = json_decode($row['versions'], true);
            $rows[]   = [
                'component'       => $row['component'],
                'active_keys'     => (int) $row['active_keys'],
                'versions'        => is_array($versions) ? array_values(array_map(strval(...), array_filter($versions, is_string(...)))) : [],
                'websites'        => (int) $row['websites'],
                'active_websites' => (int) $row['active_websites'],
                'new_websites'    => (int) $row['new_websites'],
                'requests'        => (int) $row['requests'],
            ];
        }

        return [
            'days'       => $days,
            'since'      => $t['since'],
            'totals'     => [
                'websites'         => (int) $t['websites'],
                'blocked_websites' => (int) $t['blocked_websites'],
                'new_websites'     => (int) $t['new_websites'],
                'active_websites'  => (int) $t['active_websites'],
                'requests'         => (int) $t['requests'],
            ],
            'components' => $rows,
        ];
    }

    /**
     * @return array{id: string, is_blocked: bool}|null
     */
    private function selectByHost(string $host): ?array
    {
        $stmt = $this->db->prepare('SELECT id, is_blocked FROM installations WHERE host = :host');
        $stmt->execute(['host' => $host]);
        /** @var array{id: string, is_blocked: bool|string}|false $row */
        $row = $stmt->fetch();

        return $row === false ? null : ['id' => $row['id'], 'is_blocked' => self::toBool($row['is_blocked'])];
    }

    private function upsertOrigin(string $installationId, SiteOrigin $origin): void
    {
        // ON CONFLICT … DO UPDATE locks the conflicting row even when its WHERE is false, so an origin seen within the
        // last minute is filtered out before the INSERT is attempted: no row lock, no WAL write.
        $stmt = $this->db->prepare(
            "INSERT INTO installation_origins (installation_id, origin)
             SELECT CAST(:id AS uuid), CAST(:origin AS varchar)
             WHERE NOT EXISTS (
                 SELECT 1 FROM installation_origins
                 WHERE origin = :recent_origin AND last_seen_at >= now() - interval '1 minute'
             )
             ON CONFLICT (origin) DO UPDATE SET last_seen_at = now()
             WHERE installation_origins.last_seen_at < now() - interval '1 minute'"
        );
        $stmt->execute(['id' => $installationId, 'origin' => $origin->origin, 'recent_origin' => $origin->origin]);
    }

    /**
     * @return list<string>
     */
    private function originsOf(string $installationId): array
    {
        $stmt = $this->db->prepare('SELECT origin FROM installation_origins WHERE installation_id = :id ORDER BY origin');
        $stmt->execute(['id' => $installationId]);

        return array_values(array_map(static fn(mixed $o): string => is_string($o) ? $o : '', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    private static function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
