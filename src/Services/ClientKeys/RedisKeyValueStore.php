<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\RedisConnection;
use Psr\Log\LoggerInterface;

/**
 * {@see KeyValueStore} over a phpredis connection: a thin one-to-one wrapper that turns `\RedisException`
 * and failure returns into {@see KeyValueStoreException}.
 */
final class RedisKeyValueStore implements KeyValueStore
{
    public function __construct(private readonly \Redis $redis)
    {
    }

    /** Null when ext-redis is missing, Redis is not configured, or it cannot be reached. */
    public static function fromEnv(?LoggerInterface $logger = null): ?self
    {
        $redis = RedisConnection::bestEffort($logger);

        return $redis === null ? null : new self($redis);
    }

    public function incr(string $key): int
    {
        return $this->toInt($this->run(fn (): mixed => $this->redis->incr($key), 'INCR'));
    }

    public function expire(string $key, int $seconds): void
    {
        $this->run(fn (): mixed => $this->redis->expire($key, $seconds), 'EXPIRE');
    }

    public function hIncrBy(string $key, string $field, int $by): int
    {
        return $this->toInt($this->run(fn (): mixed => $this->redis->hIncrBy($key, $field, $by), 'HINCRBY'));
    }

    public function hGetAll(string $key): array
    {
        $all = $this->run(fn (): mixed => $this->redis->hGetAll($key), 'HGETALL');
        if (!is_array($all)) {
            throw new KeyValueStoreException('HGETALL returned a non-array');
        }

        $out = [];
        foreach ($all as $field => $value) {
            $out[(string) $field] = is_scalar($value) ? (string) $value : '';
        }

        return $out;
    }

    public function hMSet(string $key, array $values): void
    {
        $this->run(fn (): mixed => $this->redis->hMSet($key, $values), 'HMSET');
    }

    public function exists(string $key): bool
    {
        return $this->toInt($this->run(fn (): mixed => $this->redis->exists($key), 'EXISTS')) > 0;
    }

    public function del(string ...$keys): void
    {
        if ($keys === []) {
            return;
        }
        $this->run(fn (): mixed => $this->redis->del(...$keys), 'DEL');
    }

    public function rename(string $from, string $to): bool
    {
        try {
            return $this->redis->rename($from, $to) !== false;
        } catch (\RedisException $e) {
            // RENAME on a missing source is an error reply: tell it apart from a dead connection.
            if (stripos($e->getMessage(), 'no such key') !== false) {
                return false;
            }
            throw new KeyValueStoreException('RENAME failed: ' . $e->getMessage(), 0, $e);
        }
    }

    public function keys(string $pattern): array
    {
        $found    = [];
        $iterator = null;
        try {
            do {
                $batch = $this->redis->scan($iterator, $pattern, 100);
                if (is_array($batch)) {
                    foreach ($batch as $key) {
                        $found[] = (string) $key;
                    }
                }
            } while ($iterator !== 0 && $iterator !== null);
        } catch (\RedisException $e) {
            throw new KeyValueStoreException('SCAN failed: ' . $e->getMessage(), 0, $e);
        }

        return array_values(array_unique($found));
    }

    /**
     * @param callable(): mixed $call
     * @throws KeyValueStoreException
     */
    private function run(callable $call, string $command): mixed
    {
        try {
            $result = $call();
        } catch (\RedisException $e) {
            throw new KeyValueStoreException($command . ' failed: ' . $e->getMessage(), 0, $e);
        }
        if ($result === false) {
            throw new KeyValueStoreException($command . ' returned false');
        }

        return $result;
    }

    private function toInt(mixed $value): int
    {
        if (!is_int($value)) {
            throw new KeyValueStoreException('Unexpected non-integer reply');
        }

        return $value;
    }
}
