<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use LiturgicalCalendar\Api\Repositories\InstallationRepository;

/**
 * Moves the daily per-website usage counts from the key-value store into Postgres.
 *
 * Each day hash is first renamed to a private "flushing" key, so counts arriving during the flush start a fresh
 * hash and are never lost; the flushing key is deleted only after its rows are committed. A failed run leaves it,
 * and the next run flushes it first.
 */
class ClientUsageFlusher
{
    private const PREFIX = 'litcal:client-usage:';

    public function __construct(private readonly KeyValueStore $store, private readonly InstallationRepository $repo)
    {
    }

    /**
     * @return int Rows upserted.
     * @throws KeyValueStoreException When the store fails; the database error itself when Postgres fails.
     */
    public function flush(): int
    {
        $rows = 0;

        // Leftovers from a failed run first: litcal:client-usage:flushing:{date}:{uniqid}.
        foreach ($this->store->keys(self::PREFIX . 'flushing:*') as $key) {
            $parts = explode(':', substr($key, strlen(self::PREFIX . 'flushing:')));
            $rows += $this->flushKey($key, $parts[0]);
        }

        // The pattern cannot match "flushing:…" keys: a day key's first character after the prefix is a year digit.
        foreach ($this->store->keys(self::PREFIX . '2???-??-??') as $key) {
            $day      = substr($key, strlen(self::PREFIX));
            $flushing = self::PREFIX . 'flushing:' . $day . ':' . uniqid('', true);
            if (!$this->store->rename($key, $flushing)) {
                continue;
            }
            $rows += $this->flushKey($flushing, $day);
        }

        return $rows;
    }

    private function flushKey(string $key, string $day): int
    {
        $fields = $this->store->hGetAll($key);
        $rows   = 0;
        $this->repo->transactional(function () use ($fields, $day, &$rows): void {
            $rows = 0;
            foreach ($fields as $field => $count) {
                // Field is "{installationId}:{clientKeyId}".
                $ids = explode(':', (string) $field, 2);
                if (count($ids) !== 2 || (int) $count <= 0) {
                    continue;
                }
                $this->repo->addUsage($day, $ids[0], $ids[1], (int) $count);
                ++$rows;
            }
        });
        $this->store->del($key);

        return $rows;
    }
}
