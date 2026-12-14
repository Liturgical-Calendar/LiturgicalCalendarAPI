<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Christmas weekdays read the First Letter of John in course, and every locale reads the same passage.
 *
 * `feriale_tempus_nativitatis/en.json` once held the readings of the Monday after Epiphany at 5 January
 * (`1 John 3:22-24; 4:1-6`, `Matthew 4:12-17, 23-25`) while 4 January was empty (#979). The schema accepts
 * any well-formed string and `LectionaryCorpusTest` compares key sets, so nothing noticed. Two properties of
 * the Ordo Lectionum Missae (1981, nn. 204-217) would have:
 *
 * - **The course is continuous.** From 29 December to 5 January, and again from 7 to 12 January after
 *   Epiphany, each day's first reading starts at the verse after the previous day's ends. The two series are
 *   checked separately: 6 and 7 January before Epiphany (1 John 5) sit outside both.
 * - **The locales agree.** A day's first reading starts at the same chapter and verse in every locale that
 *   fills it. Verse divisions within 1 John do not differ between the Vulgate and the Hebrew-numbered Bibles.
 *
 * An empty entry breaks the chain (the next day is compared with nothing), so a missing day is #712's
 * business, not this test's; the cross-locale check still covers the day after it. A filled entry this test
 * cannot read fails it, rather than being skipped: a skipped `3:22-24; 4:1-6` is how a first draft of this
 * test passed on the data it was written to catch.
 */
#[CoversNothing]
final class LectionaryChristmasWeekdaysTest extends TestCase
{
    private const string FOLDER = 'jsondata/sourcedata/rite/roman/lectionary/feriale_tempus_nativitatis';

    /**
     * How each locale names 1 John, after the `1`/`I`. Only these are stripped: a reading from any other book,
     * `1 Peter 3:7-10` say, must not pass as `1 John 3:7-10` because its chapter and verse happen to fit.
     * `Ioannem` is how `la` and `nl` write it today; `Ioannis` is the form #1119 uses in the sanctorale.
     */
    private const string FIRST_JOHN = '/^(?:I|1)\.?\s+(?:John|Giovanni|Jean|Ioannem|Ioannis|Iv|Johannes)\s+/u';

    /** @var array<string, list<string>> each series of keys, in calendar order */
    private const array SERIES = [
        'before Epiphany'            => [
            'ChristmasWeekdayDec29',
            'ChristmasWeekdayDec30',
            'ChristmasWeekdayDec31',
            'ChristmasWeekdayJan2',
            'ChristmasWeekdayJan3',
            'ChristmasWeekdayJan4',
            'ChristmasWeekdayJan5',
        ],
        'after Epiphany, by date'    => [
            'DayAfterEpiphanyJan7',
            'DayAfterEpiphanyJan8',
            'DayAfterEpiphanyJan9',
            'DayAfterEpiphanyJan10',
            'DayAfterEpiphanyJan11',
            'DayAfterEpiphanyJan12',
        ],
        'after Epiphany, by weekday' => [
            'DayAfterEpiphanyMonday',
            'DayAfterEpiphanyTuesday',
            'DayAfterEpiphanyWednesday',
            'DayAfterEpiphanyThursday',
            'DayAfterEpiphanyFriday',
            'DayAfterEpiphanySaturday',
        ],
    ];

    /** @return array<string, array<string, string>> locale => event_key => first_reading */
    private static function firstReadings(): array
    {
        $dir = dirname(__DIR__) . '/' . self::FOLDER;
        $out = [];
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) {
                continue;
            }
            $locale = basename($file, '.json');
            foreach ($data as $key => $entry) {
                if (is_array($entry) && isset($entry['first_reading']) && is_string($entry['first_reading'])) {
                    $out[$locale][(string) $key] = $entry['first_reading'];
                }
            }
        }
        ksort($out);
        return $out;
    }

    /**
     * Start and end of a 1 John citation in any locale's style: `1 John 2:29-3:6`, `1 Giovanni 3, 22–4, 6`,
     * `1 Iv 3,7-10`. Verse letters are dropped. Null for an empty value or one this cannot read, which
     * includes a citation of any book other than 1 John.
     *
     * @return array{start: array{int, int}, end: array{int, int}}|null
     */
    private static function span(string $citation): ?array
    {
        $citation = trim($citation);
        if ('' === $citation) {
            return null;
        }
        $rest = preg_replace(self::FIRST_JOHN, '', $citation);
        if (null === $rest || $rest === $citation) {
            return null;
        }
        // Once 1 John's name is gone, the only letters left may be verse letters: a run of up to four, right after
        // its verse number (`68c`, `11ab`, `16bcde`). Any other letter belongs to a book name, `Luke`, `1 peter` or
        // `1peter`, and refuses the citation. This is checked before the spaces go, or `1 peter 1:1-5` would close up
        // into chapter 11.
        if (1 === preg_match('/\p{L}/u', preg_replace('/(?<=\d)[a-h]{1,4}(?!\p{L})/u', '', $rest) ?? 'x')) {
            return null;
        }
        $rest = preg_replace('/(\d)[a-z]+/', '$1', str_replace([':', ' ', '–', '—'], [',', '', '-', '-'], $rest)) ?? '';
        // `3:22-24; 4:1-6`: the reading starts where the first part starts and ends where the last part ends.
        // Every part must read as chapter and verse, so `1 John 3:11-15; 1 Peter 1:1-5; 3:16-21` is refused.
        $start = null;
        $end   = null;
        foreach (explode(';', $rest) as $part) {
            $segment = self::segment($part, null === $end ? null : $end[0]);
            if (null === $segment) {
                return null;
            }
            $start ??= $segment['start'];
            $end     = $segment['end'];
        }
        return null === $start || null === $end ? null : ['start' => $start, 'end' => $end];
    }

    /**
     * One `;`-separated part: `2,29-3,6`, `3,7-10`, `4,1-6`, or a bare `5-8` continuing chapter $chapter.
     *
     * @return array{start: array{int, int}, end: array{int, int}}|null
     */
    private static function segment(string $part, ?int $chapter): ?array
    {
        $bounds = explode('-', $part, 2);
        if (1 === preg_match('/^(\d+),(\d+)$/', $bounds[0], $s)) {
            $start = [(int) $s[1], (int) $s[2]];
        } elseif (null !== $chapter && 1 === preg_match('/^(\d+)$/', $bounds[0], $s)) {
            $start = [$chapter, (int) $s[1]];
        } else {
            return null;
        }
        if (!isset($bounds[1])) {
            return ['start' => $start, 'end' => $start];
        }
        if (1 === preg_match('/^(\d+),(\d+)$/', $bounds[1], $e)) {
            return ['start' => $start, 'end' => [(int) $e[1], (int) $e[2]]];
        }
        if (1 === preg_match('/^(\d+)$/', $bounds[1], $e)) {
            return ['start' => $start, 'end' => [$start[0], (int) $e[1]]];
        }
        return null;
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        $out = [];
        foreach (array_keys(self::firstReadings()) as $locale) {
            $out[$locale] = [$locale];
        }
        return $out;
    }

    #[DataProvider('locales')]
    public function testEachSeriesReadsFirstJohnInCourse(string $locale): void
    {
        $readings = self::firstReadings()[$locale];
        $breaks   = [];
        $checked  = 0;

        foreach (self::SERIES as $series => $keys) {
            $previous = null;
            foreach ($keys as $key) {
                $span = self::span($readings[$key] ?? '');
                if (null === $span && '' !== trim($readings[$key] ?? '')) {
                    $breaks[] = "{$key} ({$series}): cannot read \"{$readings[$key]}\" as a citation of 1 John";
                }
                if (null !== $span && null !== $previous) {
                    // The verse after the previous day's last, or the first verse of the next chapter.
                    $next = [$previous['span']['end'][0], $previous['span']['end'][1] + 1];
                    if ($span['start'] !== $next && $span['start'] !== [$previous['span']['end'][0] + 1, 1]) {
                        $breaks[] = sprintf(
                            '%s (%s): %s follows %s (%s)',
                            $key,
                            $series,
                            $readings[$key],
                            $previous['key'],
                            $readings[$previous['key']]
                        );
                    }
                    ++$checked;
                }
                $previous = null === $span ? null : ['key' => $key, 'span' => $span];
            }
        }

        $this->assertSame([], $breaks, "{$locale}: the 1 John course breaks at:\n" . implode("\n", $breaks));
        if (0 === $checked) {
            $this->markTestSkipped("{$locale} fills no two consecutive days of either series.");
        }
    }

    public function testEveryLocaleStartsEachDayAtTheSameVerse(): void
    {
        $all       = self::firstReadings();
        $conflicts = [];
        $compared  = 0;

        foreach (self::SERIES as $keys) {
            foreach ($keys as $key) {
                $starts = [];
                foreach ($all as $locale => $readings) {
                    $span = self::span($readings[$key] ?? '');
                    if (null !== $span) {
                        $starts[$locale] = implode(':', $span['start']);
                    }
                }
                if (count(array_unique($starts)) > 1) {
                    $conflicts[] = $key . ': ' . implode(', ', array_map(
                        static fn (string $l, string $s): string => "{$l} {$s}",
                        array_keys($starts),
                        $starts
                    ));
                }
                $compared += count($starts) > 1 ? 1 : 0;
            }
        }

        $this->assertSame([], $conflicts, "Locales disagree on where the day's reading starts:\n" . implode("\n", $conflicts));
        $this->assertGreaterThan(10, $compared, 'Too few days are filled in two or more locales for this test to mean anything.');
    }

    /**
     * The reader the two tests above depend on: it must read every locale's style, and refuse a citation that
     * reads another book anywhere in it, or both tests would accept that reading.
     */
    public function testTheCitationReaderRefusesAnyOtherBook(): void
    {
        $this->assertSame(['start' => [3, 22], 'end' => [4, 6]], self::span('1 John 3:22-24; 4:1-6'));
        $this->assertSame(['start' => [3, 22], 'end' => [4, 6]], self::span('1 Giovanni 3, 22 - 4, 6'));
        $this->assertSame(['start' => [2, 29], 'end' => [3, 6]], self::span('1 Iv 2,29-3,6'));
        $this->assertSame(['start' => [5, 5], 'end' => [5, 13]], self::span('I Ioannem 5, 5-13'));
        // Verse letters are a run after the verse number, not a book name.
        $this->assertSame(['start' => [3, 11], 'end' => [3, 21]], self::span('1 John 3:11ab-21'));
        $this->assertSame(['start' => [3, 11], 'end' => [4, 6]], self::span('1 John 3:11bcde-24; 4:1-6'));
        foreach (['1 Peter 3:7-10', '1 John 3:11-15; 1peter 1:1-5', '1 John 3:11-15; 1 Peter 1:1-5; 3:16-21', '1 John 3:11-15; Luke 1:1-5', '1 John 3:11-15; luke 1:1-5; 3:16-21', '1 John 3:11-15; 1 peter 1:1-5; 3:16-21', ''] as $other) {
            $this->assertNull(self::span($other), "should be refused: {$other}");
        }
    }
}
