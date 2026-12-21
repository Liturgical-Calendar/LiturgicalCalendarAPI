<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests;

use LiturgicalCalendar\Api\LatinUtils;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Ambrosian day names print week numbers as upper-case Roman numerals ("XII Domenica dopo Pentecoste").
 */
#[CoversMethod(LatinUtils::class, 'romanNumeral')]
final class LatinUtilsRomanNumeralTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function numerals(): array
    {
        return [
            'number 1'  => [1, 'I'],
            'number 4'  => [4, 'IV'],
            'number 9'  => [9, 'IX'],
            'number 14' => [14, 'XIV'],
            'number 19' => [19, 'XIX'],
            'number 34' => [34, 'XXXIV'],
            'number 40' => [40, 'XL'],
        ];
    }

    #[DataProvider('numerals')]
    public function testItSpellsTheNumberInRomanNumerals(int $number, string $expected): void
    {
        self::assertSame($expected, LatinUtils::romanNumeral($number));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function outOfRange(): array
    {
        return ['zero' => [0], 'forty-one' => [41], 'negative' => [-3]];
    }

    #[DataProvider('outOfRange')]
    public function testItRefusesNumbersNoWeekCanHave(int $number): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LatinUtils::romanNumeral($number);
    }
}
