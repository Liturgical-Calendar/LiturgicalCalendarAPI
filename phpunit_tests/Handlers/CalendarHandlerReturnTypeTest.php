<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The format a calendar request will be answered in, which is also what makes it a subscription.
 */
final class CalendarHandlerReturnTypeTest extends TestCase
{
    /**
     * @return array<string,array{0:string,1:?string,2:?ReturnTypeParam}>
     */
    public static function returnTypeRows(): array
    {
        return [
            'ICS parameter'                  => ['return_type=ICS', null, ReturnTypeParam::ICS],
            'ICS parameter over JSON Accept' => ['return_type=ICS', 'application/json', ReturnTypeParam::ICS],
            'text/calendar Accept'           => ['', 'text/calendar', ReturnTypeParam::ICS],
            'JSON parameter over ICS Accept' => ['return_type=JSON', 'text/calendar', ReturnTypeParam::JSON],
            'text/html Accept'               => ['', 'text/html', ReturnTypeParam::JSON],
            'nothing'                        => ['', null, ReturnTypeParam::JSON],
            'lowercase parameter'            => ['return_type=ics', null, null],
            'array parameter'                => ['return_type[]=ICS', null, ReturnTypeParam::JSON],
            'nonsense with ICS Accept'       => ['return_type=nonsense', 'text/calendar', null],
        ];
    }

    private static function handler(): CalendarHandler
    {
        $handler = new CalendarHandler([]);
        $handler->setAllowedAcceptHeaders([AcceptHeader::JSON, AcceptHeader::XML, AcceptHeader::ICS, AcceptHeader::YAML]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::XML, ReturnTypeParam::ICS, ReturnTypeParam::YAML]);
        return $handler;
    }

    #[DataProvider('returnTypeRows')]
    public function testRequestedReturnType(string $query, ?string $accept, ?ReturnTypeParam $expected): void
    {
        $headers = $accept === null ? [] : ['Accept' => $accept];
        $request = ( new ServerRequest('GET', '/calendar' . ( $query === '' ? '' : '?' . $query ), $headers) );
        parse_str($query, $parsed);
        $request = $request->withQueryParams($parsed);

        self::assertSame($expected, self::handler()->requestedReturnType($request));
    }

    public function testSubscriptionOnlyForAcceptedGet(): void
    {
        $request = ( new ServerRequest('GET', '/calendar/roman/2026?return_type=ICS') )->withQueryParams(['return_type' => 'ICS']);

        $allowed = self::handler();
        $allowed->setAllowedRequestMethods([RequestMethod::GET, RequestMethod::POST]);
        self::assertTrue($allowed->isSubscription($request));

        // An invalid path is configured with no methods (and answered 405): never a subscription.
        $invalidPath = self::handler();
        $invalidPath->setAllowedRequestMethods([]);
        self::assertFalse($invalidPath->isSubscription($request));

        // A POST asking for ICS is not a subscription.
        $post = ( new ServerRequest('POST', '/calendar/roman/2026?return_type=ICS') )->withQueryParams(['return_type' => 'ICS']);
        self::assertFalse($allowed->isSubscription($post));
    }
}
