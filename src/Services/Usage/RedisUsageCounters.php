<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Usage;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;
use Psr\Log\LoggerInterface;

/**
 * Daily answered-request counts in a {@see KeyValueStore}: one hash per UTC day, `litcal:usage:{YYYY-MM-DD}`, whose
 * fields are `{source}:{credentialId}:{route}`. No IP address is kept. Store errors never propagate; they are logged
 * once per process.
 */
final class RedisUsageCounters implements UsageCounters
{
    public const PREFIX = 'litcal:usage:';
    private const TTL   = 259200;

    private static bool $logged = false;

    public function __construct(private readonly KeyValueStore $store, private readonly ?LoggerInterface $logger = null)
    {
    }

    public function add(UsageSource $source, string $credentialId, string $route, \DateTimeImmutable $now): void
    {
        $key = self::PREFIX . $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
        try {
            $this->store->hIncrBy($key, $source->value . ':' . $credentialId . ':' . $route, 1);
            $this->store->expire($key, self::TTL);
        } catch (KeyValueStoreException $e) {
            $this->logOnce($e);
        }
    }

    /**
     * The flusher that moves these counts into `usage_daily`. A field whose source is unknown, or that is not
     * `{source}:{credentialId}:{route}` with a route and ids that fit their columns, is skipped.
     */
    public static function flusher(KeyValueStore $store, UsageRepository $repo): DailyHashFlusher
    {
        return new DailyHashFlusher(
            $store,
            self::PREFIX,
            static function (\Closure $work) use ($repo): void {
                $repo->transactional($work);
            },
            static function (string $day, string $field, int $count) use ($repo): bool {
                $parts  = explode(':', $field, 3);
                $source = UsageSource::tryFrom($parts[0]);
                if ($source === null || count($parts) !== 3 || $parts[2] === '' || strlen($parts[1]) > 36 || strlen($parts[2]) > 40) {
                    return false;
                }
                $repo->add($day, $source, $parts[1], $parts[2], $count);

                return true;
            }
        );
    }

    /** @internal For the test suite. */
    public static function resetLoggedState(): void
    {
        self::$logged = false;
    }

    private function logOnce(KeyValueStoreException $e): void
    {
        if (self::$logged) {
            return;
        }
        self::$logged = true;
        $message      = 'Usage counters unavailable, continuing without them: ' . $e->getMessage();
        if ($this->logger !== null) {
            $this->logger->warning($message);

            return;
        }
        error_log($message);
    }
}
