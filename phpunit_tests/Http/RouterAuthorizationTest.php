<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\TestCase;

final class RouterAuthorizationTest extends TestCase
{
    /**
     * The set of routes that require auth for write methods must include the
     * General Roman Calendar write routes.
     */
    public function testProtectedWriteRoutesIncludeGrcRoutes(): void
    {
        // The write gate must use the constant, and the constant must list all five routes.
        $src = file_get_contents(__DIR__ . '/../../src/Router.php');
        self::assertIsString($src);
        self::assertStringContainsString('in_array($route, self::SIGN_IN_WRITE_ROUTES, true)', $src);
        self::assertSame(['data', 'tests', 'temporale', 'missals', 'decrees'], Router::SIGN_IN_WRITE_ROUTES);
        // temporale must no longer be admin-only.
        self::assertStringNotContainsString('// Temporale requires admin role', $src);
    }
}
