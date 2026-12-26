<?php

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Utilities;
use LiturgicalCalendar\Api\WeekdayNameBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The weekday names of the liturgical seasons (#1260), built with no catalogue bound: English reads the patterns as
 * written, the other languages build their names from ICU's weekdays and ordinals.
 */
final class WeekdayNameBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \setlocale(LC_ALL, 'C');
        \textdomain('messages');
    }

    /**
     * @return array<string, array{string, list<int>, string}>
     */
    public static function englishNames(): array
    {
        return [
            'Advent'              => ['adventWeekday', [1, 1], 'Monday of the First Week of Advent'],
            'Lent'                => ['lentWeekday', [4, 5], 'Friday of the Fourth Week of Lent'],
            'Easter'              => ['easterWeekday', [2, 2], 'Tuesday of the Second Week of Easter'],
            'Ordinary Time'       => ['ordinaryTimeWeekday', [23, 3], 'Wednesday of the Twenty-Third Week in Ordinary Time'],
            'after Ash Wednesday' => ['afterAshWednesday', [4], 'Thursday after Ash Wednesday'],
            'Octave of Christmas' => ['christmasOctaveDay', [5], 'Fifth Day within the Octave of the Nativity of the Lord'],
        ];
    }

    /**
     * @param list<int> $args
     */
    #[DataProvider('englishNames')]
    public function testEnglishFollowsTheMissal(string $method, array $args, string $expected): void
    {
        $en = new WeekdayNameBuilder('en_US');
        self::assertSame($expected, $en->$method(...$args));
    }

    public function testEnglishChristmasWeekday(): void
    {
        // 3 January 2025 is a Friday
        $date = new DateTime('2025-01-03', new \DateTimeZone('UTC'));
        self::assertSame('Friday - Christmas Weekday', ( new WeekdayNameBuilder('en_US') )->christmasWeekday($date));
    }

    public function testLatinKeepsItsOwnForms(): void
    {
        $la = new WeekdayNameBuilder('la');
        self::assertSame('Feria II', $la->weekdayName(1));
        self::assertSame('primæ', $la->ordinal(1));
        self::assertSame('secundus', $la->ordinal(2, false));
        self::assertSame('Feria VI temporis Nativitatis', $la->christmasWeekday(new DateTime('2025-01-03', new \DateTimeZone('UTC'))));
    }

    public function testWeekdaysAndOrdinalsStayLowerCaseUntilTheNameIsBuilt(): void
    {
        self::assertSame('štvrtok', ( new WeekdayNameBuilder('sk_SK') )->weekdayName(4));
        self::assertSame('prima', ( new WeekdayNameBuilder('it_IT') )->ordinal(1));
        self::assertSame('première', ( new WeekdayNameBuilder('fr_FR') )->ordinal(1));
        self::assertSame('primo', ( new WeekdayNameBuilder('it_IT') )->ordinal(1, false));
        // Spanish has no plain %spellout-ordinal rule: it takes the feminine one, never the cardinal "dos"
        self::assertSame('segunda', ( new WeekdayNameBuilder('es_ES') )->ordinal(2));
    }

    public function testFallsBackToANumericOrdinalWhenIcuLacksTheRuleset(): void
    {
        // ICU has no %spellout-ordinal ruleset for these languages: the default cardinal ruleset would give "two"
        self::assertSame('2.', ( new WeekdayNameBuilder('lb') )->ordinal(2));
        self::assertSame('2.', ( new WeekdayNameBuilder('chr') )->ordinal(2));
    }

    public function testCapitalizesAnAccentedFirstLetter(): void
    {
        self::assertSame('Štvrtok', Utilities::ucfirst('štvrtok'));
        self::assertSame('Środa', Utilities::ucfirst('środa'));
        // A name whose pattern is not translated yet keeps the old form, with the weekday capitalized the multibyte way
        self::assertStringStartsWith('Štvrtok ', ( new WeekdayNameBuilder('sk_SK') )->afterAshWednesday(4));
    }

    public function testTitleCaseCapitalizesEachPartOfAHyphenatedOrdinal(): void
    {
        self::assertSame('Twenty-Third', WeekdayNameBuilder::titleCase('twenty-third'));
        self::assertSame('Vigésima Tercera', WeekdayNameBuilder::titleCase('vigésima tercera'));
        self::assertSame('1.', WeekdayNameBuilder::titleCase('1.'));
    }
}
