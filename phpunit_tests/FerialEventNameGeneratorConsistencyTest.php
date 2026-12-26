<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\FerialEventNameGenerator;
use LiturgicalCalendar\Tests\Support\GettextLocaleTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `/temporale` names a ferial event with {@see FerialEventNameGenerator}, `/calendar` with `CalendarHandler`. In Latin
 * they used to disagree ("Dies Quinta infra Octavam Nativitatis" against "Dies Quintus Octavæ Nativitatis"); both now
 * read the same frames from the Latin catalogue and the same forms from `LatinUtils`. The expected names are the Latin
 * golden masters'. Date-form keys (`AdventWeekdayDec*`, `ChristmasWeekdayJan*`, `DayAfterEpiphanyJan*`) are left out.
 */
#[CoversClass(FerialEventNameGenerator::class)]
final class FerialEventNameGeneratorConsistencyTest extends TestCase
{
    use GettextLocaleTrait;

    protected function tearDown(): void
    {
        $this->restoreGettextLocale();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function latinFerialNames(): array
    {
        $cases = [];
        foreach (['general-2024.json', 'nation-VA-2025.json'] as $fixture) {
            $json = file_get_contents(__DIR__ . '/fixtures/golden-master/' . $fixture);
            self::assertIsString($json);
            /** @var array{litcal: list<array{event_key: string, name: string}>} $data */
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            foreach ($data['litcal'] as $event) {
                $key = $event['event_key'];
                if (1 === preg_match('/^(AdventWeekdayDec|ChristmasWeekdayJan|DayAfterEpiphanyJan)\d+$/', $key)) {
                    continue;
                }
                if (1 !== preg_match('/^(AdventWeekday\d|ChristmasWeekdayDec\d|DayAfterEpiphany[A-Z]|(Thursday|Friday|Saturday)AfterAshWednesday|LentWeekday\d|(Mon|Tue|Wed|Thu|Fri|Sat)OctaveEaster|EasterWeekday\d|OrdWeekday\d|(Mon|Tue|Wed)HolyWeek$)/', $key)) {
                    continue;
                }
                $cases[$fixture . ' ' . $key] = [$key, $event['name']];
            }
        }
        return $cases;
    }

    #[DataProvider('latinFerialNames')]
    public function testGeneratorMatchesTheCalendarForEveryFerialKey(string $eventKey, string $calendarName): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame($calendarName, ( new FerialEventNameGenerator(LitLocale::LATIN_PRIMARY_LANGUAGE) )->generateName($eventKey));
    }

    /**
     * gettext is process-global: constructing a generator for another language switches it. A generator created
     * earlier must still name events in its own language, frames included.
     */
    public function testAGeneratorKeepsItsLanguageAfterAnotherIsCreated(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        $latin = new FerialEventNameGenerator(LitLocale::LATIN_PRIMARY_LANGUAGE);
        new FerialEventNameGenerator('it');
        self::assertSame('Feria II Hebdomadæ Primæ per annum', $latin->generateName('OrdWeekday1Monday'));
    }

    /**
     * A day after Epiphany named by its date is a date name, not "Monday after Epiphany": the date key must be matched
     * before the weekday one, which would otherwise take "Jan7" for a weekday.
     */
    public function testADayAfterEpiphanyKeyedByDateIsNamedByItsDate(): void
    {
        $this->useGettextLocale(LitLocale::LATIN);
        self::assertSame('7 Ianuarii', ( new FerialEventNameGenerator(LitLocale::LATIN_PRIMARY_LANGUAGE) )->generateName('DayAfterEpiphanyJan7'));
    }
}
