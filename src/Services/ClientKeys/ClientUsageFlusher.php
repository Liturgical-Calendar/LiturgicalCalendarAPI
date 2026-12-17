<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\Usage\DailyHashFlusher;

/**
 * Moves the daily per-website usage counts from the key-value store into Postgres, through {@see DailyHashFlusher}
 * (which documents the rename-then-delete protocol).
 *
 * Fields that can never be flushed (an id that is not a UUID, or an installation or client key deleted since the
 * count was taken) are skipped and counted.
 */
class ClientUsageFlusher
{
    private const PREFIX = 'litcal:client-usage:';
    private const UUID   = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private DailyHashFlusher $inner;

    public function __construct(KeyValueStore $store, InstallationRepository $repo)
    {
        $this->inner = new DailyHashFlusher(
            $store,
            self::PREFIX,
            static function (\Closure $work) use ($repo): void {
                $repo->transactional($work);
            },
            static function (string $day, string $field, int $count) use ($repo): bool {
                // Field is "{installationId}:{clientKeyId}".
                $ids = explode(':', $field, 2);
                if (count($ids) !== 2 || preg_match(self::UUID, $ids[0]) !== 1 || preg_match(self::UUID, $ids[1]) !== 1) {
                    return false;
                }

                return $repo->addUsage($day, $ids[0], $ids[1], $count);
            }
        );
    }

    /** Fields skipped (invalid ids or vanished parent rows) by the last {@see flush()}. */
    public function skipped(): int
    {
        return $this->inner->skipped();
    }

    /**
     * @return int Rows upserted.
     * @throws \Throwable The first per-key failure, after every key has been tried.
     */
    public function flush(): int
    {
        return $this->inner->flush();
    }
}
