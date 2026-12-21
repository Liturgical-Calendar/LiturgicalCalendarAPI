<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar\Temporale;

use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\Temporale\AmbrosianTemporale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The Latin names the Ambrosian engine composes, each pinned to the Missale Ambrosianum of 1981 (PDF of
 * archive.org/details/MA1981; the page is the book's own). Forms the Missal does not print are derived from its own
 * frame and marked "derived, provisional until the 2026 editio altera" (#1221).
 */
#[CoversClass(AmbrosianTemporale::class)]
final class AmbrosianLatinNamesTest extends TestCase
{
    use AmbrosianTemporaleHarnessTrait;

    /** @var array<int, array<string, LiturgicalEvent>> */
    private static array $latin = [];

    private function latinName(int $year, string $key): string
    {
        self::$latin[$year] ??= $this->runEngineEvents($year, 'la');
        self::assertArrayHasKey($key, self::$latin[$year], "{$key} is not in the {$year} temporale");
        return self::$latin[$year][$key]->name;
    }

    public function testAdventWeekdays(): void
    {
        // Missale Ambrosianum 1981, p. 7 ("FERIA II HEBDOMADÆ I ADVENTUS") and p. 17 ("SABBATO HEBDOMADÆ I ADVENTUS").
        self::assertSame('Feria II hebdomadæ I Adventus', $this->latinName(2025, 'AdventWeekday1117'));
        self::assertSame('Sabbato hebdomadæ I Adventus', $this->latinName(2025, 'AdventWeekday1122'));
        // Missale Ambrosianum 1981, p. 51 ("FERIA III HEBDOMADÆ IV ADVENTUS").
        self::assertSame('Feria III hebdomadæ IV Adventus', $this->latinName(2025, 'AdventWeekday1209'));
    }

    public function testFerieBeforeChristmas(): void
    {
        // Missale Ambrosianum 1981, p. 75: "IN FERIIS ANTE NATIVITATEM", formulary "I"; the six formularies follow
        // (pp. 75–85), one for each feria from 17 December, the Sunday not counted.
        self::assertSame('In feriis ante Nativitatem I', $this->latinName(2025, 'AdventWeekday1217'));
        // 21 December 2025 is a Sunday: Monday 22 is the fifth feria.
        self::assertSame('In feriis ante Nativitatem V', $this->latinName(2025, 'AdventWeekday1222'));
    }

    public function testChristmasTime(): void
    {
        // Missale Ambrosianum 1981, p. 107: "DE V DIE INFRA OCTAVAM NATIVITATIS DOMINI"; VI p. 109, VII p. 111.
        self::assertSame('De V die infra octavam Nativitatis Domini', $this->latinName(2025, 'ChristmasWeekday1229'));
        self::assertSame('De VII die infra octavam Nativitatis Domini', $this->latinName(2025, 'ChristmasWeekday1231'));
        // Missale Ambrosianum 1981, p. 115: "DOMINICA II POST NATIVITATEM DOMINI" (5 January 2025).
        self::assertSame('Dominica II post Nativitatem Domini', $this->latinName(2025, 'ChristmasSundayAfterOctave'));
        // Missale Ambrosianum 1981, pp. 123-135: "IN FERIIS TEMPORIS NATIVITATIS DOMINI", one formulary for each
        // weekday from 2 January, before and after Epiphany alike ("IN FERIIS A DIE 2 IANUARII - FERIA II").
        self::assertSame('Feria V temporis Nativitatis Domini', $this->latinName(2025, 'ChristmasWeekday0102'));
        self::assertSame('Feria III temporis Nativitatis Domini', $this->latinName(2025, 'ChristmasWeekday0107'));
        self::assertSame('Sabbato temporis Nativitatis Domini', $this->latinName(2025, 'ChristmasWeekday0111'));
    }

    public function testAfterEpiphany(): void
    {
        // Missale Ambrosianum 1981, index of readings: "Dominica IV post Epiphaniam". In 2026 Baptism is 11 January
        // (Sunday I) and Lent begins 22 February, so 1 February is Sunday IV, 8 and 15 February the last two.
        self::assertSame('Dominica IV post Epiphaniam', $this->latinName(2026, 'AfterEpiphany4'));
        // Derived, provisional until the 2026 editio altera: the Italian "Penultima/Ultima Domenica dopo l’Epifania".
        self::assertSame('Dominica penultima post Epiphaniam', $this->latinName(2026, 'AfterEpiphany5'));
        self::assertSame('Dominica ultima post Epiphaniam', $this->latinName(2026, 'AfterEpiphany6'));
        // Derived: the week named after its Sunday, as the ordo names it ("della settimana della IV Domenica").
        self::assertSame('Sabbato hebdomadæ Dominicæ IV post Epiphaniam', $this->latinName(2026, 'AfterEpiphanyWeekday5Saturday'));
        self::assertSame('Feria II hebdomadæ Dominicæ ultimæ post Epiphaniam', $this->latinName(2026, 'AfterEpiphanyWeekday7Monday'));
    }

    public function testLentAndHolyWeek(): void
    {
        // Missale Ambrosianum 1981, "SABBATO HEBDOMADÆ I QUADRAGESIMÆ" and the same frame for every week of Lent.
        self::assertSame('Feria III hebdomadæ I Quadragesimæ', $this->latinName(2025, 'LentWeekday1Tuesday'));
        self::assertSame('Sabbato hebdomadæ IV Quadragesimæ', $this->latinName(2025, 'LentWeekday4Saturday'));
        // Missale Ambrosianum 1981, p. 213: "FERIA II HEBDOMADÆ IN AUTHENTICA".
        self::assertSame('Feria II hebdomadæ in Authentica', $this->latinName(2025, 'LentWeekday6Monday'));
        self::assertSame('Feria IV hebdomadæ in Authentica', $this->latinName(2025, 'LentWeekday6Wednesday'));
    }

    public function testEasterTime(): void
    {
        // Missale Ambrosianum 1981, p. 292: "FERIA II POST DOMINICAM II PASCHÆ", and so on to Sunday VII.
        self::assertSame('Feria II post Dominicam II Paschæ', $this->latinName(2025, 'EasterWeekday2Monday'));
        self::assertSame('Sabbato post Dominicam V Paschæ', $this->latinName(2025, 'EasterWeekday5Saturday'));
        // The Friday after the Ascension keeps the frame: "FERIA VI POST DOMINICAM VI PASCHÆ" (1981, n. 152).
        self::assertSame('Feria VI post Dominicam VI Paschæ', $this->latinName(2025, 'EasterWeekday6Friday'));
    }
}
