<?php

namespace LiturgicalCalendar\Tests;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use LiturgicalCalendar\Api\LocaleDateFormatter;
use LiturgicalCalendar\Api\LatinUtils;
use IntlDateFormatter;

/**
 * Unit tests for the LocaleDateFormatter utility class.
 *
 * Tests formatLocalizedDate() and the formatter getters and setters
 * for representative locales (Latin, English, Italian, French, German).
 */
class LocaleDateFormatterTest extends TestCase
{
    /**
     * Reset gettext to a "no translations bound" baseline before each test: handlers tested earlier in the process
     * leave a catalogue bound, and a test here must not depend on it.
     */
    protected function setUp(): void
    {
        parent::setUp();
        \setlocale(LC_ALL, 'C');
        \textdomain('messages');
    }

    /* ========================= formatLocalizedDate Tests ========================= */

    /**
     * Test formatLocalizedDate for Latin locale.
     *
     * Latin format should be: "j + LATIN_MONTHS[n]" (e.g., "25 December" → "25 December")
     */
    public function testFormatLocalizedDateLatin(): void
    {
        $formatter = new LocaleDateFormatter('la');

        $date     = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result   = $formatter->formatLocalizedDate($date);
        $expected = '25 ' . LatinUtils::LATIN_MONTHS[12];

        $this->assertSame($expected, $result, 'Latin date should use LATIN_MONTHS array');
        $this->assertSame('25 December', $result);
    }

    /**
     * Test formatLocalizedDate for Latin with region code (la_VA).
     */
    public function testFormatLocalizedDateLatinWithRegion(): void
    {
        $formatter = new LocaleDateFormatter('la_VA');

        $date     = new \LiturgicalCalendar\Api\DateTime('2024-01-06', new \DateTimeZone('UTC'));
        $result   = $formatter->formatLocalizedDate($date);
        $expected = '6 ' . LatinUtils::LATIN_MONTHS[1];

        $this->assertSame($expected, $result);
        $this->assertSame('6 Ianuarius', $result);
    }

    /**
     * Test formatLocalizedDate for English locale.
     *
     * English format should be: "F jS" (e.g., "December 25th")
     */
    public function testFormatLocalizedDateEnglish(): void
    {
        $formatter = new LocaleDateFormatter('en');

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        $this->assertSame('December 25th', $result);
    }

    /**
     * Test formatLocalizedDate for English with region code (en_US).
     */
    public function testFormatLocalizedDateEnglishUS(): void
    {
        $formatter = new LocaleDateFormatter('en_US');

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-01-01', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        $this->assertSame('January 1st', $result);
    }

    /**
     * Test formatLocalizedDate for Italian locale (uses IntlDateFormatter).
     */
    public function testFormatLocalizedDateItalian(): void
    {
        $formatter = new LocaleDateFormatter('it_IT');

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        // Italian format from IntlDateFormatter with 'd MMMM' pattern
        $this->assertSame('25 dicembre', $result);
    }

    /**
     * Test formatLocalizedDate for French locale (uses IntlDateFormatter).
     */
    public function testFormatLocalizedDateFrench(): void
    {
        $formatter = new LocaleDateFormatter('fr_FR');

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        // French format from IntlDateFormatter with 'd MMMM' pattern
        $this->assertSame('25 décembre', $result);
    }

    /**
     * Test formatLocalizedDate for German locale (uses IntlDateFormatter).
     */
    public function testFormatLocalizedDateGerman(): void
    {
        $formatter = new LocaleDateFormatter('de_DE');

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        // German format from IntlDateFormatter with 'd MMMM' pattern
        $this->assertSame('25 Dezember', $result);
    }

    /**
     * Test formatLocalizedDate with various dates across different months.
     */
    #[DataProvider('dateProvider')]
    public function testFormatLocalizedDateVariousDates(
        string $locale,
        string $dateString,
        string $expectedPattern
    ): void {
        $formatter = new LocaleDateFormatter($locale);

        $date   = new \LiturgicalCalendar\Api\DateTime($dateString, new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        $this->assertMatchesRegularExpression($expectedPattern, $result);
    }

    /**
     * Data provider for various date formatting tests.
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function dateProvider(): array
    {
        return [
            'Latin January'            => ['la', '2024-01-15', '/^15 Ianuarius$/'],
            'Latin March'              => ['la', '2024-03-19', '/^19 Martius$/'],
            'English March'            => ['en', '2024-03-03', '/^March 3rd$/'],
            'English with ordinal 1st' => ['en', '2024-05-01', '/^May 1st$/'],
            'English with ordinal 2nd' => ['en', '2024-06-02', '/^June 2nd$/'],
            'Italian June'             => ['it', '2024-06-24', '/^24 giugno$/'],
        ];
    }

    /* ========================= IntlDateFormatter Fallback Tests ========================= */

    /**
     * Test formatLocalizedDate fallback when IntlDateFormatter::format() returns false.
     *
     * When the formatter fails, formatLocalizedDate should fall back to 'j/n' format.
     */
    public function testFormatLocalizedDateFormatterFallback(): void
    {
        $formatter = new LocaleDateFormatter('it_IT');

        // Inject a stub formatter that returns false
        $mockFormatter = $this->createStub(IntlDateFormatter::class);
        $mockFormatter->method('format')->willReturn(false);
        $formatter->setDayAndMonthFormatter($mockFormatter);

        $date   = new \LiturgicalCalendar\Api\DateTime('2024-12-25', new \DateTimeZone('UTC'));
        $result = $formatter->formatLocalizedDate($date);

        // Should fall back to 'j/n' format
        $this->assertSame('25/12', $result);
    }

    /* ========================= Getter/Setter Tests ========================= */

    /**
     * Test getLocale returns the correct locale.
     */
    public function testGetLocale(): void
    {
        $formatter = new LocaleDateFormatter('en_US');
        $this->assertSame('en_US', $formatter->getLocale());
    }

    /**
     * Test getPrimaryLanguage returns the correct primary language.
     */
    public function testGetPrimaryLanguage(): void
    {
        $formatter = new LocaleDateFormatter('en_US');
        $this->assertSame('en', $formatter->getPrimaryLanguage());

        $formatterSimple = new LocaleDateFormatter('la');
        $this->assertSame('la', $formatterSimple->getPrimaryLanguage());
    }

    /**
     * Test getDayAndMonthFormatter returns the formatter.
     */
    public function testGetDayAndMonthFormatter(): void
    {
        $formatter = new LocaleDateFormatter('en_US');
        $this->assertInstanceOf(IntlDateFormatter::class, $formatter->getDayAndMonthFormatter());
    }

    /**
     * Test getDayOfTheWeekFormatter returns the formatter.
     */
    public function testGetDayOfTheWeekFormatter(): void
    {
        $formatter = new LocaleDateFormatter('en_US');
        $this->assertInstanceOf(IntlDateFormatter::class, $formatter->getDayOfTheWeekFormatter());
    }

    /**
     * Test setDayAndMonthFormatter returns $this for fluent interface.
     */
    public function testSetDayAndMonthFormatterReturnsSelf(): void
    {
        $formatter     = new LocaleDateFormatter('en_US');
        $mockFormatter = $this->createStub(IntlDateFormatter::class);

        $result = $formatter->setDayAndMonthFormatter($mockFormatter);

        $this->assertSame($formatter, $result);
    }

    /**
     * Test setDayOfTheWeekFormatter returns $this for fluent interface.
     */
    public function testSetDayOfTheWeekFormatterReturnsSelf(): void
    {
        $formatter     = new LocaleDateFormatter('en_US');
        $mockFormatter = $this->createStub(IntlDateFormatter::class);

        $result = $formatter->setDayOfTheWeekFormatter($mockFormatter);

        $this->assertSame($formatter, $result);
    }

    /* ========================= formatLocalizedFullDate Tests ========================= */

    public function testFormatLocalizedFullDateEnglish(): void
    {
        $date = new \LiturgicalCalendar\Api\DateTime('2000-06-22', new \DateTimeZone('UTC'));
        $this->assertSame('June 22, 2000', ( new LocaleDateFormatter('en') )->formatLocalizedFullDate($date));
    }

    public function testFormatLocalizedFullDateLatin(): void
    {
        $date = new \LiturgicalCalendar\Api\DateTime('2000-06-22', new \DateTimeZone('UTC'));
        $this->assertSame('22 ' . LatinUtils::LATIN_MONTHS[6] . ' 2000', ( new LocaleDateFormatter('la') )->formatLocalizedFullDate($date));
    }

    public function testFormatLocalizedFullDateItalian(): void
    {
        $date = new \LiturgicalCalendar\Api\DateTime('2000-06-22', new \DateTimeZone('UTC'));
        $this->assertSame('22 giugno 2000', ( new LocaleDateFormatter('it_IT') )->formatLocalizedFullDate($date));
    }
}
