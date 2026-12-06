<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Router;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversMethod(Router::class, 'withoutClientKey')]
final class RouterClientKeyTest extends TestCase
{
    public function testClientKeyIsStrippedFromCanonicalLink(): void
    {
        self::assertSame('year=2026&locale=en', Router::withoutClientKey('year=2026&client_key=x&locale=en'));
        self::assertSame('', Router::withoutClientKey('client_key=x'));
        self::assertSame('year=2026', Router::withoutClientKey('year=2026'));
        self::assertSame('', Router::withoutClientKey(''));
    }
}
