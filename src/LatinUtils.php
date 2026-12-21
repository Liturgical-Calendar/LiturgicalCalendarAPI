<?php

namespace LiturgicalCalendar\Api;

class LatinUtils
{
    public const LATIN_ORDINAL = [
        '',
        'primus',
        'secundus',
        'tertius',
        'quartus',
        'quintus',
        'sextus',
        'septimus',
        'octavus',
        'nonus',
        'decimus',
        'undecimus',
        'duodecimus',
        'decimus tertius',
        'decimus quartus',
        'decimus quintus',
        'decimus sextus',
        'decimus septimus',
        'duodevicesimus',
        'undevicesimus',
        'vigesimus',
        'vigesimus primus',
        'vigesimus secundus',
        'vigesimus tertius',
        'vigesimus quartus',
        'vigesimus quintus',
        'vigesimus sextus',
        'vigesimus septimus',
        'vigesimus octavus',
        'vigesimus nonus',
        'trigesimus',
        'trigesimus primus',
        'trigesimus secundus',
        'trigesimus tertius',
        'trigesimus quartus',
    ];

    public const LATIN_ORDINAL_FEM_GEN = [
        '',
        'primæ',
        'secundæ',
        'tertiæ',
        'quartæ',
        'quintæ',
        'sextæ',
        'septimæ',
        'octavæ',
        'nonæ',
        'decimæ',
        'undecimæ',
        'duodecimæ',
        'decimæ tertiæ',
        'decimæ quartæ',
        'decimæ quintæ',
        'decimæ sextæ',
        'decimæ septimæ',
        'duodevicesimæ',
        'undevicesimæ',
        'vigesimæ',
        'vigesimæ primæ',
        'vigesimæ secundæ',
        'vigesimæ tertiæ',
        'vigesimæ quartæ',
        'vigesimæ quintæ',
        'vigesimæ sextæ',
        'vigesimæ septimæ',
        'vigesimæ octavæ',
        'vigesimæ nonæ',
        'trigesimæ',
        'trigesimæ primæ',
        'trigesimæ secundæ',
        'trigesimæ tertiæ',
        'trigesimæ quartæ',
    ];

    /**
     * A week number as an upper-case Roman numeral, as the Ambrosian books print it ("XII Domenica dopo Pentecoste",
     * "Dominica XII post Pentecosten").
     *
     * @throws \InvalidArgumentException when the number is not between 1 and 40.
     */
    public static function romanNumeral(int $number): string
    {
        if ($number < 1 || $number > 40) {
            throw new \InvalidArgumentException("No week is numbered {$number}.");
        }
        $tens  = ['', 'X', 'XX', 'XXX', 'XL'];
        $units = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX'];
        return $tens[intdiv($number, 10)] . $units[$number % 10];
    }

    public const LATIN_DAYOFTHEWEEK = [
        'Dominica',    //0=Sunday
        'Feria II',    //1=Monday
        'Feria III',   //2=Tuesday
        'Feria IV',    //3=Wednesday
        'Feria V',     //4=Thursday
        'Feria VI',    //5=Friday
        'Sabbato'      //6=Saturday
    ];

    public const LATIN_MONTHS = [
        '',
        'Ianuarius',
        'Februarius',
        'Martius',
        'Aprilis',
        'Maius',
        'Iunius',
        'Iulius',
        'Augustus',
        'September',
        'October',
        'November',
        'December'
    ];

    public const LATIN_MONTHS_ABBR = [
        '',
        'Ian.',
        'Feb.',
        'Mart.',
        'Apr.',
        'Mai.',
        'Iun.',
        'Iul.',
        'Aug.',
        'Sept.',
        'Oct.',
        'Nov.',
        'Dec.'
    ];

    public const LATIN_WEEKDAYS_ABBR = [
        'Dom.',
        'Fer. II',
        'Fer. III',
        'Fer. IV',
        'Fer. V',
        'Fer. VI',
        'Sabb.'
    ];
}
