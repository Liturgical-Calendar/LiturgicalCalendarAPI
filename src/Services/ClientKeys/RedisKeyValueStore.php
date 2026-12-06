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
        $this->run(fn (): mixed => $this->redis->expire($key, $seconds), 'EXPIRE', true);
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
            $this->redis->clearLastError();
            if ($this->redis->rename($from, $to) !== false) {
                return true;
            }
            $error = $this->redis->getLastError();
        } catch (\RedisException $e) {
            throw new KeyValueStoreException('RENAME failed: ' . $e->getMessage(), 0, $e);
        }

        // phpredis returns false for an error reply; only "no such key" means the source was missing.
        if (is_string($error) && stripos($error, 'no such key') !== false) {
            return false;
        }

        throw new KeyValueStoreException('RENAME failed: ' . ( $error ?? 'unknown error' ));
    }

    public function keys(string $pattern): array
    {
        $found    = [];
        $iterator = null;
        try {
            do {
                $this->redis->clearLastError();
                $batch = $this->redis->scan($iterator, $pattern, 100);
                if (is_array($batch)) {
                    foreach ($batch as $key) {
                        $found[] = (string) $key;
                    }
                } elseif (( $error = $this->redis->getLastError() ) !== null) {
                    // false with no error is just the final, empty batch.
                    throw new KeyValueStoreException('SCAN failed: ' . $error);
                }
            } while ($iterator !== 0 && $iterator !== null);
        } catch (\RedisException $e) {
            throw new KeyValueStoreException('SCAN failed: ' . $e->getMessage(), 0, $e);
        }

        return array_values(array_unique($found));
    }

    /**
     * phpredis returns false for an error reply (setting getLastError()) and throws only on connection or protocol
     * failures. A false therefore means failure, unless `$falseIsResult` and no error is recorded.
     *
     * @param callable(): mixed $call
     * @throws KeyValueStoreException
     */
    private function run(callable $call, string $command, bool $falseIsResult = false): mixed
    {
        try {
            $this->redis->clearLastError();
            $result = $call();
            if ($result === false) {
                $error = $this->redis->getLastError();
                if ($error !== null || !$falseIsResult) {
                    throw new KeyValueStoreException($command . ' failed: ' . ( $error ?? 'returned false' ));
                }
            }
        } catch (\RedisException $e) {
            throw new KeyValueStoreException($command . ' failed: ' . $e->getMessage(), 0, $e);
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
