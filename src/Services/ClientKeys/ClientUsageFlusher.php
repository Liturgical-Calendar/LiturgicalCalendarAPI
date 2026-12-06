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
 *
 * A crash or store failure after the commit and before the DEL re-adds that key's counts on the next run. That
 * overcount is accepted: the counts are advisory usage statistics.
 *
 * Fields that can never be flushed (an id that is not a UUID, or an installation or client key deleted since the
 * count was taken) are skipped and counted, so one bad field cannot wedge a key. Each key is isolated: a failure
 * on one does not stop the others, and the first failure is rethrown after all have been tried.
 */
class ClientUsageFlusher
{
    private const PREFIX = 'litcal:client-usage:';
    private const UUID   = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private int $skipped = 0;

    public function __construct(private readonly KeyValueStore $store, private readonly InstallationRepository $repo)
    {
    }

    /** Fields skipped (invalid ids or vanished parent rows) by the last {@see flush()}. */
    public function skipped(): int
    {
        return $this->skipped;
    }

    /**
     * @return int Rows upserted.
     * @throws \Throwable The first per-key failure, after every key has been tried.
     */
    public function flush(): int
    {
        $this->skipped = 0;
        $rows          = 0;
        $first         = null;

        // Leftovers from a failed run first: litcal:client-usage:flushing:{date}:{uniqid}.
        foreach ($this->store->keys(self::PREFIX . 'flushing:*') as $key) {
            $parts = explode(':', substr($key, strlen(self::PREFIX . 'flushing:')));
            $rows += $this->tryFlushKey($key, $parts[0], $first);
        }

        // The pattern cannot match "flushing:…" keys: a day key's first character after the prefix is a year digit.
        foreach ($this->store->keys(self::PREFIX . '2???-??-??') as $key) {
            $day      = substr($key, strlen(self::PREFIX));
            $flushing = self::PREFIX . 'flushing:' . $day . ':' . uniqid('', true);
            try {
                if (!$this->store->rename($key, $flushing)) {
                    continue;
                }
            } catch (\Throwable $e) {
                $first ??= $e;
                continue;
            }
            $rows += $this->tryFlushKey($flushing, $day, $first);
        }

        if ($first !== null) {
            throw $first;
        }

        return $rows;
    }

    private function tryFlushKey(string $key, string $day, ?\Throwable &$first): int
    {
        try {
            return $this->flushKey($key, $day);
        } catch (\Throwable $e) {
            $first ??= $e;

            return 0;
        }
    }

    private function flushKey(string $key, string $day): int
    {
        $fields  = $this->store->hGetAll($key);
        $rows    = 0;
        $skipped = 0;
        $this->repo->transactional(function () use ($fields, $day, &$rows, &$skipped): void {
            $rows    = 0;
            $skipped = 0;
            foreach ($fields as $field => $count) {
                // Field is "{installationId}:{clientKeyId}".
                $ids = explode(':', (string) $field, 2);
                if (
                    count($ids) !== 2
                    || preg_match(self::UUID, $ids[0]) !== 1
                    || preg_match(self::UUID, $ids[1]) !== 1
                    || (int) $count <= 0
                ) {
                    ++$skipped;
                    continue;
                }
                if ($this->repo->addUsage($day, $ids[0], $ids[1], (int) $count)) {
                    ++$rows;
                } else {
                    ++$skipped;
                }
            }
        });
        $this->skipped += $skipped;
        $this->store->del($key);

        return $rows;
    }
}
