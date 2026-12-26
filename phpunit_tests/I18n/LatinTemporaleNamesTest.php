<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\I18n;

use LiturgicalCalendar\Api\LatinUtils;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Latin names of the Roman temporale are the Missale Romanum's (editio typica tertia, 2002), not translations.
 *
 * The Missal prints its Mass headings in capitals; the casing here is that of its Index generalis, which prints the
 * same titles in running case ("Dominica II post Nativitatem", "In Baptismate Domini", "Tempus “per annum”"). Each
 * expected value names the heading it comes from. Where a name is composed in code rather than read from this file,
 * the file holds only its printed stem: the second Sunday of Easter is "Dominica II Paschæ" here and gains "seu de
 * divina Misericordia" from its gettext frame.
 */
#[CoversNothing]
final class LatinTemporaleNamesTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../jsondata/sourcedata/rite/roman/missals/propriumdetempore/i18n/la.json';

    /**
     * @return array<string, array{string, string}>
     */
    public static function printedNames(): array
    {
        $cases = [
            // DOMINICA I–IV ADVENTUS; "Gaudete" is the introit's incipit, not part of the name.
            'Advent1'         => 'Dominica I Adventus',
            'Advent2'         => 'Dominica II Adventus',
            'Advent3'         => 'Dominica III Adventus',
            'Advent4'         => 'Dominica IV Adventus',
            'Christmas'       => 'In Nativitate Domini',
            'HolyFamily'      => 'Sanctæ Familiæ Iesu, Mariæ et Ioseph',
            'MaryMotherOfGod' => 'Sollemnitas Sanctæ Dei Genetricis Mariæ',
            'Christmas2'      => 'Dominica II post Nativitatem',
            'Epiphany'        => 'In Epiphania Domini',
            'BaptismLord'     => 'In Baptismate Domini',
            'AshWednesday'    => 'Feria IV Cinerum',
            'PalmSun'         => 'Dominica in Palmis de Passione Domini',
            'HolyThursChrism' => 'Missa Chrismatis',
            // FERIA V IN CENA DOMINI: the evening Mass; FERIA V HEBDOMADÆ SANCTÆ heads the Chrism Mass.
            'HolyThurs'       => 'Feria V in Cena Domini',
            'GoodFri'         => 'Feria VI in Passione Domini',
            'EasterVigil'     => 'Vigilia paschalis in nocte sancta',
            'Easter'          => 'Dominica Paschæ in Resurrectione Domini',
            'Easter2'         => 'Dominica II Paschæ',
            'Ascension'       => 'In Ascensione Domini',
            'Pentecost'       => 'Dominica Pentecostes',
            'Trinity'         => 'Sanctissimæ Trinitatis',
            'CorpusChristi'   => 'Ss.mi Corporis et Sanguinis Christi',
            'SacredHeart'     => 'Sacratissimi Cordis Iesu',
            'ImmaculateHeart' => 'Immaculati Cordis beatæ Mariæ Virginis',
            'ChristKing'      => 'Domini nostri Iesu Christi universorum Regis',
        ];
        for ($n = 1; $n <= 5; $n++) {
            $cases["Lent{$n}"] = 'Dominica ' . LatinUtils::romanNumeral($n) . ' in Quadragesima';
        }
        for ($n = 3; $n <= 7; $n++) {
            $cases["Easter{$n}"] = 'Dominica ' . LatinUtils::romanNumeral($n) . ' Paschæ';
        }
        // DOMINICA II “ PER ANNUM ” … DOMINICA XXXIII “ PER ANNUM ”
        for ($n = 2; $n <= 33; $n++) {
            $cases["OrdSunday{$n}"] = 'Dominica ' . LatinUtils::romanNumeral($n) . ' “per annum”';
        }

        $out = [];
        foreach ($cases as $key => $name) {
            $out[$key] = [$key, $name];
        }
        return $out;
    }

    #[DataProvider('printedNames')]
    public function testNameIsTheMissalsPrintedForm(string $key, string $expected): void
    {
        /** @var array<string, string> $names */
        $names = json_decode((string) file_get_contents(self::FILE), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey($key, $names);
        self::assertSame($expected, $names[$key]);
    }
}
