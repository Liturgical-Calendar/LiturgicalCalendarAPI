<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every Italian citation in the rite-level lectionary has the form the CEI lectionaries print.
 *
 * The Italian corpus was checked against the printed CEI lectionaries (Lezionario domenicale e festivo A, B
 * and C, the two weekday books for Ordinary Time, the weekday book for the seasons, and the Lezionario per
 * le celebrazioni dei santi). That pass found citations no reader could resolve, and nothing had caught
 * them: `Atti 22 3-16` (no comma), `Numberi 6, 22-27` (a book that does not exist), `Matteo 5,3`,
 * `Filemone 1, 9b-10.12-17` (Philemon has one chapter), `Genesi 1, 1-2:2` (English punctuation) and
 * chapter spans written with an en dash. Each is well-formed JSON and a valid string for the schema.
 *
 * `it.json` holds the OLM's citations and `overrides/it_IT.json` the CEI's where the two differ (#1126); both
 * are written in this form.
 *
 * The form is: an optional `Cf. `, a book named as the CEI names it, then `chapter, verses`, with
 * `chapter, verse - chapter, verse` for a span across chapters and `; ` between segments. A book of one
 * chapter takes verses only. A psalm is `Salmo` with its Vulgate number and, outside the aligned range, the
 * Hebrew number in brackets (that numbering is `lint:lectionary-psalms`'s concern; this test checks only the
 * shape). A whole chapter is cited by its number alone, as the weekday books print the Tobit canticle
 * (`Tobia 13`). `|` separates alternatives, each of which must have the form.
 */
#[CoversNothing]
final class LectionaryItalianCitationFormTest extends TestCase
{
    /** Book names as the CEI lectionaries print them in their reading headings. */
    private const BOOKS = [
        'Genesi',
        'Esodo',
        'Levitico',
        'Numeri',
        'Deuteronomio',
        'Giosuè',
        'Giudici',
        'Rut',
        '1 Samuele',
        '2 Samuele',
        '1 Re',
        '2 Re',
        '1 Cronache',
        '2 Cronache',
        'Esdra',
        'Neemia',
        'Tobia',
        'Giuditta',
        'Ester',
        '1 Maccabei',
        '2 Maccabei',
        'Giobbe',
        'Salmo',
        'Proverbi',
        'Qoèlet',
        'Cantico',
        'Sapienza',
        'Siracide',
        'Isaia',
        'Geremia',
        'Lamentazioni',
        'Baruc',
        'Ezechiele',
        'Daniele',
        'Osea',
        'Gioele',
        'Amos',
        'Abdia',
        'Giona',
        'Michea',
        'Naum',
        'Abacuc',
        'Sofonia',
        'Aggeo',
        'Zaccaria',
        'Malachia',
        'Matteo',
        'Marco',
        'Luca',
        'Giovanni',
        'Atti',
        'Romani',
        '1 Corinzi',
        '2 Corinzi',
        'Galati',
        'Efesini',
        'Filippesi',
        'Colossesi',
        '1 Tessalonicesi',
        '2 Tessalonicesi',
        '1 Timoteo',
        '2 Timoteo',
        'Tito',
        'Filemone',
        'Ebrei',
        'Giacomo',
        '1 Pietro',
        '2 Pietro',
        '1 Giovanni',
        '2 Giovanni',
        '3 Giovanni',
        'Giuda',
        'Apocalisse',
    ];

    private const SINGLE_CHAPTER = ['Abdia', 'Filemone', '2 Giovanni', '3 Giovanni', 'Giuda'];

    /** @param array<string> $names */
    private static function alternation(array $names): string
    {
        $quoted = [];
        foreach ($names as $name) {
            $quoted[] = preg_quote($name, '/');
        }
        return implode('|', $quoted);
    }

    private static function citationPattern(): string
    {
        $verses = '\d+[a-z]*(?:[.\-](?:\d+[a-z]*|[a-z]+))*';
        $span   = '\d+, ' . $verses . '(?: - \d+, ' . $verses . ')?';
        $books  = array_diff(self::BOOKS, ['Salmo'], self::SINGLE_CHAPTER);
        $alt    = [self::class, 'alternation'];

        // `; ` joins segments, and may name a second book: `1 Samuele 3, 9; Giovanni 6, 68c`
        $reading = '(?:' . $alt($books) . ') ' . $span . '(?:; (?:(?:' . $alt($books) . ') )?' . $span . ')*';
        $single  = '(?:' . $alt(self::SINGLE_CHAPTER) . ') ' . $verses;
        $psalm   = 'Salmo \d+[AB]?(?: \(\d+[AB]?\))?(?:, ' . $verses . ')?(?:;\d+ \(\d+\)(?:, ' . $verses . ')?)?';

        // a whole chapter, as the weekday books print the Tobit canticle: `Da Tb 13`
        $chapter = '(?:' . $alt($books) . ') \d+';

        return '/^(?:Cf\. )?(?:' . $reading . '|' . $single . '|' . $psalm . '|' . $chapter . ')$/u';
    }

    /**
     * @return \Generator<string, array{string, string}> path within the corpus => citation
     */
    private static function italianCitations(): \Generator
    {
        $folder = dirname(__DIR__) . '/jsondata/sourcedata/rite/roman/lectionary/*';
        $base   = glob($folder . '/it.json');
        $cei    = glob($folder . '/overrides/it_IT.json');
        self::assertIsArray($base);
        self::assertNotEmpty($cei);
        foreach ([...$base, ...$cei] as $file) {
            $contents = file_get_contents($file);
            self::assertIsString($contents);
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            yield from self::leaves($data, substr($file, strlen(dirname(__DIR__) . '/jsondata/sourcedata/rite/roman/lectionary/')));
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

    public function testEveryItalianCitationHasThePrintedForm(): void
    {
        $pattern  = self::citationPattern();
        $failures = [];
        $checked  = 0;
        foreach (self::italianCitations() as [$where, $citation]) {
            $checked++;
            if (1 !== preg_match($pattern, $citation)) {
                $failures[] = sprintf('%s: "%s"', $where, $citation);
            }
        }

        $this->assertGreaterThan(3000, $checked, 'The Italian citations must actually be checked.');
        $this->assertSame([], $failures, "Italian citations not in the printed form:\n" . implode("\n", $failures));
    }

    /**
     * The pattern must reject each defect the printed-lectionary pass found, or the test above proves nothing.
     */
    public function testThePatternRejectsTheDefectsFoundInTheCorpus(): void
    {
        $pattern = self::citationPattern();
        foreach (
            [
                'Atti 22 3-16',
                'Numberi 6, 22-27',
                'Matteo 5,3',
                'Filemone 1, 9b-10.12-17',
                'Genesi 1, 1-2:2',
                '1 Giovanni 1, 5 – 2, 2',
                '1 Giovanni 3, 22–4, 6',
                'Baruc 3, 9-15.32;4, 4',
                'Esodo 14,15 - 15,1',
                'Salmo 109 (110),1b-e.2.3',
                'Ezekiele 36, 25a.26a',
            ] as $bad
        ) {
            $this->assertSame(0, preg_match($pattern, $bad), "should be rejected: $bad");
        }
        foreach (
            [
                'Cf. Giovanni 14, 18; 16, 22',
                'Baruc 3, 9-15.32 - 4, 4',
                'Giuda 17.20-25',
                'Salmo 41 (42);42 (43)',
                'Salmo 41 (42), 3.5;42 (43), 3.4',
                'Salmo 109 (110), 1b-e.2.3',
                'Salmo 147',
                'Ester 4, 17n.p-r.aa-bb.gg-hh',
                '1 Samuele 3, 9; Giovanni 6, 68c',
            ] as $good
        ) {
            $this->assertSame(1, preg_match($pattern, $good), "should be accepted: $good");
        }
    }
}
