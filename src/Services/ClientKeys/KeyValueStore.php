<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

/**
 * The slice of Redis the client-key counters and caches need. Every method throws
 * {@see KeyValueStoreException} on a backend error.
 */
interface KeyValueStore
{
    /** @throws KeyValueStoreException */
    public function incr(string $key): int;

    /**
     * A no-op when the key does not exist.
     *
     * @throws KeyValueStoreException
     */
    public function expire(string $key, int $seconds): void;

    /** @throws KeyValueStoreException */
    public function hIncrBy(string $key, string $field, int $by): int;

    /**
     * @return array<string, string> Empty when the key is missing.
     * @throws KeyValueStoreException
     */
    public function hGetAll(string $key): array;

    /**
     * Only the named fields of a hash.
     *
     * @param list<string> $fields
     * @return array<string, ?string> Every requested field, null when it (or the key) is missing.
     * @throws KeyValueStoreException
     */
    public function hMGet(string $key, array $fields): array;

    /**
     * @param array<string, string> $values
     * @throws KeyValueStoreException
     */
    public function hMSet(string $key, array $values): void;

    /**
     * `SET key value NX EX seconds`.
     *
     * @return bool True when the key was set, false when it already existed.
     * @throws KeyValueStoreException
     */
    public function setNx(string $key, string $value, int $seconds): bool;

    /**
     * @return ?string Null when the key does not exist.
     * @throws KeyValueStoreException
     */
    public function get(string $key): ?string;

    /**
     * `SET key value EX seconds`: the value and its expiry in one atomic command.
     *
     * @throws KeyValueStoreException
     */
    public function setEx(string $key, string $value, int $seconds): void;

    /** @throws KeyValueStoreException */
    public function exists(string $key): bool;

    /** @throws KeyValueStoreException */
    public function del(string ...$keys): void;

    /**
     * @return bool False when `$from` does not exist.
     * @throws KeyValueStoreException
     */
    public function rename(string $from, string $to): bool;

    /**
     * @return list<string>
     * @throws KeyValueStoreException
     */
    public function keys(string $pattern): array;
}
