<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The sanctorale must agree, across every locale, on the number of a numbered book (1 or 2 Corinthians, 1 or 2
 * Peter, ...) wherever its chapter and verse agree.
 *
 * The English, Italian and French files, which #1072 checked against the USCCB and CEI, are the reference. The
 * Latin file had St Agnes's 1 Corinthians 1:26-31 as `II Corinthios`, an impossible reference (2 Corinthians 1
 * ends at verse 24), and four other readings the same way; the Dutch and Croatian files inherited them.
 *
 * A reading compared only when both chapter and verse agree, so that a different reading is not reported as a
 * wrong number, and a citation that drops the number altogether (`Maccabei 7`) counts as a disagreement.
 */
#[CoversNothing]
final class LectionarySanctoraleBookNumberTest extends TestCase
{
    private const array LOCALES = ['it', 'fr', 'la', 'hr', 'nl'];

    private const array FIELDS = ['first_reading', 'second_reading', 'gospel'];

    /** @return array<string, mixed> */
    private static function sanctorale(string $locale): array
    {
        $file     = dirname(__DIR__) . "/jsondata/sourcedata/rite/roman/lectionary/sanctorum/{$locale}.json";
        $contents = file_get_contents($file);
        self::assertIsString($contents, "could not read {$file}");
        /** @var array<string, mixed> $data */
        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        return $data;
    }

    /**
     * A citation's book number, `-` for an unnumbered book, null for no citation. Roman numerals count only
     * when a space follows, so `Iv` (John, in Croatian) or `Ioannem` is not read as `I`.
     */
    private static function bookNumber(mixed $citation): ?string
    {
        if (!is_string($citation) || '' === trim($citation)) {
            return null;
        }
        if (1 !== preg_match('/^\s*(III|II|I|[123])\.?\s+\S/u', $citation, $m)) {
            return '-';
        }
        return ['I' => '1', 'II' => '2', 'III' => '3'][$m[1]] ?? $m[1];
    }

    /** The chapter and first verse of a citation, after its book number. */
    private static function chapterAndVerse(string $citation): string
    {
        $withoutNumber = preg_replace('/^\s*(III|II|I|[123])\.?\s+/u', '', $citation) ?? $citation;
        preg_match_all('/\d+/', $withoutNumber, $m);
        return implode(':', array_slice($m[0], 0, 2));
    }

    public function testEveryLocaleAgreesWithEnglishOnTheBookNumber(): void
    {
        $english = self::sanctorale('en');
        $others  = [];
        foreach (self::LOCALES as $locale) {
            $others[$locale] = self::sanctorale($locale);
        }

        $failures = [];
        $compared = 0;
        foreach ($english as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            foreach (self::FIELDS as $field) {
                $reference = self::bookNumber($entry[$field] ?? null);
                if (null === $reference || '-' === $reference) {
                    continue;
                }
                /** @var string $citation */
                $citation = $entry[$field];
                foreach ($others as $locale => $data) {
                    $other  = $data[$key] ?? null;
                    $theirs = is_array($other) ? ( $other[$field] ?? null ) : null;
                    $number = self::bookNumber($theirs);
                    if (null === $number || !is_string($theirs) || self::chapterAndVerse($theirs) !== self::chapterAndVerse($citation)) {
                        continue;
                    }
                    $compared++;
                    if ($number !== $reference) {
                        $failures[] = sprintf('%s.%s: en "%s", %s "%s"', $key, $field, $citation, $locale, $theirs);
                    }
                }
            }
        }

        $this->assertGreaterThan(100, $compared, 'Numbered-book citations must actually be compared.');
        $this->assertSame([], $failures, "Sanctorale citations that disagree with English on the book number:\n" . implode("\n", $failures));
    }
}
