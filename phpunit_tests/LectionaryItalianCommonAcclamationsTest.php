<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A memorial that the *Lezionario per le celebrazioni dei santi* (CEI) refers to a Common gives the page of each
 * reading it chooses there. In the Commons each gospel is printed with its own acclamation, right before it, so the
 * acclamation of such a memorial is the one printed with the gospel it names.
 *
 * `it.json` records the acclamations of the 1981 *Ordo lectionum Missae*, which has none for these memorials, so the
 * CEI book's acclamation is in `overrides/it_IT.json` (see `LectionaryOlmAcclamationsTest`), as for St Martin I.
 */
#[CoversNothing]
final class LectionaryItalianCommonAcclamationsTest extends TestCase
{
    private const string SANCTORUM = __DIR__ . '/../jsondata/sourcedata/rite/roman/lectionary/sanctorum/';

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> event key, gospel, `it`, `it_IT` */
    public static function memorials(): array
    {
        return [
            'Lc 1, 39-47, p. 750'          => ['HolyNameMary', 'Luca 1, 39-47', '', 'Cf. Luca 1, 45'],
            'Gv 10, 11-16, p. 885'         => ['StAdalbert', 'Giovanni 10, 11-16', '', 'Giovanni 10, 14'],
            'Gv 12, 24-26, p. 812'         => ['StAugustineZhaoRong', 'Giovanni 12, 24-26', '', 'Giacomo 1, 12'],
            'Gv 12, 24-26, p. 812 (bis)'   => ['StChristopherMagallanes', 'Giovanni 12, 24-26', '', 'Giacomo 1, 12'],
            'Mt 28, 16-20, p. 875'         => ['StLouisGrignionMontfort', 'Matteo 28, 16-20', '', 'Matteo 28, 19a.20b'],
            'Mt 25, 31-46, p. 1055'        => ['StPeterClaver', 'Matteo 25, 31-40', '', 'Cf. Giovanni 13, 34'],
            'Lc 6, 27-38, p. 1064'         => ['StRitaCascia', 'Luca 6, 27-38', '', 'Giovanni 13, 34'],
            'Mt 19, 27-29, p. 1048'        => ['StSharbelMakhluf', 'Matteo 19, 27-29', '', 'Matteo 5, 3'],
            'Gv 15, 18-21, p. 813'         => ['StsLawrenceRuiz', 'Giovanni 15, 18-21', '', 'Matteo 5, 10'],
            'Gv 15, 18-21, p. 813 (bis)'   => ['StsPontianHippolytus', 'Giovanni 15, 18-21', '', 'Matteo 5, 10'],
            'Gv 15, 18-21, as St Martin I' => ['StMartinPope', 'Giovanni 15, 18-21', '', 'Matteo 5, 10'],
        ];
    }

    #[DataProvider('memorials')]
    public function testTheAcclamationIsTheOnePrintedWithTheGospel(string $eventKey, string $gospel, string $it, string $itIT): void
    {
        $base = self::read('it.json');
        self::assertIsArray($base[$eventKey]);
        self::assertSame($gospel, $base[$eventKey]['gospel']);
        self::assertSame($it, $base[$eventKey]['gospel_acclamation']);

        $merged = LectionaryOverrides::merge($base, self::read('overrides/it_IT.json'));
        self::assertIsArray($merged[$eventKey]);
        self::assertSame($itIT, $merged[$eventKey]['gospel_acclamation']);
    }

    /** @return array<mixed> */
    private static function read(string $file): array
    {
        $data = json_decode((string) file_get_contents(self::SANCTORUM . $file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }
}
