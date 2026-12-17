<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Database\Connection;
use PHPUnit\Framework\TestCase;

final class TestDatabaseGuardTest extends TestCase
{
    use SkipsWithoutDatabaseTrait;

    private const array SETTINGS = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];

    /** @var array<string, array{mixed, mixed, string|false}> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::SETTINGS as $name) {
            $this->saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => [$env, $server, $process]) {
            unset($_ENV[$name], $_SERVER[$name]);
            if ($env !== null) {
                $_ENV[$name] = $env;
            }
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
            putenv($process === false ? $name : "{$name}={$process}");
        }
    }

    public function testAMarkedDatabaseIsKept(): void
    {
        self::skipWithoutDatabase();

        self::assertNull(TestDatabaseGuard::apply());
        self::assertTrue(Connection::isConfigured());
    }

    public function testADatabaseWithoutTheMarkIsRefused(): void
    {
        self::skipWithoutDatabase();

        // Every Postgres server has this one, and it's never marked.
        $_ENV['DB_NAME'] = 'postgres';

        self::assertStringContainsString('is not marked as a test database', (string) TestDatabaseGuard::apply());
        $this->assertNoSettingsLeft();
    }

    public function testADatabaseThatCannotBeReachedIsRefused(): void
    {
        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_PORT'] = '1';
        $_ENV['DB_NAME'] = 'litcal';

        self::assertStringContainsString('cannot be reached', (string) TestDatabaseGuard::apply());
        $this->assertNoSettingsLeft();
    }

    /** The test base classes fall back to the process environment when $_ENV has an empty value. */
    public function testAnEmptyValueDoesNotHideTheProcessEnvironment(): void
    {
        $_ENV['DB_HOST'] = '';
        $_ENV['DB_NAME'] = '';
        $_ENV['DB_PORT'] = '1';
        putenv('DB_HOST=127.0.0.1');
        putenv('DB_NAME=litcal');

        self::assertStringContainsString('cannot be reached', (string) TestDatabaseGuard::apply());
        $this->assertNoSettingsLeft();
    }

    public function testThereIsNothingToSayWithoutSettings(): void
    {
        foreach (self::SETTINGS as $name) {
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }

        self::assertNull(TestDatabaseGuard::apply());
    }

    private function assertNoSettingsLeft(): void
    {
        foreach (self::SETTINGS as $name) {
            self::assertArrayNotHasKey($name, $_ENV);
            self::assertArrayNotHasKey($name, $_SERVER);
            self::assertFalse(getenv($name));
        }
    }
}
