<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Usage;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;

/**
 * Moves per-day hashes of counts (`{prefix}{YYYY-MM-DD}`, field => count) from the key-value store into Postgres.
 *
 * Each day hash is first renamed to a private "flushing" key, so counts arriving during the flush start a fresh
 * hash and are never lost; the flushing key is deleted only after its rows are committed. A failed run leaves it,
 * and the next run flushes it first.
 *
 * A crash or store failure after the commit and before the DEL re-adds that key's counts on the next run. That
 * overcount is accepted: the counts are advisory usage statistics.
 *
 * Fields that can never be flushed (the writer answers false) are skipped and counted, so one bad field cannot
 * wedge a key. Each key is isolated: a failure on one does not stop the others, and the first failure is rethrown
 * after all have been tried. Only keys under this flusher's own prefix are touched.
 */
final class DailyHashFlusher
{
    private int $skipped = 0;

    /**
     * @param string                              $prefix        Key prefix ending in ':' (e.g. `litcal:usage:`).
     * @param \Closure(\Closure): void            $transactional Runs the given closure in one database transaction.
     * @param \Closure(string, string, int): bool $write         `(day, field, count)`: false when the field is skipped.
     */
    public function __construct(
        private readonly KeyValueStore $store,
        private readonly string $prefix,
        private readonly \Closure $transactional,
        private readonly \Closure $write
    ) {
    }

    /** Fields skipped by the last {@see flush()}. */
    public function skipped(): int
    {
        return $this->skipped;
    }

    /**
     * @return int Rows written.
     * @throws \Throwable The first per-key failure, after every key has been tried.
     */
    public function flush(): int
    {
        $this->skipped = 0;
        $rows          = 0;
        $first         = null;

        // Leftovers from a failed run first: {prefix}flushing:{date}:{uniqid}.
        foreach ($this->store->keys($this->prefix . 'flushing:*') as $key) {
            $parts = explode(':', substr($key, strlen($this->prefix . 'flushing:')));
            $rows += $this->tryFlushKey($key, $parts[0], $first);
        }

        // The pattern cannot match "flushing:…" keys: a day key's first character after the prefix is a year digit.
        foreach ($this->store->keys($this->prefix . '2???-??-??') as $key) {
            $day      = substr($key, strlen($this->prefix));
            $flushing = $this->prefix . 'flushing:' . $day . ':' . uniqid('', true);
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
        ( $this->transactional )(function () use ($fields, $day, &$rows, &$skipped): void {
            $rows    = 0;
            $skipped = 0;
            foreach ($fields as $field => $count) {
                if ((int) $count <= 0 || !( $this->write )($day, (string) $field, (int) $count)) {
                    ++$skipped;
                    continue;
                }
                ++$rows;
            }
        });
        $this->skipped += $skipped;
        $this->store->del($key);

        return $rows;
    }
}
