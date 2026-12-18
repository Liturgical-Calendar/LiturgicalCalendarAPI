<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use PDO;

/**
 * Repository for public client keys (`litclient_{live|test}_<64 hex>`), stored as a SHA-256 hash plus a display prefix.
 */
class ClientKeyRepository
{
    use TransactionalTrait;

    public const PATTERN = '/^litclient_(live|test)_[0-9a-f]{64}\z/';

    private const COLUMNS = 'id, key_prefix, environment, component, component_version, notes, is_active,
        registration_cap_per_hour, created_at, created_by, revoked_at, revoked_by, revoked_reason';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    public static function isWellFormed(string $key): bool
    {
        return self::environmentOf($key) !== null;
    }

    /**
     * The environment a key belongs to, read from its form (`live` or `test`); null for a malformed key. Keys are minted
     * and registered with the environment taken from here, so it is the environment stored with them.
     */
    public static function environmentOf(#[\SensitiveParameter] string $key): ?string
    {
        return preg_match(self::PATTERN, $key, $m) === 1 ? $m[1] : null;
    }

    /**
     * @return array{key: string, record: array<string, mixed>}
     */
    public function generate(string $component, string $componentVersion, string $environment, ?string $notes, string $createdBy): array
    {
        if ($environment !== 'live' && $environment !== 'test') {
            throw new \InvalidArgumentException('Environment must be "live" or "test".');
        }

        $plainKey = sprintf('litclient_%s_%s', $environment, bin2hex(random_bytes(32)));

        return ['key' => $plainKey, 'record' => $this->register($plainKey, $component, $componentVersion, $notes, $createdBy)];
    }

    /**
     * Store an existing well-formed client key (by its hash), so one key can be used against several databases.
     * The environment is read from the key itself.
     *
     * @return array<string, mixed> the stored record (never the hash or the key)
     * @throws \InvalidArgumentException when the key is malformed
     * @throws ConflictException when a row with the same hash exists, active or revoked; that row is left untouched
     */
    public function register(#[\SensitiveParameter] string $plainKey, string $component, string $componentVersion, ?string $notes, string $createdBy): array
    {
        $environment = self::environmentOf($plainKey);
        if ($environment === null) {
            throw new \InvalidArgumentException('Malformed client key.');
        }
        $hash = hash('sha256', $plainKey);

        $stmt = $this->db->prepare(
            'INSERT INTO client_keys (key_hash, key_prefix, environment, component, component_version, notes, created_by)
             VALUES (:key_hash, :key_prefix, :environment, :component, :component_version, :notes, :created_by)
             ON CONFLICT (key_hash) DO NOTHING
             RETURNING ' . self::COLUMNS
        );
        $stmt->execute([
            'key_hash'          => $hash,
            'key_prefix'        => substr($plainKey, 0, 20),
            'environment'       => $environment,
            'component'         => $component,
            'component_version' => $componentVersion,
            'notes'             => $notes,
            'created_by'        => $createdBy,
        ]);

        /** @var array<string, mixed>|false $record */
        $record = $stmt->fetch();
        if ($record === false) {
            throw new ConflictException('This client key is already registered.');
        }

        return $this->normalise($record);
    }

    /**
     * The stored key with this plaintext (by its hash), revoked or not, or null when none is stored.
     *
     * @return array{component: string, component_version: string, live: bool}|null `live`: active and not revoked
     */
    public function findByKey(#[\SensitiveParameter] string $plainKey): ?array
    {
        $stmt = $this->db->prepare('SELECT component, component_version, is_active, revoked_at FROM client_keys WHERE key_hash = :hash');
        $stmt->execute(['hash' => hash('sha256', $plainKey)]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        if ($row === false || !is_string($row['component'] ?? null) || !is_string($row['component_version'] ?? null)) {
            return null;
        }
        $active = $row['is_active'] ?? null;

        return [
            'component'         => $row['component'],
            'component_version' => $row['component_version'],
            'live'              => ( $active === true || $active === 't' ) && ( $row['revoked_at'] ?? null ) === null,
        ];
    }

    /**
     * @return array{id: string, environment: string, component: string, component_version: string, registration_cap_per_hour: ?int}|null
     */
    public function findActive(string $plainKey): ?array
    {
        if (!self::isWellFormed($plainKey)) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT id, environment, component, component_version, registration_cap_per_hour
             FROM client_keys
             WHERE key_hash = :hash AND is_active = TRUE AND revoked_at IS NULL'
        );
        $stmt->execute(['hash' => hash('sha256', $plainKey)]);
        /** @var array{id: string, environment: string, component: string, component_version: string, registration_cap_per_hour: int|string|null}|false $row */
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'id'                        => $row['id'],
            'environment'               => $row['environment'],
            'component'                 => $row['component'],
            'component_version'         => $row['component_version'],
            'registration_cap_per_hour' => $row['registration_cap_per_hour'] === null ? null : (int) $row['registration_cap_per_hour'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT ' . self::COLUMNS . ' FROM client_keys WHERE id = :id');
        $stmt->execute(['id' => $id]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();

        return $row === false ? null : $this->normalise($row);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $stmt = $this->db->query(
            'SELECT k.id, k.key_prefix, k.environment, k.component, k.component_version, k.notes, k.is_active,
                    k.registration_cap_per_hour, k.created_at, k.created_by, k.revoked_at, k.revoked_by, k.revoked_reason,
                    (SELECT COUNT(*) FROM installations i WHERE i.first_client_key_id = k.id) AS website_count
             FROM client_keys k
             ORDER BY k.created_at DESC, k.id'
        );
        if ($stmt === false) {
            return [];
        }

        $rows = [];
        /** @var array<string, mixed> $row */
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = $this->normalise($row);
        }

        return $rows;
    }

    public function revoke(string $id, string $revokedBy, string $reason): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE client_keys
             SET is_active = FALSE, revoked_at = now(), revoked_by = :by, revoked_reason = :reason
             WHERE id = :id AND revoked_at IS NULL'
        );
        $stmt->execute(['id' => $id, 'by' => $revokedBy, 'reason' => $reason]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normalise(array $row): array
    {
        if (array_key_exists('is_active', $row)) {
            $row['is_active'] = filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('registration_cap_per_hour', $row) && $row['registration_cap_per_hour'] !== null) {
            $row['registration_cap_per_hour'] = is_numeric($row['registration_cap_per_hour']) ? (int) $row['registration_cap_per_hour'] : null;
        }
        if (array_key_exists('website_count', $row)) {
            $row['website_count'] = is_numeric($row['website_count']) ? (int) $row['website_count'] : 0;
        }

        return $row;
    }
}
