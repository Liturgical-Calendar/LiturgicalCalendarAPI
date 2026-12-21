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
}
