<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Routes\Readonly;

use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Tests\ApiTestCase;
use LiturgicalCalendar\Tests\Handlers\CalendarHandlerReturnTypeTest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the router treats as a calendar subscription must be what the live API serves as `text/calendar`.
 */
final class CalendarSubscriptionTest extends ApiTestCase
{
    /**
     * @return array<string,array{0:string,1:?string,2:?ReturnTypeParam}>
     */
    public static function returnTypeRows(): array
    {
        return CalendarHandlerReturnTypeTest::returnTypeRows();
    }

    #[DataProvider('returnTypeRows')]
    public function testSubscriptionMatchesTheAnswer(string $query, ?string $accept, ?ReturnTypeParam $expected): void
    {
        $response = self::$http->get('/calendar/roman/2026' . ( $query === '' ? '' : '?' . $query ), [
            'headers'     => $accept === null ? [] : ['Accept' => $accept],
            'http_errors' => false,
        ]);

        if ($expected === null) {
            self::assertGreaterThanOrEqual(400, $response->getStatusCode());
            return;
        }

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            $expected === ReturnTypeParam::ICS,
            str_starts_with($response->getHeaderLine('Content-Type'), 'text/calendar')
        );
    }
}
