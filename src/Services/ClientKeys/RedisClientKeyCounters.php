<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use Psr\Log\LoggerInterface;

/**
 * Hourly per-website counters and daily per-key usage counts, kept in a {@see KeyValueStore}.
 * Store errors never propagate: counting degrades to "unavailable" and is logged once per process.
 */
final class RedisClientKeyCounters implements ClientKeyCounters
{
    private const SITE_PREFIX  = 'litcal:client-site:';
    private const USAGE_PREFIX = 'litcal:client-usage:';
    private const SITE_TTL     = 7200;
    private const USAGE_TTL    = 259200;

    private static bool $logged = false;

    public function __construct(private readonly KeyValueStore $store, private readonly ?LoggerInterface $logger = null)
    {
    }

    public static function fromEnvOrNull(?LoggerInterface $logger = null): ClientKeyCounters
    {
        $store = RedisKeyValueStore::fromEnv($logger);

        return $store === null ? new NullClientKeyCounters() : new self($store, $logger);
    }

    public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int
    {
        $key = self::SITE_PREFIX . $installationId . ':' . $this->utc($now)->format('YmdH');
        try {
            $count = $this->store->incr($key);
            if ($count === 1) {
                $this->store->expire($key, self::SITE_TTL);
            }

            return $count;
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);

            return null;
        }
    }

    public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void
    {
        $key = self::USAGE_PREFIX . $this->utc($now)->format('Y-m-d');
        try {
            $this->store->hIncrBy($key, $installationId . ':' . $clientKeyId, 1);
            $this->store->expire($key, self::USAGE_TTL);
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);
        }
    }

    /** @internal For the test suite. */
    public static function resetLoggedState(): void
    {
        self::$logged = false;
    }

    private function utc(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->setTimezone(new \DateTimeZone('UTC'));
    }

    private function logOnce(KeyValueStoreException $e): void
    {
        if (self::$logged) {
            return;
        }
        self::$logged = true;
        $message      = 'Client key counters unavailable, continuing without them: ' . $e->getMessage();
        if ($this->logger !== null) {
            $this->logger->warning($message);

            return;
        }
        error_log($message);
    }
}
