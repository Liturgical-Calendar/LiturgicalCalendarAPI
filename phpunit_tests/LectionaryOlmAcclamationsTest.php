<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `it`, `hr` and `en` all record the gospel acclamations of the *Ordo lectionum Missae* (1981), so they name the same
 * books and verses and have `Cf.` in the same places (#1126). A conference's own choice belongs in `overrides/{locale}.json`.
 */
#[CoversNothing]
final class LectionaryOlmAcclamationsTest extends TestCase
{
    /** Where `en` keeps a citation the OLM does not have; the README gives the reasons. */
    private const array EN_EXCEPTIONS = [
        'Lent2',
        'HolyNameMary',
        'JuanDiego',
        'NameJesus',
        'StAdalbert',
        'StApollinaris',
        'StAugustineZhaoRong',
        'StChristopherMagallanes',
        'StLouisGrignionMontfort',
        'StMaximilianKolbe',
        'StPeterClaver',
        'StRitaCascia',
        'StSharbelMakhluf',
        'StsLawrenceRuiz',
    ];

    /** Every book the acclamations cite: the Italian name => the Croatian and English ones. */
    private const array BOOKS = [
        'Amos'          => ['Am', 'Amos'],
        'Apocalisse'    => ['Otk', 'Revelation'],
        'Atti'          => ['Dj', 'Acts'],
        'Colossesi'     => ['Kol', 'Colossians'],
        'Corinzi'       => ['Kor', 'Corinthians'],
        'Cronache'      => ['Ljet', 'Chronicles'],
        'Ebrei'         => ['Heb', 'Hebrews'],
        'Efesini'       => ['Ef', 'Ephesians'],
        'Ezechiele'     => ['Ez', 'Ezekiel'],
        'Filippesi'     => ['Fil', 'Philippians'],
        'Galati'        => ['Gal', 'Galatians'],
        'Giacomo'       => ['Jak', 'James'],
        'Gioele'        => ['Jl', 'Joel'],
        'Giovanni'      => ['Iv', 'John'],
        'Isaia'         => ['Iz', 'Isaiah'],
        'Luca'          => ['Lk', 'Luke'],
        'Marco'         => ['Mk', 'Mark'],
        'Matteo'        => ['Mt', 'Matthew'],
        'Pietro'        => ['Pt', 'Peter'],
        'Romani'        => ['Rim', 'Romans'],
        'Salmo'         => ['Ps', 'Psalm'],
        'Samuele'       => ['Sam', 'Samuel'],
        'Tessalonicesi' => ['Sol', 'Thessalonians'],
        'Timoteo'       => ['Tim', 'Timothy'],
    ];

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function localeProvider(): array
    {
        return [
            'hr' => ['hr', []],
            'en' => ['en', self::EN_EXCEPTIONS],
        ];
    }

    /** @param list<string> $exceptions */
    #[DataProvider('localeProvider')]
    public function testTheAcclamationsAreThoseOfTheItalianFile(string $locale, array $exceptions): void
    {
        $files = glob(dirname(__DIR__) . '/jsondata/sourcedata/rite/roman/lectionary/*/it.json');
        self::assertNotEmpty($files);

        $differences = [];
        foreach ($files as $file) {
            $italian = self::acclamations($file);
            self::assertNotEmpty($italian);
            $other = self::acclamations(dirname($file) . "/{$locale}.json");
            foreach ($italian as $path => $citation) {
                if (in_array(explode('/', $path)[0], $exceptions, true)) {
                    continue;
                }
                self::assertArrayHasKey($path, $other);
                if (self::reference($citation) !== self::reference($other[$path])) {
                    $differences[] = basename(dirname($file)) . " {$path}: it `{$citation}`, {$locale} `{$other[$path]}`";
                }
            }
        }

        self::assertSame([], $differences);
    }

    /** @return array<string, string> path => citation */
    private static function acclamations(string $file): array
    {
        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $found    = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveArrayIterator($data));
        foreach ($iterator as $key => $value) {
            if ('gospel_acclamation' !== $key) {
                continue;
            }
            self::assertIsString($value);
            $path = [];
            for ($depth = 0; $depth < $iterator->getDepth(); ++$depth) {
                $path[] = (string) $iterator->getSubIterator($depth)?->key();
            }
            $found[implode('/', $path)] = $value;
        }
        return $found;
    }

    /**
     * A citation without its language: its books by their Italian names, whether it has a `Cf.`, and its numbers, a
     * psalm by its Hebrew one. English repeats the verse number that the others share between two parts (`17b, 17a` for
     * `17b.a`). A book that {@see self::BOOKS} lacks stays as written, and so never matches.
     *
     * @return list<string>
     */
    private static function reference(string $citation): array
    {
        $hebrew = (string) preg_replace('/\d+ \((\d+)\)/', '$1', $citation);
        $full   = (string) preg_replace('/(\d+)([a-z])\.([a-z])\b/', '$1$2.$1$3', $hebrew);
        preg_match_all('/(?:Cf|Usp)\.|\p{Lu}\p{L}+|\d+[a-z]*|[-|;]/u', str_replace('–', '-', $full), $matches);

        $italian = ['Usp.' => 'Cf.'];
        foreach (self::BOOKS as $book => [$croatian, $english]) {
            $italian[$croatian] = $book;
            $italian[$english]  = $book;
        }
        return array_map(static fn (string $part): string => $italian[$part] ?? $part, $matches[0]);
    }
}
