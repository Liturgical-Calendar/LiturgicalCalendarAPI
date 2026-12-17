<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every English citation in the rite-level lectionary has one form.
 *
 * The `en` fields left empty were filled from the `it` corpus and checked against the *Ordo lectionum Missae* (1981),
 * so their verses and the shape of each citation follow the existing `en` corpus. That corpus held variants a
 * reader has to guess at: `Genesis 1:1,26-31a` beside `Genesis 1:1, 26-31a`, `1 John 3:22 – 4:6` and
 * `Acts 7:51—8:1a` beside `John 6:63c-7:1`, `Psalm 122: 1-2`, and two outright errors, `Matthew 5,3` (Italian
 * punctuation) and `2 Timothy 1:13-14, 2:1-3` (a comma where a new chapter needs `; `). Each is well-formed JSON and
 * a valid string for the schema.
 *
 * The form is: an optional `Cf. `, a book, then `chapter:verses`, with `chapter:verse-chapter:verse` for a span
 * across chapters and `; ` between segments, which may name another book. Verses are separated by `, `, or by
 * ` and ` as the USCCB prints its psalm verses (`Psalm 16:1-2a and 5, 7-8`). A book of one chapter takes verses
 * only (`Jude 17, 20b-25`). A psalm is `Psalm` with its bare Hebrew number (that numbering is
 * `lint:lectionary-psalms`'s concern; this test checks only the shape); a second psalm may repeat the word
 * (`Psalm 42:2, 3; Psalm 43:3, 4`). The Greek additions to Esther are cited by letter, as the NABRE numbers them
 * (`Esther C:12, 14-16, 23-25`). A whole chapter is cited by its number alone. `|` separates alternatives, each of
 * which must have the form.
 */
#[CoversNothing]
final class LectionaryEnglishCitationFormTest extends TestCase
{
    private const BOOKS = [
        'Genesis',
        'Exodus',
        'Leviticus',
        'Numbers',
        'Deuteronomy',
        'Joshua',
        'Judges',
        'Ruth',
        '1 Samuel',
        '2 Samuel',
        '1 Kings',
        '2 Kings',
        '1 Chronicles',
        '2 Chronicles',
        'Ezra',
        'Nehemiah',
        'Tobit',
        'Judith',
        'Esther',
        '1 Maccabees',
        '2 Maccabees',
        'Job',
        'Psalm',
        'Proverbs',
        'Ecclesiastes',
        'Song of Songs',
        'Wisdom',
        'Sirach',
        'Isaiah',
        'Jeremiah',
        'Lamentations',
        'Baruch',
        'Ezekiel',
        'Daniel',
        'Hosea',
        'Joel',
        'Amos',
        'Obadiah',
        'Jonah',
        'Micah',
        'Nahum',
        'Habakkuk',
        'Zephaniah',
        'Haggai',
        'Zechariah',
        'Malachi',
        'Matthew',
        'Mark',
        'Luke',
        'John',
        'Acts',
        'Romans',
        '1 Corinthians',
        '2 Corinthians',
        'Galatians',
        'Ephesians',
        'Philippians',
        'Colossians',
        '1 Thessalonians',
        '2 Thessalonians',
        '1 Timothy',
        '2 Timothy',
        'Titus',
        'Philemon',
        'Hebrews',
        'James',
        '1 Peter',
        '2 Peter',
        '1 John',
        '2 John',
        '3 John',
        'Jude',
        'Revelation',
    ];

    private const SINGLE_CHAPTER = ['Obadiah', 'Philemon', '2 John', '3 John', 'Jude'];

    /** @param array<string> $names */
    private static function alternation(array $names): string
    {
        // longest first, so that `1 John` is not read as `John` and `John` not cut short
        usort($names, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $quoted = [];
        foreach ($names as $name) {
            $quoted[] = preg_quote($name, '/');
        }
        return implode('|', $quoted);
    }

    private static function citationPattern(): string
    {
        $verses = '\d+[a-z]*(?:(?:-|, | and )(?:\d+[a-z]*|[a-z]+))*';
        $span   = '\d+:' . $verses . '(?:-\d+:' . $verses . ')?';
        $books  = self::alternation(array_diff(self::BOOKS, ['Psalm'], self::SINGLE_CHAPTER));

        // `; ` joins segments, and may name a second book: `1 Samuel 3:9; John 6:68c`
        $reading = '(?:' . $books . ') ' . $span . '(?:; (?:(?:' . $books . ') )?' . $span . ')*';
        $single  = '(?:' . self::alternation(self::SINGLE_CHAPTER) . ') ' . $verses;
        $psalm   = 'Psalm \d+(?::' . $verses . ')?(?:; (?:Psalm )?\d+(?::' . $verses . ')?)?';
        $esther  = 'Esther [A-F]:' . $verses;
        $chapter = '(?:' . $books . ') \d+';

        return '/^(?:Cf\. )?(?:' . $reading . '|' . $single . '|' . $psalm . '|' . $esther . '|' . $chapter . ')$/u';
    }

    /**
     * @return \Generator<string, array{string, string}> path within the corpus => citation
     */
    private static function englishCitations(): \Generator
    {
        $folder = dirname(__DIR__) . '/jsondata/sourcedata/rite/roman/lectionary/';
        $base   = glob($folder . '*/en.json');
        $us     = glob($folder . '*/overrides/en_US.json');
        self::assertIsArray($base);
        self::assertNotEmpty($us);
        foreach ([...$base, ...$us] as $file) {
            $contents = file_get_contents($file);
            self::assertIsString($contents);
            $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($data);
            yield from self::leaves($data, substr($file, strlen($folder)));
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

    public function testEveryEnglishCitationHasOneForm(): void
    {
        $pattern  = self::citationPattern();
        $failures = [];
        $checked  = 0;
        foreach (self::englishCitations() as [$where, $citation]) {
            $checked++;
            if (1 !== preg_match($pattern, $citation)) {
                $failures[] = sprintf('%s: "%s"', $where, $citation);
            }
        }

        $this->assertGreaterThan(4000, $checked, 'The English citations must actually be checked.');
        $this->assertSame([], $failures, "English citations not in the corpus form:\n" . implode("\n", $failures));
    }

    /**
     * The pattern must reject each variant found in the corpus, or the test above proves nothing.
     */
    public function testThePatternRejectsTheVariantsFoundInTheCorpus(): void
    {
        $pattern = self::citationPattern();
        foreach (
            [
                'Genesis 1:1,26-31a',
                'Baruch 3:9-15,32;4:4',
                '1 John 3:22 – 4:6',
                'Acts 7:51—8:1a',
                'Psalm 122: 1-2, 3-4',
                'Matthew 5,3',
                '2 Timothy 1:13-14, 2:1-3',
                'Luca 4, 18',
                'Psalm 23 (22):1-3',
                'Jude 1:17',
            ] as $bad
        ) {
            $this->assertSame(0, preg_match($pattern, $bad), "should be rejected: $bad");
        }
        foreach (
            [
                'Genesis 1:1, 26-31a',
                'Baruch 3:9-15, 32; 4:4',
                '1 John 3:22-4:6',
                'Cf. John 6:63c, 68c',
                'Psalm 42:3, 5; 43:3, 4',
                'Psalm 42:2, 3; Psalm 43:3, 4',
                'Psalm 16:1-2a and 5, 7-8, 9-10, 11',
                'Psalm 110:1b-e, 2, 3',
                'Psalm 147',
                'Esther C:12, 14-16, 23-25',
                'Jude 17, 20b-25',
                '1 Samuel 3:9; John 6:68c',
                'Song of Songs 2:8-14',
            ] as $good
        ) {
            $this->assertSame(1, preg_match($pattern, $good), "should be accepted: $good");
        }
    }
}
