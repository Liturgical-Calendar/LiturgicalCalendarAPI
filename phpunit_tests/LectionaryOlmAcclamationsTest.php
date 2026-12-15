<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `it`, `hr` and `en` all record the gospel acclamations of the *Ordo lectionum Missae* (1981), so they name the same
 * verses and have `Cf.` in the same places (#1126). A conference's own choice belongs in `overrides/{locale}.json`.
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
                if (self::verses($citation) !== self::verses($other[$path])) {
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
     * A citation without its language: whether it has a `Cf.`, then its numbers, a psalm by its Hebrew one. English
     * repeats the verse number that the others share between two parts (`17b, 17a` for `17b.a`).
     *
     * @return list<string>
     */
    private static function verses(string $citation): array
    {
        $hebrew = (string) preg_replace('/\d+ \((\d+)\)/', '$1', $citation);
        $full   = (string) preg_replace('/(\d+)([a-z])\.([a-z])\b/', '$1$2.$1$3', $hebrew);
        preg_match_all('/^(?:Cf|Usp)\.|\d+[a-z]*|[-|;]/u', str_replace('–', '-', $full), $matches);
        return array_map(static fn (string $part): string => 'Usp.' === $part ? 'Cf.' : $part, $matches[0]);
    }
}
