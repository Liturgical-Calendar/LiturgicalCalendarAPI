<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Enum\LitSchema;
use LiturgicalCalendar\Api\Handlers\CalendarHandler;
use LiturgicalCalendar\Api\Http\Enum\ReturnTypeParam;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Models\Lectionary\ReadingsGeneralRoman;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Tests\Support\ShadowProjectRootTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Swaggest\JsonSchema\Schema;

/**
 * The General Roman Calendar in a language that has no lectionary files. Such a language is work in progress, so
 * its calendar is served with blank readings (#904); it used to be refused with a 503.
 */
#[CoversClass(ReadingsGeneralRoman::class)]
final class CalendarWithoutLectionaryTest extends AbstractHandlerTestCase
{
    use ShadowProjectRootTrait;

    protected function tearDown(): void
    {
        LiturgicalEventCollection::$lectionary = new ReadingsGeneralRoman('en');
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function calendarProvider(): array
    {
        return [
            'Spanish'                  => ['es', 2026, 'CIVIL'],
            'German'                   => ['de', 2025, 'CIVIL'],
            'Portuguese'               => ['pt', 2027, 'CIVIL'],
            'Slovak'                   => ['sk', 2024, 'CIVIL'],
            'Spanish, liturgical year' => ['es', 2026, 'LITURGICAL'],
        ];
    }

    #[DataProvider('calendarProvider')]
    public function testTheCalendarIsServedWithBlankReadings(string $locale, int $year, string $yearType): void
    {
        $body = $this->calendar($locale, $year, $yearType);
        self::assertIsArray($body->litcal);
        self::assertGreaterThan(400, count($body->litcal));
        foreach ($body->litcal as $event) {
            self::assertInstanceOf(\stdClass::class, $event);
            if ('StMotherTeresa' === $event->event_key) {
                continue; // The decrees lectionary is a separate file, and `es` has this saint's readings in it.
            }
            if (is_string($event->readings)) {
                // A saint with no entry of their own is referred to the Common.
                self::assertNotSame('', $event->readings);
                continue;
            }
            self::assertInstanceOf(\stdClass::class, $event->readings);
            self::assertSame([''], array_values(array_unique(get_object_vars($event->readings))), (string) $event->event_key);
        }
        Schema::import(LitSchema::LITCAL->path())->in($body);
    }

    private function calendar(string $locale, int $year, string $yearType): \stdClass
    {
        ( new \ReflectionProperty(LiturgicalEvent::class, 'internal_index') )->setValue(null, 0);
        $handler = new CalendarHandler([(string) $year]);
        $handler->setAllowedReturnTypes([ReturnTypeParam::JSON]);
        $response = $handler->handle($this->requestFor('GET', "/calendar/{$year}?year_type={$yearType}", [
            'Accept'          => 'application/json',
            'Accept-Language' => $locale,
        ]));

        self::assertSame(200, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $body);
        self::assertInstanceOf(\stdClass::class, $body->settings);
        self::assertIsString($body->settings->locale);
        self::assertSame($locale, \Locale::getPrimaryLanguage($body->settings->locale));
        return $body;
    }

    /**
     * A saint added by a decree is referred to the Common, like any other saint with no entry of their own. `es` has
     * a decrees lectionary, whose blank entries stay blank.
     */
    public function testASaintAddedByADecreeIsReferredToTheCommon(): void
    {
        $body = $this->calendar('de', 2026, 'CIVIL');
        self::assertIsArray($body->litcal);
        $readings = array_column($body->litcal, 'readings', 'event_key');
        foreach (['StJohnXXIII', 'StJohnPaulII', 'StFaustinaKowalska', 'StPaulVI', 'StHildegardBingen'] as $eventKey) {
            if (array_key_exists($eventKey, $readings)) {
                self::assertIsString($readings[$eventKey], $eventKey);
                self::assertNotSame('', $readings[$eventKey], $eventKey);
            }
        }
        self::assertArrayHasKey('StFaustinaKowalska', $readings);
        self::assertArrayHasKey('StJohnPaulII', $readings);
    }

    public function testAnOfficialLanguageStillFailsWithoutAFile(): void
    {
        $realRoot            = Router::$apiFilePath;
        $shadowRoot          = self::createShadowProjectRoot($realRoot, 'litcal-missing-lectionary');
        Router::$apiFilePath = $shadowRoot . DIRECTORY_SEPARATOR;
        try {
            unlink($shadowRoot . '/jsondata/sourcedata/rite/roman/lectionary/sanctorum/it.json');
            $this->expectException(ServiceUnavailableException::class);
            new ReadingsGeneralRoman('it');
        } finally {
            Router::$apiFilePath = $realRoot;
            self::removeTree($shadowRoot);
        }
    }
}
