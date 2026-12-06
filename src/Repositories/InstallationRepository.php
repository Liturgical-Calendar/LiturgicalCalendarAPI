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
    private const COLUMNS = 'id, host, first_client_key_id, last_client_key_id, first_seen_at, last_seen_at,
        is_blocked, blocked_at, blocked_by, blocked_reason';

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
     * Record that the installation was seen now, at most once a minute.
     */
    public function touch(string $installationId, SiteOrigin $origin, string $clientKeyId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE installations SET last_seen_at = now(), last_client_key_id = :key_id
             WHERE id = :id AND last_seen_at < now() - interval '1 minute'"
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
     * Run `$fn` inside one transaction on this repository's connection: committed when it returns, rolled back
     * (and the exception rethrown) when it throws. When the connection is already in a transaction, `$fn` joins it
     * and the caller keeps ownership of the commit.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function transactional(callable $fn): mixed
    {
        return $this->db->inTransaction() ? $fn() : $this->inNewTransaction($fn);
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function inNewTransaction(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $fn();
            $this->db->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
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

        return $stmt->rowCount() > 0;
    }

    /**
     * @return list<array{day: string, client_key_id: string, request_count: int}>
     */
    public function usageForInstallation(string $id, int $days = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT day::text AS day, client_key_id, request_count
             FROM installation_usage_daily
             WHERE installation_id = :id AND day >= CURRENT_DATE - CAST(:days AS INTEGER)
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
             WHERE client_key_id = :id AND day >= CURRENT_DATE - CAST(:days AS INTEGER)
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
