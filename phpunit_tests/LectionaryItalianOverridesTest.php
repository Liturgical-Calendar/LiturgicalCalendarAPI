<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `it.json` follows the *Ordo lectionum Missae* (1981), and `overrides/it_IT.json` restores what the CEI
 * lectionaries print where they differ (#1126). One case for each kind of difference, as the two books print it.
 */
#[CoversNothing]
final class LectionaryItalianOverridesTest extends TestCase
{
    private const string LECTIONARY = __DIR__ . '/../jsondata/sourcedata/rite/roman/lectionary/';

    /** @return array<string, array{0: string, 1: list<string>, 2: string, 3: string}> section, path, OLM, CEI */
    public static function differences(): array
    {
        return [
            'other verses'               => ['dominicale_et_festivum_C', ['Advent3', 'first_reading'], 'Sofonia 3, 14-18a', 'Sofonia 3, 14-17'],
            'verse parts'                => ['dominicale_et_festivum_A', ['OrdSunday25', 'gospel'], 'Matteo 20, 1-16a', 'Matteo 20, 1-16'],
            'Cf. in the CEI only'        => ['feriale_per_annum_I', ['OrdWeekday4Tuesday', 'gospel_acclamation'], 'Matteo 8, 17', 'Cf. Matteo 8, 17'],
            'Cf. in the OLM only'        => ['feriale_per_annum_II', ['OrdWeekday23Tuesday', 'gospel_acclamation'], 'Cf. Giovanni 15, 16', 'Giovanni 15, 16'],
            'a canticle'                 => ['dominicale_et_festivum_B', ['BaptismLord', 'responsorial_psalm'], 'Salmo 28 (29)|Isaia 12, 2-3.4bcd.5-6', 'Isaia 12, 2-6'],
            'only the set of the year'   => ['dominicale_et_festivum_B', ['Pentecost', 'day', 'gospel'], 'Giovanni 20, 19-23|Giovanni 15, 26-27; 16, 12-15', 'Giovanni 15, 26-27; 16, 12-15'],
            'an alternative psalm'       => ['dominicale_et_festivum_C', ['OrdSunday15', 'responsorial_psalm'], 'Salmo 68 (69)|Salmo 18 (19)', 'Salmo 18 (19)'],
            'no citation in the OLM'     => ['dominicale_et_festivum_A', ['Lent2', 'gospel_acclamation'], '', 'Cf. Marco 9, 7'],
            'no citation in the CEI'     => ['sanctorum', ['StVincentDeacon', 'gospel_acclamation'], 'Matteo 5, 10', ''],
            'another text for a saint'   => ['sanctorum', ['StJohnBosco', 'gospel_acclamation'], 'Matteo 23, 11.12b', 'Matteo 11, 25'],
            'both print it the same way' => ['sanctorum', ['Visitation', 'gospel_acclamation'], 'Cf. Luca 1, 45', 'Cf. Luca 1, 45'],
        ];
    }

    /** @param list<string> $path */
    #[DataProvider('differences')]
    public function testEachBookHasItsOwnCitation(string $section, array $path, string $olm, string $cei): void
    {
        $base = self::read($section . '/it.json');
        self::assertSame($olm, self::at($base, $path));

        $merged = LectionaryOverrides::merge($base, self::read($section . '/overrides/it_IT.json'));
        self::assertSame($cei, self::at($merged, $path));
    }

    /** @return array<mixed> */
    private static function read(string $file): array
    {
        $data = json_decode((string) file_get_contents(self::LECTIONARY . $file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $path
     */
    private static function at(array $node, array $path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($node);
            $node = $node[$key];
        }
        return $node;
    }
}
