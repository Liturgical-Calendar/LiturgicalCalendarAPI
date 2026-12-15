<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every Croatian citation in the rite-level lectionary has one form.
 *
 * Most `hr` fields were filled from the `it` corpus, which was checked against the printed CEI lectionaries, and
 * then checked against the *Ordo lectionum Missae* (1981). The form is the one `hr` already used: an optional
 * `Usp. ` (the Croatian `Cf.`), a book by its Croatian abbreviation, then `chapter,verses` with no space after the
 * comma, verses separated by `.`, a span across chapters written with an en dash (`1 Iv 2,29–3,6`) and `; ` between
 * segments, which may name another book. A book of one chapter takes verses only (`Jd 17.20b-25`). A psalm is `Ps`
 * with its bare Hebrew number, with or without verses (that numbering is `lint:lectionary-psalms`'s concern; this
 * test checks only the shape). A whole chapter is cited by its number alone. `|` separates alternatives, each of
 * which must have the form.
 */
#[CoversNothing]
final class LectionaryCroatianCitationFormTest extends TestCase
{
    /** Croatian book abbreviations, as the corpus already used them. */
    private const BOOKS = [
        'Post',
        'Izl',
        'Lev',
        'Br',
        'Pnz',
        'Jš',
        'Suc',
        'Rut',
        '1 Sam',
        '2 Sam',
        '1 Kr',
        '2 Kr',
        '1 Ljet',
        '2 Ljet',
        'Ezr',
        'Neh',
        'Tob',
        'Jdt',
        'Est',
        '1 Mak',
        '2 Mak',
        'Job',
        'Ps',
        'Izr',
        'Prop',
        'Pj',
        'Mudr',
        'Sir',
        'Iz',
        'Jr',
        'Tuž',
        'Bar',
        'Ez',
        'Dn',
        'Hoš',
        'Jl',
        'Am',
        'Ob',
        'Jon',
        'Mih',
        'Nah',
        'Hab',
        'Sef',
        'Hag',
        'Zah',
        'Mal',
        'Mt',
        'Mk',
        'Lk',
        'Iv',
        'Dj',
        'Rim',
        '1 Kor',
        '2 Kor',
        'Gal',
        'Ef',
        'Fil',
        'Kol',
        '1 Sol',
        '2 Sol',
        '1 Tim',
        '2 Tim',
        'Tit',
        'Flm',
        'Heb',
        'Jak',
        '1 Pt',
        '2 Pt',
        '1 Iv',
        '2 Iv',
        '3 Iv',
        'Jd',
        'Otk',
    ];

    private const SINGLE_CHAPTER = ['Ob', 'Flm', '2 Iv', '3 Iv', 'Jd'];

    /** @param array<string> $names */
    private static function alternation(array $names): string
    {
        // longest first, so that `1 Iv` is not read as `Iv`
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $quoted = [];
        foreach ($names as $name) {
            $quoted[] = preg_quote($name, '/');
        }
        return implode('|', $quoted);
    }

    private static function citationPattern(): string
    {
        $verses = '\\d+[a-z]*(?:[.\\-](?:\\d+[a-z]*|[a-z]+))*';
        $span   = '\\d+,' . $verses . '(?:–\\d+,' . $verses . ')?';
        $books  = self::alternation(array_diff(self::BOOKS, ['Ps'], self::SINGLE_CHAPTER));

        // `; ` joins segments, and may name a second book: `Iv 1,7; Lk 1,17`
        $reading = '(?:' . $books . ') ' . $span . '(?:; ?(?:(?:' . $books . ') )?' . $span . ')*';
        $single  = '(?:' . self::alternation(self::SINGLE_CHAPTER) . ') ' . $verses;
        $psalm   = 'Ps \\d+(?:,' . $verses . ')?(?:; ?\\d+(?:,' . $verses . ')?)?';
        $chapter = '(?:' . $books . ') \\d+';

        return '/^(?:Usp\\. )?(?:' . $reading . '|' . $single . '|' . $psalm . '|' . $chapter . ')$/u';
    }

    /**
     * @return \Generator<string, array{string, string}> path within the corpus => citation
     */
    private static function croatianCitations(): \Generator
    {
        $files = glob(dirname(__DIR__) . '/jsondata/sourcedata/rite/roman/lectionary/*/hr.json');
        self::assertIsArray($files);
        foreach ($files as $file) {
            $contents = file_get_contents($file);
            self::assertIsString($contents);
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            yield from self::leaves($data, basename(dirname($file)));
        }
    }

    /**
     * @param array<mixed> $node
     * @return \Generator<string, array{string, string}>
     */
    private static function leaves(array $node, string $path): \Generator
    {
        foreach ($node as $key => $value) {
            $where = $path . '/' . $key;
            if (is_array($value)) {
                yield from self::leaves($value, $where);
            } elseif (is_string($value) && '' !== $value) {
                foreach (explode('|', $value) as $i => $part) {
                    yield $where . ( $i > 0 ? "|$i" : '' ) => [$where, $part];
                }
            }
        }
    }

    public function testEveryCroatianCitationHasOneForm(): void
    {
        $pattern  = self::citationPattern();
        $failures = [];
        $checked  = 0;
        foreach (self::croatianCitations() as [$where, $citation]) {
            $checked++;
            if (1 !== preg_match($pattern, $citation)) {
                $failures[] = sprintf('%s: "%s"', $where, $citation);
            }
        }

        $this->assertGreaterThan(3500, $checked, 'The Croatian citations must actually be checked.');
        $this->assertSame([], $failures, "Croatian citations not in the corpus form:\n" . implode("\n", $failures));
    }

    /**
     * The pattern must reject what a hand-typed or machine-converted citation would get wrong, or the test above proves nothing.
     */
    public function testThePatternRejectsOtherForms(): void
    {
        $pattern = self::citationPattern();
        foreach (
            [
                'Iv 6, 1-15',
                'Iv 6:1-15',
                'Ivan 6,1-15',
                'Post 1,1-2,2',
                '1 Iv 2,29 - 3,6',
                'Cf. Mt 6,19a.21',
                'Ps 23 (22)',
                'Jd 1,17',
                'Salmo 95 (96)',
            ] as $bad
        ) {
            $this->assertSame(0, preg_match($pattern, $bad), "should be rejected: $bad");
        }
        foreach (
            [
                'Post 1,1–2,2',
                'Bar 3,9-15.32–4,4',
                'Usp. Iv 6,63c.68c',
                'Otk 11,19a; 12,1-6a.10ab',
                'Iv 1,7; Lk 1,17',
                'Ps 42,3.5;43,3.4',
                'Ps 42; 43',
                'Ps 147',
                'Ps 69',
                'Jd 17.20b-25',
                'Tob 13',
                'Est 4,17n.p-r.aa-bb.gg-hh',
            ] as $good
        ) {
            $this->assertSame(1, preg_match($pattern, $good), "should be accepted: $good");
        }
    }
}
