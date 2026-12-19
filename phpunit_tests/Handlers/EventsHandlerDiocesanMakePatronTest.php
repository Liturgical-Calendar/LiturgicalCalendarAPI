<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\EventsHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A diocese that makes an existing celebration its patron finds it in the /events catalog, whatever layer defines it:
 * the General Roman Calendar, a decree or the national calendar (Willibrord in Haarlem–Amsterdam and Utrecht).
 */
#[CoversClass(EventsHandler::class)]
final class EventsHandlerDiocesanMakePatronTest extends AbstractHandlerTestCase
{
    /**
     * Every diocese with a makePatron row, and the grade each row gives.
     *
     * @return array<string,array{0:string,1:string,2:array<string,int>}>
     */
    public static function dioceseProvider(): array
    {
        return [
            'agrige_it' => ['agrige_it', 'it', ['StAgatha' => 4, 'StLucySyracuse' => 4, 'StAlphonsusMariaDeLiguori' => 3]],
            'romamo_it' => ['romamo_it', 'it', ['StsPeterPaulAp' => 6, 'FirstMartyrsRome' => 3, 'DedicationLateran' => 5]],
            'bredad_nl' => ['bredad_nl', 'nl', ['Assumption' => 6]],
            'grolee_nl' => ['grolee_nl', 'nl', ['StBoniface' => 4]],
            'haaams_nl' => ['haaams_nl', 'nl', ['Willibrord' => 6, 'StBoniface' => 3, 'StThereseChildJesus' => 2]],
            'roermo_nl' => ['roermo_nl', 'nl', ['ImmaculateConception' => 6]],
            'rotter_nl' => ['rotter_nl', 'nl', ['StLawrenceDeacon' => 4]],
            'sherto_nl' => ['sherto_nl', 'nl', ['StJohnEvangelist' => 4]],
            'utrech_nl' => ['utrech_nl', 'nl', ['Willibrord' => 6]],
        ];
    }

    /**
     * @param array<string,int> $expectedGrades
     */
    #[DataProvider('dioceseProvider')]
    public function testDiocesanPatronIsInTheCatalogAtTheDiocesesGrade(string $diocese, string $language, array $expectedGrades): void
    {
        $response = ( new EventsHandler(['diocese', $diocese]) )
            ->handle($this->requestFor('GET', '/events/diocese/' . $diocese, ['Accept-Language' => $language]));

        self::assertSame(200, $response->getStatusCode());
        $byKey = [];
        foreach ($this->decodeJsonBody($response)['litcal_events'] as $event) {
            $byKey[$event['event_key']] = $event;
        }

        foreach ($expectedGrades as $key => $grade) {
            self::assertArrayHasKey($key, $byKey, "{$diocese}: the patron {$key} must be in the catalog under its own key");
            self::assertSame($grade, $byKey[$key]['grade'], "{$diocese}: {$key} must carry the diocese's grade");
            self::assertArrayNotHasKey($diocese . '_' . $key, $byKey, "{$diocese}: a makePatron row adds no prefixed entry");
        }
    }
}
