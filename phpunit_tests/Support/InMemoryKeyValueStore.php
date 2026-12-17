<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStore;
use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;

/**
 * Array-backed {@see KeyValueStore} for tests. TTLs are recorded, not enforced; `failAll(true)` makes every method throw.
 * `$calls` counts each command by name.
 */
final class InMemoryKeyValueStore implements KeyValueStore
{
    /** @var array<string, int> */
    private array $counters = [];

    /** @var array<string, array<string, string>> */
    private array $hashes = [];

    /** @var array<string, string> */
    private array $strings = [];

    /** @var array<string, int> */
    private array $ttls = [];

    /** @var array<string, int> */
    public array $calls = [];

    private bool $fail = false;

    /** @var array<string, true> */
    private array $failCommands = [];

    public function failAll(bool $fail): void
    {
        $this->fail = $fail;
    }

    /** Makes only the named command throw, leaving the others working. */
    public function failCommand(string $command): void
    {
        $this->failCommands[$command] = true;
    }

    /** Remaining TTL as last set by expire(), or null when none. */
    public function ttl(string $key): ?int
    {
        return $this->ttls[$key] ?? null;
    }

    public function incr(string $key): int
    {
        $this->guard('incr');
        $this->counters[$key] = ( $this->counters[$key] ?? 0 ) + 1;

        return $this->counters[$key];
    }

    public function expire(string $key, int $seconds): void
    {
        $this->guard('expire');
        // No-op for a missing key, like Redis.
        if ($this->exists($key)) {
            $this->ttls[$key] = $seconds;
        }
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        $this->guard('hIncrBy');
        $value                      = (int) ( $this->hashes[$key][$field] ?? 0 ) + $by;
        $this->hashes[$key][$field] = (string) $value;

        return $value;
    }

    public function hGetAll(string $key): array
    {
        $this->guard('hGetAll');

        return $this->hashes[$key] ?? [];
    }

    public function hMGet(string $key, array $fields): array
    {
        $this->guard('hMGet');
        $out = [];
        foreach ($fields as $field) {
            $out[$field] = $this->hashes[$key][$field] ?? null;
        }

        return $out;
    }

    public function setNx(string $key, string $value, int $seconds): bool
    {
        $this->guard('setNx');
        if (isset($this->strings[$key]) || isset($this->counters[$key]) || isset($this->hashes[$key])) {
            return false;
        }
        $this->strings[$key] = $value;
        $this->ttls[$key]    = $seconds;

        return true;
    }

    public function get(string $key): ?string
    {
        $this->guard('get');

        return $this->strings[$key] ?? null;
    }

    public function setEx(string $key, string $value, int $seconds): void
    {
        $this->guard('setEx');
        unset($this->counters[$key], $this->hashes[$key]);
        $this->strings[$key] = $value;
        $this->ttls[$key]    = $seconds;
    }

    public function hMSet(string $key, array $values): void
    {
        $this->guard('hMSet');
        foreach ($values as $field => $value) {
            $this->hashes[$key][(string) $field] = $value;
        }
    }

    public function exists(string $key): bool
    {
        $this->guard('exists');

        return isset($this->counters[$key]) || isset($this->hashes[$key]) || isset($this->strings[$key]);
    }

    public function del(string ...$keys): void
    {
        $this->guard('del');
        foreach ($keys as $key) {
            unset($this->counters[$key], $this->hashes[$key], $this->strings[$key], $this->ttls[$key]);
        }
    }

    public function rename(string $from, string $to): bool
    {
        $this->guard('rename');
        if (!$this->exists($from)) {
            return false;
        }
        $this->del($to);
        foreach (['counters', 'hashes', 'strings', 'ttls'] as $bag) {
            if (isset($this->$bag[$from])) {
                $this->$bag[$to] = $this->$bag[$from];
                unset($this->$bag[$from]);
            }
        }

        return true;
    }

    public function keys(string $pattern): array
    {
        $this->guard('keys');
        $all = array_unique(array_merge(array_keys($this->counters), array_keys($this->hashes), array_keys($this->strings)));

        return array_values(array_filter($all, static fn (string $key): bool => fnmatch($pattern, $key)));
    }

    private function guard(string $command): void
    {
        $this->calls[$command] = ( $this->calls[$command] ?? 0 ) + 1;
        if ($this->fail || isset($this->failCommands[$command])) {
            throw new KeyValueStoreException('InMemoryKeyValueStore forced failure');
        }
    }
}
