<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Services\EngineCache\EngineCache;
use PHPUnit\Framework\Attributes\CoversClass;
use Swaggest\JsonSchema\Schema;

/**
 * Curator notes (#1270): a celebration whose name departs from the national Missal edition in use carries a note
 * saying so, in JSON, XML and ICS, only within that edition's period.
 */
#[CoversClass(CalendarHandler::class)]
final class CalendarEventNotesTest extends AbstractHandlerTestCase
{
    private const string NOTE_TEXT = 'Il Messale Romano (2020) stampa «Santi Paolo Miki, presbitero, e compagni, martiri». Qui si omette «presbitero», secondo la correzione al Calendarium Romanum pubblicata in Notitiae nel 1969: san Paolo Miki non fu ordinato presbitero.';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (glob(EngineCache::DIRECTORY . '/v*/[0-9a-f]*.*') ?: [] as $cached) {
            unlink($cached);
        }
    }

    public function testPaulMikiCarriesTheNoteFrom2021(): void
    {
        $miki = $this->event('/calendar/nation/IT/2025', ['nation', 'IT', '2025'], 'StsPaulMiki');
        self::assertSame([
            [
                'kind'   => 'name_differs_from_missal',
                'text'   => self::NOTE_TEXT,
                'source' => ['label' => 'Notitiae 5 (1969), n. 47, p. 303', 'register_id' => 'N1969-047-p89-1'],
                'missal' => 'IT_2020',
            ]
        ], $miki['notes'] ?? null);
    }

    public function testTheNotedEventFollowsTheResponseSchema(): void
    {
        $body = json_decode($this->body('/calendar/nation/IT/2025', ['nation', 'IT', '2025']), false, 512, JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertIsArray($body->litcal);
        $miki = array_find($body->litcal, static fn (\stdClass $event): bool => $event->event_key === 'StsPaulMiki');
        self::assertInstanceOf(\stdClass::class, $miki);
        Schema::import(LitSchema::LITCAL->path() . '#/definitions/LiturgicalEvent')->in($miki);
        $this->addToAssertionCount(1);
    }

    public function testNoNoteBeforeTheEdition(): void
    {
        self::assertArrayNotHasKey('notes', $this->event('/calendar/nation/IT/2019', ['nation', 'IT', '2019'], 'StsPaulMiki'));
    }

    public function testNoNoteOutsideItaly(): void
    {
        self::assertArrayNotHasKey('notes', $this->event('/calendar/2025', ['2025'], 'StsPaulMiki', ['Accept-Language' => 'it']));
        self::assertArrayNotHasKey('notes', $this->event('/calendar/nation/US/2025', ['nation', 'US', '2025'], 'StsPaulMiki'));
    }

    public function testNoOtherEventCarriesANote(): void
    {
        $withNotes = array_filter($this->litcal('/calendar/nation/IT/2025', ['nation', 'IT', '2025']), static fn (array $event): bool => isset($event['notes']));
        self::assertSame(['StsPaulMiki'], array_values(array_map(static fn (array $event): mixed => $event['event_key'], $withNotes)));
    }

    public function testXmlWithNotesValidates(): void
    {
        $xml = new \DOMDocument();
        self::assertTrue($xml->loadXML($this->body('/calendar/nation/IT/2025', ['nation', 'IT', '2025'], ReturnTypeParam::XML)));
        foreach ($xml->getElementsByTagName('EventIdx') as $eventIdx) {
            $eventIdx->textContent = '1';
        }
        self::assertTrue($xml->schemaValidate(JsonData::SCHEMAS_FOLDER->path() . '/LiturgicalCalendar.xsd'));
        $note = $xml->getElementsByTagName('Note')->item(0);
        self::assertInstanceOf(\DOMElement::class, $note);
        self::assertSame('Notes', $note->parentNode?->nodeName);
        self::assertSame(self::NOTE_TEXT, $note->getElementsByTagName('Text')->item(0)?->textContent);
        self::assertSame('N1969-047-p89-1', $note->getElementsByTagName('RegisterId')->item(0)?->textContent);
    }

    public function testIcsDescriptionCarriesTheNote(): void
    {
        $ics    = str_replace("\r\n\t", '', $this->body('/calendar/nation/IT/2025', ['nation', 'IT', '2025'], ReturnTypeParam::ICS));
        $vevent = array_find(explode('BEGIN:VEVENT', $ics), static fn (string $block): bool => str_contains($block, 'SUMMARY;LANGUAGE=it-IT:Santi Paolo Miki'));
        self::assertIsString($vevent);
        self::assertMatchesRegularExpression('/^DESCRIPTION:.*\\\\n' . preg_quote('Il Messale Romano (2020) stampa «Santi Paolo Miki\, presbitero', '/') . '.*presbitero\.\r$/mu', $vevent);
        self::assertStringContainsString('<BR>Il Messale Romano (2020) stampa «Santi Paolo Miki\, presbitero', $vevent);
    }

    public function testANoteInTheHtmlDescriptionIsEscapedForIcal(): void
    {
        // an apostrophe stays one (no entity with a raw ';'), and ';' and '\' are escaped as RFC 5545 asks; commas are
        // escaped later with the rest of X-ALT-DESC
        self::assertSame(
            "<BR>dell'Aquino &amp\\; co\\; a\\\\b, &lt\\;i&gt\\;",
            CalendarHandler::icalHtmlNote("dell'Aquino & co; a\\b, <i>")
        );
    }

    public function testAMultiLineNoteStaysOnOneIcalContentLine(): void
    {
        self::assertSame('<BR>riga uno\\nriga due\\nriga tre', CalendarHandler::icalHtmlNote("riga uno\r\nriga due\nriga tre"));
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     */
    private function body(string $uri, array $pathParams, ReturnTypeParam $returnType = ReturnTypeParam::JSON, array $headers = []): string
    {
        $handler = new CalendarHandler($pathParams);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON, ReturnTypeParam::YAML, ReturnTypeParam::XML, ReturnTypeParam::ICS]);
        $request  = $this->requestFor('GET', $uri, ['Accept' => 'application/json'] + $headers)
            ->withQueryParams(['return_type' => $returnType->value]);
        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode(), $uri);
        return (string) $response->getBody();
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return list<array<string,mixed>>
     */
    private function litcal(string $uri, array $pathParams, array $headers = []): array
    {
        $body = json_decode($this->body($uri, $pathParams, ReturnTypeParam::JSON, $headers), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        /** @var list<array<string,mixed>> $litcal */
        $litcal = $body['litcal'];
        return $litcal;
    }

    /**
     * @param list<string> $pathParams
     * @param array<string,string> $headers
     * @return array<string,mixed>
     */
    private function event(string $uri, array $pathParams, string $eventKey, array $headers = []): array
    {
        $event = array_find($this->litcal($uri, $pathParams, $headers), static fn (array $event): bool => $event['event_key'] === $eventKey);
        self::assertIsArray($event, "No {$eventKey} in {$uri}");
        return $event;
    }
}
