<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use LiturgicalCalendar\Api\Database\Connection;

/**
 * For a single test that needs a database in a class that otherwise doesn't. A class that needs one
 * throughout extends RepositoryTestCase, or AbstractHandlerTestCase with `$requiresDatabase`.
 */
trait SkipsWithoutDatabaseTrait
{
    private static function skipWithoutDatabase(): void
    {
        TestDatabaseGuard::apply();
        if (false === Connection::isConfigured()) {
            self::markTestSkipped('This test needs a test database: run `composer test:isolated`.');
        }
    }
}
