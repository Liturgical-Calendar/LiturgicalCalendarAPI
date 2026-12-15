<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A reading that changes from year to year of the Sunday cycle changes in every locale.
 *
 * The three `dominicale_et_festivum_{A,B,C}` folders each hold a row per celebration. #978 found two rows
 * that held another year's readings: the Easter Vigil gospel was Luke 24:1-12 in all three years in `fr`, `it`,
 * `la` and `nl` (the Ordo Lectionum Missae, n. 41, gives Mt 28:1-10, Mk 16:1-7, Lk 24:1-12), and `fr`'s Year C
 * row for Christ the Eternal High Priest was a copy of Year B's. Schema validation and the key-set comparison of
 * `LectionaryCorpusTest` both pass such a row: every key is present, every value is a well-formed string.
 *
 * The assertion: for a celebration in all three folders, a field (nested fields included) that BOTH reference
 * locales fill with different values in two years must not hold one and the same value in those two years in
 * any other locale. Both references must differ, not either: many acclamations are the same in every year of
 * the Ordo (Trinity's Rev 1:8, Lent 2's voice from the cloud), and `en`, which follows the US lectionary, varies
 * some of them where the Ordo does not. Requiring `hr` to agree keeps those out.
 *
 * Identical strings are the defect this catches; a copy that also changed its punctuation would escape it.
 */
#[CoversNothing]
final class LectionaryYearCycleTest extends TestCase
{
    private const string ROOT = 'jsondata/sourcedata/rite/roman/lectionary/dominicale_et_festivum_';

    /** @var list<string> */
    private const array YEARS = ['A', 'B', 'C'];

    /** @var list<string> */
    private const array REFERENCES = ['en', 'hr'];

    /**
     * @return array<mixed> one year's file for one locale, or [] if it is absent
     */
    private static function file(string $year, string $locale): array
    {
        $path = dirname(__DIR__) . '/' . self::ROOT . $year . '/' . $locale . '.json';
        if (!is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        return is_array($data) ? $data : [];
    }

    /**
     * Every string leaf under an entry, by its path: `/gospel`, `/night/first_reading`.
     *
     * @return array<string, string>
     */
    private static function leaves(mixed $entry, string $prefix = ''): array
    {
        if (is_string($entry)) {
            return [$prefix => $entry];
        }
        if (!is_array($entry)) {
            return [];
        }
        $out = [];
        foreach ($entry as $key => $value) {
            $out += self::leaves($value, $prefix . '/' . $key);
        }
        return $out;
    }

    /** @return list<string> locales present in Year A, in name order */
    private static function locales(): array
    {
        $files = glob(dirname(__DIR__) . '/' . self::ROOT . 'A/*.json') ?: [];
        $out   = array_map(static fn (string $f): string => basename($f, '.json'), $files);
        sort($out);
        return $out;
    }

    public function testAReadingTheReferencesVaryByYearVariesInEveryLocale(): void
    {
        $locales = self::locales();
        /** @var array<string, array<string, array<mixed>>> $data year => locale => file */
        $data = [];
        foreach (self::YEARS as $year) {
            foreach ($locales as $locale) {
                $data[$year][$locale] = self::file($year, $locale);
            }
        }

        $keys = array_keys($data['A']['en']);
        foreach (['B', 'C'] as $year) {
            $keys = array_values(array_intersect($keys, array_keys($data[$year]['en'])));
        }

        $copies   = [];
        $compared = 0;
        $pairs    = [['A', 'B'], ['A', 'C'], ['B', 'C']];

        foreach ($keys as $key) {
            foreach ($pairs as [$a, $b]) {
                $ref = [];
                foreach (self::REFERENCES as $r) {
                    $ref[$r] = [self::leaves($data[$a][$r][$key] ?? null), self::leaves($data[$b][$r][$key] ?? null)];
                }
                foreach (array_keys($ref['en'][0]) as $field) {
                    foreach ($ref as [$inA, $inB]) {
                        $va = trim($inA[$field] ?? '');
                        $vb = trim($inB[$field] ?? '');
                        if ('' === $va || '' === $vb || $va === $vb) {
                            continue 2;
                        }
                    }
                    foreach (array_diff($locales, self::REFERENCES) as $locale) {
                        $va = trim(self::leaves($data[$a][$locale][$key] ?? null)[$field] ?? '');
                        $vb = trim(self::leaves($data[$b][$locale][$key] ?? null)[$field] ?? '');
                        if ('' === $va || '' === $vb) {
                            continue;
                        }
                        ++$compared;
                        if ($va === $vb) {
                            $copies[] = "{$key}{$field}, years {$a} and {$b}, {$locale}: \"{$va}\"";
                        }
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $copies,
            "Both references vary these readings by year, but these locales repeat one year's reading:\n" . implode("\n", $copies)
        );
        $this->assertGreaterThan(50, $compared, 'Too few readings were compared for this test to mean anything.');
    }
}
