<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Easter Vigil's second, sixth and seventh readings, in each locale's file, are the ones the Ordo gives.
 *
 * The second reading's short form is `Gen 22, 1-2. 9a. 10-13. 15-18` (OLM n. 41): of verse 9, only the
 * arrival at the place. `en`, `fr`, `hr`, `la` and `nl` read the whole of verse 9, which also has Abraham
 * build the altar and bind Isaac, the very lines the short form leaves out (#1098).
 *
 * The Ordo Lectionum Missae (1981, n. 41) gives them as `Bar 3, 9-15. 32 - 4, 4` and `Ez 36, 16-17a. 18-28`,
 * in every year. Every locale had the sixth as `3:9-15,32;4:4`, which reads as verse 32 and then verse 4:4
 * alone, dropping 4:1-3; and the seventh as `16-17,18-28`, which reads verse 17 whole. `la` and `nl` also
 * spelt the book `Ezekielis` in Year B. Each was well-formed for the schema, so no check caught them.
 *
 * Verse numbers are not the same across Bible editions in general: Sirach and Esther are cited by Nova
 * Vulgata numbers in `it`, and the psalms differ by locale. For these two passages the Ordo, the CEI
 * lectionary and the USCCB's readings agree, so the test asks for the Ordo's numbers in each file. A locale
 * whose lectionary follows an edition that numbers them differently belongs in its own expectation here,
 * recorded with that edition, rather than loosening the check for every locale.
 *
 * Citation styles differ by locale (`3:9-15,32-4:4`, `3, 9-15.32 - 4, 4`, `3,9-15.32–4,4`), so the test
 * compares the chapter and verse numbers in order, which every style shares, and refuses a `;`, which here
 * can only mean the span was cut at the chapter.
 */
#[CoversNothing]
final class LectionaryEasterVigilTest extends TestCase
{
    private const string FOLDER = 'jsondata/sourcedata/rite/roman/lectionary';

    /** How each locale names the two books. */
    private const string BARUCH  = '/^(?:Baruch|Baruc|Bar)\s/u';
    private const string EZEKIEL = '/^(?:Ezekiel|Ézéchiel|Ezechielis|Ezechiele|Ezechiël|Ez)\s/u';
    private const string GENESIS = '/^(?:Genesis|Genèse|Genesi|Post)\s/u';

    /** @return array<string, array{string, string}> "year locale" => [year, locale] */
    public static function files(): array
    {
        $out = [];
        foreach (['A', 'B', 'C'] as $year) {
            $files = glob(dirname(__DIR__) . '/' . self::FOLDER . "/dominicale_et_festivum_{$year}/*.json") ?: [];
            foreach ($files as $file) {
                $locale                   = basename($file, '.json');
                $out["{$year} {$locale}"] = [$year, $locale];
            }
        }
        return $out;
    }

    /** @return list<string> the chapter and verse numbers of a citation, in order, verse letters kept */
    private static function numbers(string $citation): array
    {
        preg_match_all('/\d+[a-z]?/u', preg_replace('/^\D+/u', '', $citation) ?? '', $m);
        return $m[0];
    }

    #[DataProvider('files')]
    public function testTheSecondReadingsShortFormEndsVerseNineAtItsFirstHalf(string $year, string $locale): void
    {
        $path = dirname(__DIR__) . '/' . self::FOLDER . "/dominicale_et_festivum_{$year}/{$locale}.json";
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        $vigil = $data['EasterVigil'] ?? null;
        $this->assertIsArray($vigil, "{$year} {$locale}: no EasterVigil entry");
        $second = $vigil['second_reading'] ?? null;
        $this->assertIsString($second);

        $forms = explode('|', $second);
        $this->assertCount(2, $forms, "{$year} {$locale}: the second reading has a longer and a shorter form");
        foreach ($forms as $form) {
            $this->assertMatchesRegularExpression(self::GENESIS, $form, "{$year} {$locale}: second reading");
        }
        $this->assertSame(['22', '1', '18'], self::numbers($forms[0]), "{$year} {$locale}: {$forms[0]}");
        $this->assertSame(['22', '1', '2', '9a', '10', '13', '15', '18'], self::numbers($forms[1]), "{$year} {$locale}: {$forms[1]}");
    }

    #[DataProvider('files')]
    public function testTheSixthAndSeventhReadingsAreTheOnesTheOrdoGives(string $year, string $locale): void
    {
        $path = dirname(__DIR__) . '/' . self::FOLDER . "/dominicale_et_festivum_{$year}/{$locale}.json";
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        $vigil = $data['EasterVigil'] ?? null;
        $this->assertIsArray($vigil, "{$year} {$locale}: no EasterVigil entry");
        $sixth   = $vigil['sixth_reading'] ?? null;
        $seventh = $vigil['seventh_reading'] ?? null;
        $this->assertIsString($sixth);
        $this->assertIsString($seventh);

        $this->assertMatchesRegularExpression(self::BARUCH, $sixth, "{$year} {$locale}: sixth reading");
        $this->assertStringNotContainsString(';', $sixth, "{$year} {$locale}: the sixth reading runs from 3:32 through 4:4");
        $this->assertSame(['3', '9', '15', '32', '4', '4'], self::numbers($sixth), "{$year} {$locale}: {$sixth}");

        $this->assertMatchesRegularExpression(self::EZEKIEL, $seventh, "{$year} {$locale}: seventh reading");
        $this->assertSame(['36', '16', '17a', '18', '28'], self::numbers($seventh), "{$year} {$locale}: {$seventh}");
    }
}
