<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use PDO;

/**
 * Repository for managing API keys.
 *
 * API keys are generated for applications and used to authenticate
 * API requests. Keys are stored as hashes for security.
 */
class ApiKeyRepository
{
    use TransactionalTrait;

    private PDO $db;

    /**
     * The hourly limit a key gets when none is asked for, and the most a developer may choose.
     */
    public const DEFAULT_RATE_LIMIT = 100;

    /** The start of the `409` for a revoked or expired key: where its limit went, if it was rotated. */
    public const RETIRED_KEY = 'This API key is revoked or expired. If it was rotated, its successor is the active key whose rotated_from is this key\'s id.';

    /**
     * API key prefix for identification.
     */
    private const KEY_PREFIX = 'litcal';

    /**
     * Length of the random portion of the key.
     */
    private const KEY_RANDOM_LENGTH = 32;

    /** The form of a key {@see self::generate()} issues: `litcal_{live|test}_` plus 32 lowercase hex characters. */
    public const PATTERN = '/^litcal_(live|test)_[0-9a-f]{32}\z/';

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    /**
     * The `API_KEY_DEFAULT_RATE_LIMIT` setting: both the limit a new key gets and the most a developer may choose
     * (only administrators go higher). A value that is not a number, or is below 1, means 100. Read like
     * `REQUIRE_API_KEY`: the process environment (`getenv()`) first, then `$_ENV`, so a worker that only exposes it to
     * `getenv()` still enforces the operator's ceiling.
     */
    public static function maxDeveloperRateLimit(): int
    {
        $env = getenv('API_KEY_DEFAULT_RATE_LIMIT');
        if ($env === false) {
            $env = $_ENV['API_KEY_DEFAULT_RATE_LIMIT'] ?? null;
        }
        if (!is_numeric($env)) {
            return self::DEFAULT_RATE_LIMIT;
        }
        $limit = (int) $env;

        return $limit < 1 ? self::DEFAULT_RATE_LIMIT : $limit;
    }

    /**
     * Generate a new API key for an application.
     *
     * @param string $applicationId Application UUID
     * @param string|null $name Optional name for the key
     * @param string $scope Permission scope: 'read' or 'write'
     * @param int $rateLimitPerHour Rate limit per hour
     * @param \DateTimeInterface|null $expiresAt Optional expiration date
     * @param string|null $rotatedFrom The key this one replaces, when it is issued by {@see self::rotate()}
     * @return array{key: string, record: array<string, mixed>|false} Contains 'key' (plain text, show once) and 'record' (database record)
     */
    public function generate(
        string $applicationId,
        ?string $name = null,
        string $scope = 'read',
        int $rateLimitPerHour = self::DEFAULT_RATE_LIMIT,
        ?\DateTimeInterface $expiresAt = null,
        ?string $rotatedFrom = null
    ): array {
        // Generate the key
        $environment = getenv('APP_ENV') === 'production' ? 'live' : 'test';
        $randomPart  = bin2hex(random_bytes(self::KEY_RANDOM_LENGTH / 2));
        $plainKey    = sprintf('%s_%s_%s', self::KEY_PREFIX, $environment, $randomPart);

        // Hash for storage
        $keyHash   = hash('sha256', $plainKey);
        $keyPrefix = substr($plainKey, 0, 20);

        $stmt = $this->db->prepare(
            'INSERT INTO api_keys (application_id, key_hash, key_prefix, name, scope, rate_limit_per_hour, expires_at, rotated_from)
             VALUES (:app_id, :key_hash, :key_prefix, :name, :scope, :rate_limit, :expires_at, :rotated_from)
             RETURNING id, key_prefix, name, scope, rate_limit_per_hour, is_active, expires_at, created_at, rotated_from'
        );

        $stmt->execute([
            'app_id'       => $applicationId,
            'key_hash'     => $keyHash,
            'key_prefix'   => $keyPrefix,
            'name'         => $name,
            'scope'        => $scope,
            'rate_limit'   => $rateLimitPerHour,
            'expires_at'   => $expiresAt?->format('Y-m-d H:i:s'),
            'rotated_from' => $rotatedFrom,
        ]);

        /** @var array<string, mixed>|false $record */
        $record = $stmt->fetch();

        return [
            'key'    => $plainKey,  // Only returned once, never stored
            'record' => $record,
        ];
    }

    public static function isWellFormed(#[\SensitiveParameter] string $key): bool
    {
        return preg_match(self::PATTERN, $key) === 1;
    }

    /**
     * The stored key with this plaintext (by its hash), whether or not it is usable, or null when none is stored.
     *
     * @return array{id: string, application_id: string, is_system: bool, live: bool}|null `live` is {@see self::isLive()}
     */
    public function findByKey(#[\SensitiveParameter] string $plainKey): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT k.id, k.application_id, k.is_active, k.expires_at, a.is_system
             FROM api_keys k
             JOIN applications a ON k.application_id = a.id
             WHERE k.key_hash = :key_hash'
        );
        $stmt->execute(['key_hash' => hash('sha256', $plainKey)]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        if ($row === false || !is_string($row['id'] ?? null) || !is_string($row['application_id'] ?? null)) {
            return null;
        }

        return [
            'id'             => $row['id'],
            'application_id' => $row['application_id'],
            'is_system'      => ( $row['is_system'] ?? null ) === true || ( $row['is_system'] ?? null ) === 't',
            'live'           => self::isLive($row),
        ];
    }

    /**
     * Store an existing well-formed key (by its hash) under an application, so a key generated elsewhere can be used.
     * The insert itself requires the application to be approved and active, so an application disabled a moment ago
     * cannot receive a key that {@see self::validate()} would refuse.
     *
     * @return array<string, mixed> the stored record (never the hash or the key)
     * @throws \InvalidArgumentException when the key is malformed
     * @throws ConflictException when a row with the same hash exists; that row is left untouched
     * @throws \DomainException when the application does not exist or is not approved and active; nothing is stored
     * @throws ConcurrentKeyChangeException when nothing was stored although the key is absent and the application usable
     */
    public function register(#[\SensitiveParameter] string $plainKey, string $applicationId, ?string $name, string $scope, int $rateLimitPerHour): array
    {
        if (!self::isWellFormed($plainKey)) {
            throw new \InvalidArgumentException('Malformed API key.');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO api_keys (application_id, key_hash, key_prefix, name, scope, rate_limit_per_hour)
             SELECT a.id, :key_hash, :key_prefix, :name, :scope, :rate_limit
             FROM applications a
             WHERE a.id = :app_id AND a.is_active AND a.status = 'approved'
             ON CONFLICT (key_hash) DO NOTHING
             RETURNING id, key_prefix, name, scope, rate_limit_per_hour, is_active, expires_at, created_at, rotated_from"
        );
        $stmt->execute([
            'app_id'     => $applicationId,
            'key_hash'   => hash('sha256', $plainKey),
            'key_prefix' => substr($plainKey, 0, 20),
            'name'       => $name,
            'scope'      => $scope,
            'rate_limit' => $rateLimitPerHour,
        ]);

        /** @var array<string, mixed>|false $record */
        $record = $stmt->fetch();
        if ($record === false) {
            // No row: the hash is taken (the stored row wins, whatever its application, so a repeated run reports the
            // key rather than the application), or the application is not usable, or another process changed things
            // between the insert and these look-ups.
            if ($this->findByKey($plainKey) !== null) {
                throw new ConflictException('This API key is already registered.');
            }
            $usable = $this->db->prepare("SELECT 1 FROM applications WHERE id = :app_id AND is_active AND status = 'approved'");
            $usable->execute(['app_id' => $applicationId]);
            if ($usable->fetchColumn() === false) {
                throw new \DomainException('The application is not approved and active.');
            }
            throw new ConcurrentKeyChangeException('The key changed while it was being registered.');
        }

        return $record;
    }

    /**
     * Validate an API key and return its details.
     *
     * @param string $plainKey The plain text API key
     * @return array<string, mixed>|null Key details with application info, or null if invalid
     */
    public function validate(string $plainKey): ?array
    {
        $keyHash = hash('sha256', $plainKey);

        $stmt = $this->db->prepare(
            'SELECT k.id, k.application_id, k.key_prefix, k.name, k.scope,
                    k.rate_limit_per_hour, k.is_active, k.last_used_at, k.expires_at,
                    a.id AS app_uuid, a.name AS app_name, a.zitadel_user_id,
                    a.is_active AS app_is_active, a.status AS app_status, a.is_system AS app_is_system
             FROM api_keys k
             JOIN applications a ON k.application_id = a.id
             WHERE k.key_hash = :key_hash'
        );

        $stmt->execute(['key_hash' => $keyHash]);
        /** @var array<string, mixed>|false $result */
        $result = $stmt->fetch();

        if (!is_array($result)) {
            return null;
        }

        // Check if key and application are active, and application is approved
        if (empty($result['is_active']) || empty($result['app_is_active'])) {
            return null;
        }

        // Check application status (only approved applications can use API keys)
        if (!isset($result['app_status']) || $result['app_status'] !== 'approved') {
            return null;
        }

        if (self::isExpired($result['expires_at'])) {
            return null;
        }

        // Update last used timestamp
        if (isset($result['id']) && is_string($result['id'])) {
            $this->updateLastUsed($result['id']);
        }

        return $result;
    }

    /**
     * Whether a key row (from {@see self::lockById()} or {@see self::getById()}) is live: active, and not expired.
     *
     * @param array<string, mixed> $row
     */
    public static function isLive(array $row): bool
    {
        $active = $row['is_active'] ?? null;

        return ( $active === true || $active === 't' ) && !self::isExpired($row['expires_at'] ?? null);
    }

    /** Whether an `expires_at` value is in the past (read in the Europe/Vatican time zone, for consistency). */
    private static function isExpired(mixed $expiresAt): bool
    {
        if (!is_string($expiresAt)) {
            return false;
        }
        $tz = new \DateTimeZone('Europe/Vatican');

        return new \DateTimeImmutable($expiresAt, $tz) < new \DateTimeImmutable('now', $tz);
    }

    /**
     * Update the last_used_at timestamp for a key, at most once a minute.
     *
     * last_used_at is TIMESTAMP WITHOUT TIME ZONE written from CURRENT_TIMESTAMP in the session
     * time zone, so the throttle compares against LOCALTIMESTAMP (same zone, same type).
     *
     * @param string $keyId Key UUID
     */
    private function updateLastUsed(string $keyId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE api_keys SET last_used_at = CURRENT_TIMESTAMP
             WHERE id = :id AND (last_used_at IS NULL OR last_used_at < LOCALTIMESTAMP - interval '1 minute')"
        );
        $stmt->execute(['id' => $keyId]);
    }

    /**
     * Get all keys for an application.
     *
     * @param string $applicationId Application UUID
     * @return array<int, array<string, mixed>> List of keys (without hashes)
     */
    public function getByApplication(string $applicationId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, key_prefix, name, scope, rate_limit_per_hour, is_active,
                    last_used_at, expires_at, created_at, rotated_from
             FROM api_keys
             WHERE application_id = :app_id
             ORDER BY created_at DESC'
        );

        $stmt->execute(['app_id' => $applicationId]);

        /** @var array<int, array<string, mixed>> */
        return $stmt->fetchAll();
    }

    /**
     * Get a key by ID.
     *
     * @param string $id Key UUID
     * @return array<string, mixed>|null Key details or null if not found
     */
    public function getById(string $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT k.id, k.application_id, k.key_prefix, k.name, k.scope,
                    k.rate_limit_per_hour, k.is_active, k.last_used_at, k.expires_at,
                    k.created_at, a.zitadel_user_id
             FROM api_keys k
             JOIN applications a ON k.application_id = a.id
             WHERE k.id = :id'
        );

        $stmt->execute(['id' => $id]);
        /** @var array<string, mixed>|false $result */
        $result = $stmt->fetch();

        return is_array($result) ? $result : null;
    }

    /**
     * Get a key by ID and lock its row until the transaction ends (`SELECT … FOR UPDATE`), so that a limit read here is
     * still the limit when the transaction writes. Call it inside {@see self::transactional()}.
     *
     * @param string $id Key UUID
     * @return array<string, mixed>|null The columns of {@see self::getById()}, or null if not found
     */
    public function lockById(string $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT k.id, k.application_id, k.key_prefix, k.name, k.scope,
                    k.rate_limit_per_hour, k.is_active, k.last_used_at, k.expires_at,
                    k.created_at, a.zitadel_user_id
             FROM api_keys k
             JOIN applications a ON k.application_id = a.id
             WHERE k.id = :id
             FOR UPDATE OF k'
        );

        $stmt->execute(['id' => $id]);
        /** @var array<string, mixed>|false $result */
        $result = $stmt->fetch();

        return is_array($result) ? $result : null;
    }

    /**
     * Set a key's hourly limit. Administrators only: the caller checks that, and writes the audit row in the same
     * transaction, after {@see self::lockById()}.
     *
     * @param string $keyId Key UUID
     * @param int $perHour New limit per hour
     * @return array<string, mixed>|null The key as this update left it (no owner, no hash), or null if no key was updated
     */
    public function setRateLimit(string $keyId, int $perHour): ?array
    {
        $stmt = $this->db->prepare(
            'UPDATE api_keys SET rate_limit_per_hour = :limit WHERE id = :id
             RETURNING id, application_id, key_prefix, name, scope, rate_limit_per_hour, is_active, last_used_at, expires_at, created_at'
        );
        $stmt->execute(['limit' => $perHour, 'id' => $keyId]);
        /** @var array<string, mixed>|false $result */
        $result = $stmt->fetch();

        return is_array($result) ? $result : null;
    }

    /**
     * Revoke (deactivate) an API key.
     *
     * @param string $keyId Key UUID
     * @param string $userId Owner's Zitadel user ID (for authorization)
     * @return bool True if revoked, false if not found/unauthorized
     */
    public function revoke(string $keyId, string $userId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE api_keys k
             SET is_active = FALSE
             FROM applications a
             WHERE k.id = :key_id
               AND k.application_id = a.id
               AND a.zitadel_user_id = :user_id'
        );

        $stmt->execute(['key_id' => $keyId, 'user_id' => $userId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Delete an API key permanently.
     *
     * @param string $keyId Key UUID
     * @param string $userId Owner's Zitadel user ID (for authorization)
     * @param string $appId Application UUID (to prevent cross-application deletion)
     * @return bool True if deleted, false if not found/unauthorized
     */
    public function delete(string $keyId, string $userId, string $appId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM api_keys k
             USING applications a
             WHERE k.id = :key_id
               AND k.application_id = a.id
               AND a.id = :app_id
               AND a.zitadel_user_id = :user_id'
        );

        $stmt->execute(['key_id' => $keyId, 'user_id' => $userId, 'app_id' => $appId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Rotate an API key: revoke it and issue a successor with the same name (marked rotated), scope, limit and expiry.
     *
     * One transaction: the key is read with its row locked, must be active and not expired, and is revoked before the
     * successor is inserted, with `rotated_from` naming the key it replaces. A rotation repeated on the same key, or run concurrently with another, therefore finds it
     * revoked and is refused, so one key never hands its limit (which an administrator may have raised above the
     * developer cap) to more than one successor; and the successor gets the limit as it stands under the lock, after any
     * administrator change that committed first.
     *
     * @param string $keyId Current key UUID
     * @param string $userId Owner's Zitadel user ID (for authorization)
     * @return array{key: string, record: array<string, mixed>|false}|null New key details, or null if not found or not the owner's
     * @throws ConflictException when the key is revoked or expired
     */
    public function rotate(string $keyId, string $userId): ?array
    {
        return $this->transactional(function () use ($keyId, $userId): ?array {
            $oldKey = $this->lockById($keyId);

            if ($oldKey === null || $oldKey['zitadel_user_id'] !== $userId) {
                return null;
            }

            if (!isset($oldKey['application_id']) || !is_string($oldKey['application_id'])) {
                throw new \InvalidArgumentException(
                    'Cannot rotate API key: missing or invalid application_id'
                );
            }

            if (!self::isLive($oldKey)) {
                throw new ConflictException(self::RETIRED_KEY . ' It cannot be rotated.');
            }

            $revoke = $this->db->prepare('UPDATE api_keys SET is_active = FALSE WHERE id = :id AND is_active = TRUE');
            $revoke->execute(['id' => $keyId]);
            if ($revoke->rowCount() !== 1) {
                // Unreachable while the row is locked; refuse rather than issue a second successor.
                throw new ConflictException(self::RETIRED_KEY . ' It cannot be rotated.');
            }

            // Generate new key with same settings (using Europe/Vatican timezone for consistency)
            $expiresAtValue = $oldKey['expires_at'];
            $expiresAt      = null;
            if (is_string($expiresAtValue)) {
                $tz        = new \DateTimeZone('Europe/Vatican');
                $expiresAt = new \DateTimeImmutable($expiresAtValue, $tz);
            }

            $oldName   = is_string($oldKey['name']) ? $oldKey['name'] : null;
            $scope     = is_string($oldKey['scope']) ? $oldKey['scope'] : 'read';
            $rateLimit = is_int($oldKey['rate_limit_per_hour']) ? $oldKey['rate_limit_per_hour'] : self::DEFAULT_RATE_LIMIT;

            return $this->generate(
                $oldKey['application_id'],
                $oldName !== null ? $oldName . ' (rotated)' : null,
                $scope,
                $rateLimit,
                $expiresAt,
                $keyId
            );
        });
    }

    /**
     * Count active keys for an application.
     *
     * @param string $applicationId Application UUID
     * @return int Number of active keys
     */
    public function countActiveByApplication(string $applicationId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM api_keys
             WHERE application_id = :app_id AND is_active = TRUE'
        );

        $stmt->execute(['app_id' => $applicationId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Count active keys for multiple applications in a single query.
     *
     * Avoids N+1 queries when listing applications with their key counts.
     *
     * @param array<string> $applicationIds List of application UUIDs
     * @return array<string, int> Map of application_id => count
     */
    public function countActiveByApplications(array $applicationIds): array
    {
        if (empty($applicationIds)) {
            return [];
        }

        // Build placeholders for IN clause
        $placeholders = [];
        $params       = [];
        foreach ($applicationIds as $i => $id) {
            $placeholder           = ":app_id_{$i}";
            $placeholders[]        = $placeholder;
            $params["app_id_{$i}"] = $id;
        }

        $inClause = implode(', ', $placeholders);
        $stmt     = $this->db->prepare(
            "SELECT application_id, COUNT(*) as count FROM api_keys
             WHERE application_id IN ({$inClause}) AND is_active = TRUE
             GROUP BY application_id"
        );

        $stmt->execute($params);

        $counts = [];
        // Initialize all IDs with 0 (applications with no keys won't be in result)
        foreach ($applicationIds as $id) {
            $counts[$id] = 0;
        }

        while ($row = $stmt->fetch()) {
            if (is_array($row) && isset($row['application_id'], $row['count'])) {
                $appId = $row['application_id'];
                $count = $row['count'];
                if (is_string($appId) && ( is_int($count) || is_string($count) )) {
                    $counts[$appId] = (int) $count;
                }
            }
        }

        return $counts;
    }

    /**
     * Get usage statistics for a key.
     *
     * @param string $keyId Key UUID
     * @return array<string, mixed> Usage statistics
     */
    public function getUsageStats(string $keyId): array
    {
        $key = $this->getById($keyId);

        if (!$key) {
            return [];
        }

        return [
            'key_id'              => $keyId,
            'key_prefix'          => $key['key_prefix'],
            'last_used_at'        => $key['last_used_at'],
            'is_active'           => $key['is_active'],
            'expires_at'          => $key['expires_at'],
            'rate_limit_per_hour' => $key['rate_limit_per_hour'],
        ];
    }
}
