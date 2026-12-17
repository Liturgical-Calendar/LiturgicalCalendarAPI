<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

/**
 * A {@see KeyValueStore} for one request that opens its connection on the first command, so a request that never
 * needs Redis never connects. A failed connect, or a connection lost later, is remembered: every later command fails
 * at once with {@see KeyValueStoreException} instead of waiting on another timeout.
 */
final class LazyKeyValueStore implements KeyValueStore
{
    private ?KeyValueStore $inner = null;

    private bool $failed = false;

    /** @param \Closure(): ?KeyValueStore $connect Opens the connection; null when it cannot. */
    public function __construct(private readonly \Closure $connect)
    {
    }

    public function incr(string $key): int
    {
        return $this->call(static fn (KeyValueStore $s): int => $s->incr($key));
    }

    public function expire(string $key, int $seconds): void
    {
        $this->call(static fn (KeyValueStore $s): null => $s->expire($key, $seconds));
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        return $this->call(static fn (KeyValueStore $s): int => $s->hIncrBy($key, $field, $by));
    }

    public function hGetAll(string $key): array
    {
        return $this->call(static fn (KeyValueStore $s): array => $s->hGetAll($key));
    }

    public function hMGet(string $key, array $fields): array
    {
        return $this->call(static fn (KeyValueStore $s): array => $s->hMGet($key, $fields));
    }

    public function hMSet(string $key, array $values): void
    {
        $this->call(static fn (KeyValueStore $s): null => $s->hMSet($key, $values));
    }

    public function setNx(string $key, string $value, int $seconds): bool
    {
        return $this->call(static fn (KeyValueStore $s): bool => $s->setNx($key, $value, $seconds));
    }

    public function get(string $key): ?string
    {
        return $this->call(static fn (KeyValueStore $s): ?string => $s->get($key));
    }

    public function setEx(string $key, string $value, int $seconds): void
    {
        $this->call(static fn (KeyValueStore $s): null => $s->setEx($key, $value, $seconds));
    }

    public function exists(string $key): bool
    {
        return $this->call(static fn (KeyValueStore $s): bool => $s->exists($key));
    }

    public function del(string ...$keys): void
    {
        $this->call(static fn (KeyValueStore $s): null => $s->del(...$keys));
    }

    public function rename(string $from, string $to): bool
    {
        return $this->call(static fn (KeyValueStore $s): bool => $s->rename($from, $to));
    }

    public function keys(string $pattern): array
    {
        return $this->call(static fn (KeyValueStore $s): array => $s->keys($pattern));
    }

    /**
     * @template T
     * @param \Closure(KeyValueStore): T $command
     * @return T
     * @throws KeyValueStoreException
     */
    private function call(\Closure $command): mixed
    {
        if ($this->failed) {
            throw KeyValueStoreException::connectionFailure('Key-value store unavailable for this request');
        }
        if ($this->inner === null) {
            $inner = ( $this->connect )();
            if ($inner === null) {
                $this->failed = true;
                throw KeyValueStoreException::connectionFailure('Could not connect to the key-value store');
            }
            $this->inner = $inner;
        }

        try {
            return $command($this->inner);
        } catch (KeyValueStoreException $e) {
            if ($e->isConnectionFailure()) {
                $this->failed = true;
            }
            throw $e;
        }
    }
}
