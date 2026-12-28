<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\RomanMissal;
use LiturgicalCalendar\Api\Handlers\MissalsHandler;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\ValidationException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(MissalsHandler::class)]
final class MissalsHandlerTest extends AbstractHandlerTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The handler caches its built index on a static; reset so each test
        // starts cold and we can also verify the build path.
        MissalsHandler::$missalsIndex   = null;
        MissalsHandler::$missalsIndexes = [];
    }

    public function testOptionsPreflightSucceeds(): void
    {
        $response = ( new MissalsHandler() )->handle(
            $this->requestFor('OPTIONS', '/missals', [
                'Origin'                        => 'https://app.example.test',
                'Access-Control-Request-Method' => 'GET',
            ])
        );
        self::assertSame(204, $response->getStatusCode());
    }

    public function testGetReturnsMissalsIndex(): void
    {
        $response = ( new MissalsHandler() )->handle(
            $this->requestFor('GET', '/missals', ['Accept-Language' => 'la'])
        );

        self::assertSame(200, $response->getStatusCode());
        // MissalsParams canonicalizes Accept-Language 'la' down to 'la'
        // (its short form) rather than expanding to 'la_VA'.
        self::assertSame('la', $response->getHeaderLine('X-Litcal-Missals-Locale'));
        $body = $this->decodeJsonBody($response);
        self::assertArrayHasKey('litcal_missals', $body);
        self::assertNotEmpty($body['litcal_missals']);
        // Each entry has a missal_id we can look up individually.
        self::assertArrayHasKey('missal_id', $body['litcal_missals'][0]);
    }

    public function testEachRomanEditionGivesItsInForceDays(): void
    {
        $response = ( new MissalsHandler() )->handle($this->requestFor('GET', '/missals', ['Accept-Language' => 'en']));
        self::assertSame(200, $response->getStatusCode());
        $byId = [];
        foreach ($this->decodeJsonBody($response)['litcal_missals'] as $missal) {
            $byId[$missal['missal_id']] = $missal;
        }

        $latin2002 = $byId[RomanMissal::EDITIO_TYPICA_TERTIA_2002];
        self::assertSame('2000-06-22', $latin2002['in_force_from']);
        self::assertArrayNotHasKey('in_force_until', $latin2002);
        self::assertSame(['since_year' => 2002], $latin2002['year_limits']);

        $italy1983 = $byId[RomanMissal::ITALY_EDITION_1983];
        self::assertSame('1983-11-27', $italy1983['in_force_from']);
        self::assertSame('2000-06-22', $italy1983['in_force_until']);
        self::assertSame(['since_year' => 1983, 'until_year' => 2002], $italy1983['year_limits']);
    }

    public function testTheUsSacramentariesAreListedWithTheirInForceDays(): void
    {
        $response = ( new MissalsHandler() )->handle($this->requestFor('GET', '/missals', ['Accept-Language' => 'en']));
        self::assertSame(200, $response->getStatusCode());
        $byId = [];
        foreach ($this->decodeJsonBody($response)['litcal_missals'] as $missal) {
            $byId[$missal['missal_id']] = $missal;
        }

        foreach (['US_1974' => ['1974-02-04', '1985-03-01'], 'US_1985' => ['1985-03-01', '2011-11-27']] as $id => [$from, $until]) {
            self::assertArrayHasKey($id, $byId);
            self::assertSame($from, $byId[$id]['in_force_from'], $id);
            self::assertSame($until, $byId[$id]['in_force_until'], $id);
            self::assertSame(['en_US'], $byId[$id]['locales'], $id);
            self::assertSame('US', $byId[$id]['region'], $id);
        }
    }

    public function testGetReturnsSingleMissalByPathId(): void
    {
        // First, discover a missal_id from the index.
        $indexResp = ( new MissalsHandler() )->handle(
            $this->requestFor('GET', '/missals', ['Accept-Language' => 'la'])
        );
        $missalId  = $this->decodeJsonBody($indexResp)['litcal_missals'][0]['missal_id'];
        self::assertIsString($missalId);

        $handler = new MissalsHandler([$missalId]);
        $resp    = $handler->handle($this->requestFor('GET', '/missals/' . $missalId, ['Accept-Language' => 'la']));

        self::assertSame(200, $resp->getStatusCode());
        $body = $this->decodeJsonBody($resp);
        // Single-missal response is an array of event rows.
        self::assertIsArray($body);
    }

    public function testUnknownMissalIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);
        ( new MissalsHandler(['NOT_A_REAL_MISSAL']) )
            ->handle($this->requestFor('GET', '/missals/NOT_A_REAL_MISSAL', ['Accept-Language' => 'la']));
    }

    public function testTooManyPathParamsIsValidationError(): void
    {
        $this->expectException(ValidationException::class);
        ( new MissalsHandler(['a', 'b']) )
            ->handle($this->requestFor('GET', '/missals/a/b', ['Accept-Language' => 'la']));
    }

    /**
     * Configured the way `Router` configures it, because that is where the method set lives: the
     * collection has never accepted a write, and since #943 neither does `/missals/{missal_id}` —
     * writes address one entry, at `/missals/{missal_id}/{event_key}`. A handler constructed
     * without `setAllowedRequestMethods()` is not the route; it is a handler nothing has told
     * what it serves.
     */
    public function testPutIsMethodNotAllowedOnTheCollection(): void
    {
        $handler = new MissalsHandler();
        $handler->setAllowedRequestMethods([RequestMethod::GET, RequestMethod::POST]);

        $this->expectException(MethodNotAllowedException::class);
        $handler->handle(
            $this->requestFor('PUT', '/missals', ['Accept-Language' => 'la'], ['name' => 'fake'])
        );
    }

    /**
     * A whole-file replace of one Missal's sanctorale is deliberately not routed: it can express
     * a rename, and a rename orphans every i18n and lectionary sidecar entry silently (#943).
     */
    public function testPutIsMethodNotAllowedOnASingleMissal(): void
    {
        $handler = new MissalsHandler([RomanMissal::EDITIO_TYPICA_1970]);
        $handler->setAllowedRequestMethods([RequestMethod::GET, RequestMethod::POST]);

        $this->expectException(MethodNotAllowedException::class);
        $handler->handle(
            $this->requestFor('PUT', '/missals/' . RomanMissal::EDITIO_TYPICA_1970, ['Accept-Language' => 'la'], [['event_key' => 'x']])
        );
    }

    public function testRegionFilterIsApplied(): void
    {
        $response = ( new MissalsHandler() )->handle(
            $this->requestFor('GET', '/missals?region=IT', ['Accept-Language' => 'la'])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('IT', $response->getHeaderLine('X-Litcal-Missals-Region'));
        $body = $this->decodeJsonBody($response);
        // Every returned missal must match the region filter.
        foreach ($body['litcal_missals'] as $missal) {
            self::assertSame('IT', $missal['region']);
        }
    }
}
