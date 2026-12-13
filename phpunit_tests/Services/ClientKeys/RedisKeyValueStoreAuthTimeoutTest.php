<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Services\ClientKeys;

use LiturgicalCalendar\Api\Services\ClientKeys\KeyValueStoreException;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore;
use LiturgicalCalendar\Api\Services\RedisConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * On the request path, a Redis that accepts the TCP connection but never answers `AUTH` must not hold the request
 * beyond the request read timeout: the bound applies before `AUTH` is sent, and the store then counts as unavailable.
 * Needs the real ext-redis (the stub cannot open a socket); skipped without it.
 */
#[CoversClass(RedisKeyValueStore::class)]
#[CoversClass(RedisConnection::class)]
final class RedisKeyValueStoreAuthTimeoutTest extends TestCase
{
    /** @var list<string> */
    private const REDIS_ENV_VARS = ['REDIS_SOCKET', 'REDIS_HOST', 'REDIS_PORT', 'REDIS_PASSWORD', 'REDIS_TLS', 'REDIS_TLS_CA_FILE', 'REDIS_TLS_VERIFY_PEER'];

    /** @var array<string, string|null> */
    private array $savedEnv = [];

    /** @var array<string, string|false> */
    private array $savedGetenv = [];

    private string|false $savedSocketTimeout = false;

    /** @var resource|null A listening socket that never accepts: the kernel completes the handshake, nobody answers. */
    private $silentServer = null;

    protected function setUp(): void
    {
        if (!extension_loaded('redis')) {
            $this->markTestSkipped('Needs the real ext-redis.');
        }

        foreach (self::REDIS_ENV_VARS as $name) {
            $value                    = $_ENV[$name] ?? null;
            $this->savedEnv[$name]    = is_string($value) ? $value : null;
            $this->savedGetenv[$name] = getenv($name);
            unset($_ENV[$name]);
            putenv($name);
        }
        // Without the fix AUTH waits for default_socket_timeout: keep that finite so a regression fails, not hangs.
        $this->savedSocketTimeout = ini_get('default_socket_timeout');
        ini_set('default_socket_timeout', '10');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->silentServer)) {
            fclose($this->silentServer);
        }
        if ($this->savedSocketTimeout !== false) {
            ini_set('default_socket_timeout', $this->savedSocketTimeout);
        }
        foreach ($this->savedEnv as $name => $saved) {
            if ($saved === null) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $saved;
            }
            $original = $this->savedGetenv[$name] ?? false;
            putenv($original === false ? $name : $name . '=' . $original);
        }
    }

    private function setEnv(string $name, string $value): void
    {
        $_ENV[$name] = $value;
        putenv($name . '=' . $value);
    }

    public function testASilentAuthIsBoundedByTheRequestReadTimeout(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        self::assertNotFalse($server, $errstr);
        $this->silentServer = $server;
        $name               = (string) stream_socket_get_name($server, false);
        $port               = substr($name, (int) strrpos($name, ':') + 1);

        $this->setEnv('REDIS_HOST', '127.0.0.1');
        $this->setEnv('REDIS_PORT', $port);
        $this->setEnv('REDIS_PASSWORD', 'never-answered');

        $store = RedisKeyValueStore::lazyFromEnv();
        self::assertNotNull($store);

        $started = microtime(true);
        try {
            $store->exists('litcal:test-auth-timeout');
            self::fail('A Redis that never answers AUTH must count as unavailable.');
        } catch (KeyValueStoreException) {
            self::addToAssertionCount(1);
        }
        $elapsed = microtime(true) - $started;

        self::assertLessThan(
            RedisKeyValueStore::REQUEST_CONNECT_TIMEOUT + RedisKeyValueStore::REQUEST_READ_TIMEOUT + 1.0,
            $elapsed,
            sprintf('AUTH held the request for %.1fs', $elapsed)
        );
    }

    /** Callers that pass no read timeout (the stream consumers' blocking reads among them) keep phpredis' unlimited one. */
    public function testWithoutAReadTimeoutTheConnectionKeepsTheUnlimitedDefault(): void
    {
        foreach ($this->savedEnv as $name => $saved) {
            $value = $saved ?? ( $this->savedGetenv[$name] ?: null );
            if ($value !== null) {
                $this->setEnv($name, $value);
            }
        }
        $plain = RedisConnection::bestEffort();
        if ($plain === null) {
            $this->markTestSkipped('No reachable Redis configured.');
        }
        self::assertEqualsWithDelta(0.0, $plain->getOption(\Redis::OPT_READ_TIMEOUT), 0.0001);

        $bounded = RedisConnection::bestEffort(null, null, RedisKeyValueStore::REQUEST_READ_TIMEOUT);
        self::assertNotNull($bounded);
        self::assertEqualsWithDelta(RedisKeyValueStore::REQUEST_READ_TIMEOUT, $bounded->getOption(\Redis::OPT_READ_TIMEOUT), 0.0001);
    }
}
