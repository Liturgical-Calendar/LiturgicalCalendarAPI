<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Models\Calendar\Temporale;

use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\Temporale\AmbrosianTemporale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
        // Derived: the week named after its Sunday, as the ordo names it ("della settimana della IV Domenica"), in the
        // frame the 1981 Missal uses for the weeks after Easter and Pentecost ("Feria VI post dominicam II post
        // Pentecosten", Praenotanda; "FERIA II POST DOMINICAM II PASCHÆ", p. 292).
        self::assertSame('Sabbato post Dominicam IV post Epiphaniam', $this->latinName(2026, 'AfterEpiphanyWeekday5Saturday'));
        self::assertSame('Feria II post Dominicam ultimam post Epiphaniam', $this->latinName(2026, 'AfterEpiphanyWeekday7Monday'));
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

    public function testAfterPentecost(): void
    {
        // 2026: Pentecost 24 May, the Trinity Sunday I, 16 August Sunday XII; 29 August is a Saturday, so 23 August
        // is the Sunday before the Martyrdom and 30 August Sunday I after it.
        // Missale Ambrosianum 1981, index of readings: "Dominica XII post Pentecosten".
        self::assertSame('Dominica XII post Pentecosten', $this->latinName(2026, 'AfterPentecost12'));
        // Missale Ambrosianum 1981, Praenotanda: "Feria VI post dominicam II post Pentecosten".
        self::assertSame('Sabbato post Dominicam XII post Pentecosten', $this->latinName(2026, 'AfterPentecostWeekday13Saturday'));
        // Derived, provisional until the 2026 editio altera: the ordo's "settimana dopo Pentecoste" and "Domenica che
        // precede il Martirio di san Giovanni il Precursore"; the 1981 index calls the feast "Decollatio".
        self::assertSame('Feria III post Pentecosten', $this->latinName(2026, 'AfterPentecostWeekday1Tuesday'));
        self::assertSame('Dominica ante Decollationem', $this->latinName(2026, 'AfterPentecost13'));
        self::assertSame('Feria IV post Dominicam ante Decollationem', $this->latinName(2026, 'AfterPentecostWeekday14Wednesday'));
    }

    public function testAfterTheMartyrdomAndTheDedication(): void
    {
        // Missale Ambrosianum 1981, index of readings: "Dominica I post Decollationem", "Dominica II post Dedicationem".
        self::assertSame('Dominica VII post Decollationem', $this->latinName(2026, 'AfterPentecostMartyrdom7'));
        self::assertSame('Feria II post Dominicam I post Decollationem', $this->latinName(2026, 'AfterPentecostMartyrdomWeekday1Monday'));
        self::assertSame('Dominica II post Dedicationem', $this->latinName(2024, 'AfterPentecostDedication2'));
        // 2026: the Dedication 18 October, Advent 15 November. Derived: the ordo's "settimana dopo la Dedicazione" and
        // "ultima settimana dell’anno liturgico".
        self::assertSame('Feria III post Dedicationem', $this->latinName(2026, 'AfterPentecostDedicationWeekday1Tuesday'));
        self::assertSame('Feria II post Dominicam I post Dedicationem', $this->latinName(2026, 'AfterPentecostDedicationWeekday2Monday'));
        self::assertSame('Feria II hebdomadæ ultimæ anni liturgici', $this->latinName(2026, 'AfterPentecostDedicationWeekday4Monday'));
    }

    /**
     * Every name the engine produces, composed or from data, in Latin and Italian, for a year before the 2024 Missal
     * and one after it: none is empty, none keeps a placeholder, none writes a week number in Arabic digits.
     *
     * @return array<string, array{int, 'it'|'la'}>
     */
    public static function yearsAndLanguages(): array
    {
        return [
            'Latin 1980'   => [1980, 'la'],
            'Latin 2025'   => [2025, 'la'],
            'Italian 1980' => [1980, 'it'],
            'Italian 2025' => [2025, 'it'],
        ];
    }

    /**
     * @param 'it'|'la' $language
     */
    #[DataProvider('yearsAndLanguages')]
    public function testEveryNameIsComplete(int $year, string $language): void
    {
        $events = $this->runEngineEvents($year, $language);
        self::assertNotEmpty($events);
        $broken = [];
        foreach ($events as $key => $event) {
            if ('' === trim($event->name) || str_contains($event->name, '%') || 1 === preg_match('/\d/', $event->name)) {
                $broken[] = $key . ': "' . $event->name . '"';
            }
        }
        self::assertSame([], $broken);
    }
}
