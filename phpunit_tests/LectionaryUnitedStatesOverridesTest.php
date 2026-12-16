<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `en.json` follows the *Ordo lectionum Missae* (1981) where the USCCB's readings cite other verses, and
 * `overrides/en_US.json` restores what the USCCB prints (#1126). One case for each kind of difference.
 */
#[CoversNothing]
final class LectionaryUnitedStatesOverridesTest extends TestCase
{
    private const string LECTIONARY = __DIR__ . '/../jsondata/sourcedata/rite/roman/lectionary/';

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> section, event, field, OLM, US */
    public static function differences(): array
    {
        return [
            'a shorter reading'     => ['sanctorum', 'StSimonStJudeAp', 'gospel', 'Luke 6:12-19', 'Luke 6:12-16'],
            'a longer reading'      => ['feriale_per_annum_II', 'OrdWeekday26Saturday', 'first_reading', 'Job 42:1-3, 5-6, 12-16', 'Job 42:1-3, 5-6, 12-17'],
            'parts of verses'       => ['feriale_per_annum_I', 'OrdWeekday9Thursday', 'gospel', 'Mark 12:28b-34', 'Mark 12:28-34'],
            'a short form'          => ['dominicale_et_festivum_B', 'OrdSunday21', 'second_reading', 'Ephesians 5:21-32', 'Ephesians 5:21-32|Ephesians 5:2a, 25-32'],
            'a citation in US only' => ['dominicale_et_festivum_C', 'Lent2', 'gospel_acclamation', '', 'Cf. Matthew 17:5'],
        ];
    }

    #[DataProvider('differences')]
    public function testEachBookHasItsOwnCitation(string $section, string $event, string $field, string $olm, string $us): void
    {
        $base = self::read($section . '/en.json');
        self::assertIsArray($base[$event]);
        self::assertSame($olm, $base[$event][$field]);

        $merged = LectionaryOverrides::merge($base, self::read($section . '/overrides/en_US.json'));
        self::assertIsArray($merged[$event]);
        self::assertSame($us, $merged[$event][$field]);
    }

    /** @return array<mixed> */
    private static function read(string $file): array
    {
        $data = json_decode((string) file_get_contents(self::LECTIONARY . $file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }
}
