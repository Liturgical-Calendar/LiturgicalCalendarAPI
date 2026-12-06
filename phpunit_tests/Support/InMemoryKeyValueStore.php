<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;

/**
 * Array-backed {@see KeyValueStore} for tests. TTLs are recorded, not enforced; `failAll(true)` makes every method throw.
 */
final class InMemoryKeyValueStore implements KeyValueStore
{
    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, array<string, string>> */
    private array $hashes = [];

    /** @var array<string, int> */
    private array $ttls = [];

    private bool $fail = false;

    public function failAll(bool $fail): void
    {
        $this->fail = $fail;
    }

    /** Remaining TTL as last set by expire(), or null when none. */
    public function ttl(string $key): ?int
    {
        return $this->ttls[$key] ?? null;
    }

    public function incr(string $key): int
    {
        $this->guard();
        $this->counters[$key] = ( $this->counters[$key] ?? 0 ) + 1;

        return $this->counters[$key];
    }

    public function expire(string $key, int $seconds): void
    {
        $this->guard();
        // No-op for a missing key, like Redis.
        if ($this->exists($key)) {
            $this->ttls[$key] = $seconds;
        }
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        $this->guard();
        $value                      = (int) ( $this->hashes[$key][$field] ?? 0 ) + $by;
        $this->hashes[$key][$field] = (string) $value;

        return $value;
    }

    public function hGetAll(string $key): array
    {
        $this->guard();

        return $this->hashes[$key] ?? [];
    }

    public function hMSet(string $key, array $values): void
    {
        $this->guard();
        foreach ($values as $field => $value) {
            $this->hashes[$key][(string) $field] = $value;
        }
    }

    public function exists(string $key): bool
    {
        $this->guard();

        return isset($this->counters[$key]) || isset($this->hashes[$key]);
    }

    public function del(string ...$keys): void
    {
        $this->guard();
        foreach ($keys as $key) {
            unset($this->counters[$key], $this->hashes[$key], $this->ttls[$key]);
        }
    }

    public function rename(string $from, string $to): bool
    {
        $this->guard();
        if (!$this->exists($from)) {
            return false;
        }
        $this->del($to);
        foreach (['counters', 'hashes', 'ttls'] as $bag) {
            if (isset($this->$bag[$from])) {
                $this->$bag[$to] = $this->$bag[$from];
                unset($this->$bag[$from]);
            }
        }

        return true;
    }

    public function keys(string $pattern): array
    {
        $this->guard();
        $all = array_unique(array_merge(array_keys($this->counters), array_keys($this->hashes)));

        return array_values(array_filter($all, static fn (string $key): bool => fnmatch($pattern, $key)));
    }

    private function guard(): void
    {
        if ($this->fail) {
            throw new KeyValueStoreException('InMemoryKeyValueStore forced failure');
        }
    }
}
