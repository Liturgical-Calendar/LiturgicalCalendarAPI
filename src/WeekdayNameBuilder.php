<?php

namespace LiturgicalCalendar\Api;

use LiturgicalCalendar\Api\Enum\LitLocale;

/**
 * Builds the names of the weekdays of the liturgical seasons (#1260).
 *
 * CalendarHandler and FerialEventNameGenerator both build these names, so they share this class and cannot drift apart.
 *
 * Each name is one translatable pattern with numbered placeholders, so that every language can order the weekday and the
 * week as its liturgical books do ("advent első hetének …", "Pondelok 1. adventného týždňa"). A week pattern receives:
 *
 * - `%1$s`: the weekday, as the language's calendar writes it ("lunedì", "Monday"); for Latin "Feria II";
 * - `%2$s`: the ordinal of the week in lower case ("prima", "first", "1.");
 * - `%3$s`: the same ordinal with each word capitalized ("Prima", "First", "Twenty-Third").
 *
 * Only the first letter of the whole name is then capitalized, so a lower-case weekday or ordinal stays lower case in the
 * middle of a name. The capitalization is multibyte-safe ("štvrtok" → "Štvrtok").
 *
 * gettext is process-global: the caller must have bound the catalogue of this builder's language before calling it.
 */
final class WeekdayNameBuilder
{
    /**
     * The following schemas for ordinal spellouts have been taken from
     * https://www.saxonica.com/html/documentation12/localization/ICU-numbers-and-dates/ICU-numbering.html
     *
     * verbose forms supported by certain languages
     *   - such as "one hundred and two" of British English
     *   - as opposed to the shorter "one hundred two" of US English
     *   should not be necessary in this project,
     *   as the weeks of the liturgical calendar don't get that far
     *   so we will only consider the basic ordinal form, not the verbose form
     *
     * plural forms supported by certain languages
     *   - such as "los primeros hombres", "las primeras mujeres" in Spanish
     *   also should not be necessary, since we refer to single weeks or days
     *   so again in these cases we can stick with the singular masculine / feminine forms
     */

    /**
     * Languages that use spellout-ordinal, without masculine or feminine forms. English spells the ordinal out as the
     * Roman Missal does ("Monday of the First Week of Lent").
     */
    public const GENERIC_SPELLOUT_ORDINAL = [
        'af', //Afrikaans
        'am', //Amharic
        'as', //Assamese
        'az', //Azerbaijani
        'bn', //Bengali
        'bo', //Tibetan
        'chr', //Cherokee,
        'de', //German : has also spellout-ordinal-n, spellout-ordinal-r, spellout-ordinal-s
              //        these seem to affect the article "the" preceding the ordinal,
              //        making it masculine, feminine, or neuter (or plural)
              //        but which is which between n-r-s? I believe r = masc, n = plural, s = neut?
              //        perhaps depends also on case: genitive, dative, etc.
        'dsb', //Lower Sorbian
        'dz', //Dzongha
        'en', //English
        'ee', //Ewe
        'fi', //Finnish : also supports a myriad of other forms, too complicated to handle!
        'fil', //Filipino
        'gl', //Gallegan
        'gu', //Gujarati
        'ha', //Hausa
        'haw', //Hawaiian
        'hsb', //Upper Sorbian
        'hu', //Hungarian
        'id', //Indonesian
        'ig', //Igbo
        'ja', //Japanese
        'kk', //Kazakh
        'km', //Khmer
        'kn', //Kannada
        'kok', //Konkani
        'jy', //Kirghiz
        'lb', //Luxembourgish
        'lkt', //Lakota
        'ln', //Lingala
        'lo', //Lao
        'ml', //Malayalam
        'mn', //Mongolian
        'mr', //Marathi
        'ms', //Malay
        'my', //Burmese
        'ne', //Nepali
        'nl', //Dutch
        'om', //Oromo
        'or', //Oriva
        'pa', //Panjabi
        'ps', //Pushto
        'si', //Sinhalese
        'smn', //Inari Sami
        'sr', //Serbian
        'sw', //Swahili
        'ta', //Tamil
        'te', //Telugu
        'th', //Thai
        'to', //Tonga
        'tr', //Turkish
        'ug', //Uighur
        'ur', //Urdu
        'uz', //Uzbek
        'vi', //Vietnamese
        'wae', //Walser
        'yi', //Yiddish
        'yo', //Yoruba
        'zh', //Chinese
        'zu'  //Zulu
    ];

    /**
     * Languages that use spellout-ordinal-masculine and spellout-ordinal-feminine.
     */
    public const MASC_FEM_SPELLOUT_ORDINAL = [
        'ar', //Arabic
        'ca', //Catalan
        'es', //Spanish : also supports plural forms, as well as a masculine adjective form (? spellout-ordinal-masculine-adjective)
        'fr', //French
        'he', //Hebrew
        'hi', //Hindi
        'it', //Italian
        'pt'  //Portuguese
    ];

    /**
     * Languages that use spellout-ordinal-masculine, spellout-ordinal-feminine and spellout-ordinal-neuter.
     */
    public const MASC_FEM_NEUT_SPELLOUT_ORDINAL = [
        'bg', //Bulgarian
        'be', //Belarusian
        'el', //Greek
        'hr', //Croatian
        'nb', //Norwegian Bokmål
        'ru', //Russian : also supports a myriad of other cases, too complicated to handle for now
        'sv'  //Swedish : also supports spellout-ordinal-reale ?
    ];

    /**
     * Languages that use spellout-ordinal-common.
     */
    public const COMMON_NEUT_SPELLOUT_ORDINAL = [ 'da' ]; //Danish

    private string $primaryLanguage;
    private LocaleDateFormatter $dateFormatter;
    private \NumberFormatter $ordinalMasculine;
    private \NumberFormatter $ordinalFeminine;

    /**
     * @param string $locale The locale of the names, e.g. "it_IT" or "la".
     */
    public function __construct(string $locale)
    {
        $this->primaryLanguage = \Locale::getPrimaryLanguage($locale) ?? $locale;
        // ICU has no Latin: Latin day names and ordinals come from LatinUtils
        $formatterLocale                                  = $this->isLatin() ? 'en' : $locale;
        $this->dateFormatter                              = new LocaleDateFormatter($formatterLocale);
        [$this->ordinalMasculine, $this->ordinalFeminine] = self::createOrdinalFormatters(
            $this->isLatin() ? 'en' : $this->primaryLanguage
        );
    }

    /**
     * The masculine and the feminine ordinal formatters of a language, following
     * https://www.saxonica.com/html/documentation11/extensibility/localizing/ICU-numbering-dates/ICU-numbering.html
     *
     * @return array{\NumberFormatter, \NumberFormatter}
     */
    private static function createOrdinalFormatters(string $language): array
    {
        try {
            if (in_array($language, self::GENERIC_SPELLOUT_ORDINAL, true)) {
                $formatter = self::spelloutFormatter($language, '%spellout-ordinal');
                return [$formatter, $formatter];
            }
            if (in_array($language, self::MASC_FEM_SPELLOUT_ORDINAL, true) || in_array($language, self::MASC_FEM_NEUT_SPELLOUT_ORDINAL, true)) {
                return [
                    self::spelloutFormatter($language, '%spellout-ordinal-masculine'),
                    self::spelloutFormatter($language, '%spellout-ordinal-feminine')
                ];
            }
            if (in_array($language, self::COMMON_NEUT_SPELLOUT_ORDINAL, true)) {
                $formatter = self::spelloutFormatter($language, '%spellout-ordinal-common');
                return [$formatter, $formatter];
            }
            $formatter = new \NumberFormatter($language, \NumberFormatter::ORDINAL);
            return [$formatter, $formatter];
        } catch (\ValueError $e) {
            // PHP 8.4+ throws ValueError for invalid locales
            throw new \RuntimeException(sprintf('Invalid locale "%s": %s', $language, $e->getMessage()), 0, $e);
        }
    }

    /**
     * A spellout formatter using the given ordinal ruleset. When ICU does not know the ruleset,
     * the formatter would keep its default cardinal ruleset, so a plain ordinal formatter ("2.") is used instead.
     */
    private static function spelloutFormatter(string $language, string $ruleset): \NumberFormatter
    {
        $formatter = new \NumberFormatter($language, \NumberFormatter::SPELLOUT);
        if ($formatter->setTextAttribute(\NumberFormatter::DEFAULT_RULESET, $ruleset) === false) {
            return new \NumberFormatter($language, \NumberFormatter::ORDINAL);
        }
        return $formatter;
    }

    private function isLatin(): bool
    {
        return $this->primaryLanguage === LitLocale::LATIN_PRIMARY_LANGUAGE;
    }

    /**
     * The name of a weekday, as the language writes it in the middle of a sentence ("lunedì", "Monday", "Feria II").
     *
     * @param int $weekday The weekday, 0 for Sunday to 6 for Saturday, as DateTime::format('w') gives it.
     */
    public function weekdayName(int $weekday): string
    {
        if ($this->isLatin()) {
            return LatinUtils::LATIN_DAYOFTHEWEEK[$weekday];
        }
        // 2024-01-07 is a Sunday
        $date      = new DateTime(sprintf('2024-01-%02d', 7 + $weekday), new \DateTimeZone('UTC'));
        $formatted = $this->dateFormatter->getDayOfTheWeekFormatter()->format($date);
        // Should ICU fail, the English weekday still names the day, as before #1260
        return false === $formatted ? $date->format('l') : $formatted;
    }

    /**
     * An ordinal in lower case ("first", "prima", "1.", for Latin "primæ").
     *
     * @param int $number The number.
     * @param bool $feminine Whether the ordinal agrees with a feminine noun (a week) rather than a masculine one (a day).
     */
    public function ordinal(int $number, bool $feminine = true): string
    {
        if ($this->isLatin()) {
            $ordinals = $feminine ? LatinUtils::LATIN_ORDINAL_FEM_GEN : LatinUtils::LATIN_ORDINAL;
            return $ordinals[$number] ?? (string) $number;
        }
        $formatted = ( $feminine ? $this->ordinalFeminine : $this->ordinalMasculine )->format($number);
        // Should ICU fail, the number itself stands in for the ordinal, as before #1260
        return false === $formatted ? (string) $number : $formatted;
    }

    /**
     * Capitalizes the first letter of each word of a text, including each part of a hyphenated word ("Twenty-Third").
     */
    public static function titleCase(string $text): string
    {
        return (string) preg_replace_callback(
            '/(^|[\s\-])(\p{Ll})/u',
            static fn (array $m): string => $m[1] . mb_strtoupper($m[2]),
            $text
        );
    }

    /**
     * Whether a language has translated a pattern of #1260 yet.
     *
     * The patterns replaced phrases that the code glued after the weekday ("of the %s Week of Advent"). Until a language
     * translates a new pattern, its name is built from the old phrase as before, so a catalogue that Weblate has not caught
     * up with yet never shows the English pattern. English needs no translation.
     *
     * @todo Remove, with the legacy phrases, once every language has translated the patterns.
     */
    private function hasPattern(string $translated, string $msgid): bool
    {
        return $this->primaryLanguage === 'en' || $translated !== $msgid;
    }

    /**
     * Fills a week pattern and capitalizes the first letter of the result, or, while the pattern is not translated,
     * glues the old phrase after the weekday.
     *
     * @param string $msgid The pattern as written in the code.
     * @param string $pattern The pattern as translated.
     * @param string $legacy The old phrase as translated, with one placeholder for the capitalized ordinal.
     */
    private function weekName(string $msgid, string $pattern, string $legacy, int $week, int $weekday): string
    {
        $ordinal = $this->ordinal($week);
        if (!$this->hasPattern($pattern, $msgid)) {
            return Utilities::ucfirst($this->weekdayName($weekday)) . ' ' . sprintf($legacy, Utilities::ucfirst($ordinal));
        }
        return Utilities::ucfirst(sprintf($pattern, $this->weekdayName($weekday), $ordinal, self::titleCase($ordinal)));
    }

    /**
     * "Monday of the First Week of Advent".
     */
    public function adventWeekday(int $week, int $weekday): string
    {
        $msgid = '%1$s of the %3$s Week of Advent';
        /**translators: a weekday of Advent. 1: the weekday ("Monday"); 2: the ordinal of the week in lower case ("first"); 3: the same ordinal capitalized ("First"). Use the placeholders your Missal's wording needs, in its order */
        $pattern = _('%1$s of the %3$s Week of Advent');
        /**translators: %s is an ordinal number (first, second...). Being replaced by "%1$s of the %3$s Week of Advent" */
        $legacy = _('of the %s Week of Advent');
        return $this->weekName($msgid, $pattern, $legacy, $week, $weekday);
    }

    /**
     * "Monday of the First Week of Lent".
     */
    public function lentWeekday(int $week, int $weekday): string
    {
        $msgid = '%1$s of the %3$s Week of Lent';
        /**translators: a weekday of Lent. 1: the weekday ("Monday"); 2: the ordinal of the week in lower case ("first"); 3: the same ordinal capitalized ("First"). Use the placeholders your Missal's wording needs, in its order */
        $pattern = _('%1$s of the %3$s Week of Lent');
        /**translators: %s is an ordinal number (first, second...). Being replaced by "%1$s of the %3$s Week of Lent" */
        $legacy = _('of the %s Week of Lent');
        return $this->weekName($msgid, $pattern, $legacy, $week, $weekday);
    }

    /**
     * "Monday of the Second Week of Easter".
     */
    public function easterWeekday(int $week, int $weekday): string
    {
        $msgid = '%1$s of the %3$s Week of Easter';
        /**translators: a weekday of Easter Time. 1: the weekday ("Monday"); 2: the ordinal of the week in lower case ("second"); 3: the same ordinal capitalized ("Second"). Use the placeholders your Missal's wording needs, in its order */
        $pattern = _('%1$s of the %3$s Week of Easter');
        /**translators: %s is an ordinal number (first, second...). Being replaced by "%1$s of the %3$s Week of Easter" */
        $legacy = _('of the %s Week of Easter');
        return $this->weekName($msgid, $pattern, $legacy, $week, $weekday);
    }

    /**
     * "Monday of the Twenty-Third Week in Ordinary Time".
     */
    public function ordinaryTimeWeekday(int $week, int $weekday): string
    {
        $msgid = '%1$s of the %3$s Week in Ordinary Time';
        /**translators: a weekday of Ordinary Time. 1: the weekday ("Monday"); 2: the ordinal of the week in lower case ("twenty-third"); 3: the same ordinal capitalized ("Twenty-Third"). Use the placeholders your Missal's wording needs, in its order */
        $pattern = _('%1$s of the %3$s Week in Ordinary Time');
        /**translators: %s is an ordinal number (first, second...). Being replaced by "%1$s of the %3$s Week in Ordinary Time" */
        $legacy = _('of the %s Week of Ordinary Time');
        return $this->weekName($msgid, $pattern, $legacy, $week, $weekday);
    }

    /**
     * "Thursday after Ash Wednesday".
     *
     * @param int $weekday The weekday, 4 for Thursday to 6 for Saturday.
     */
    public function afterAshWednesday(int $weekday): string
    {
        /**translators: a weekday between Ash Wednesday and the First Sunday of Lent. 1: the weekday ("Thursday") */
        $pattern = _('%1$s after Ash Wednesday');
        if (!$this->hasPattern($pattern, '%1$s after Ash Wednesday')) {
            /**translators: Being replaced by "%1$s after Ash Wednesday" */
            return Utilities::ucfirst($this->weekdayName($weekday)) . ' ' . _('after Ash Wednesday');
        }
        return Utilities::ucfirst(sprintf($pattern, $this->weekdayName($weekday)));
    }

    /**
     * "Second Day within the Octave of the Nativity of the Lord".
     *
     * @param int $day The day of the Octave, 2 for 26 December to 7 for 31 December.
     */
    public function christmasOctaveDay(int $day): string
    {
        // "Dies" is masculine: the Latin day ordinal is the masculine nominative
        $ordinal = $this->ordinal($day, false);
        /**translators: a day of the Octave of Christmas. 1: the ordinal of the day in lower case ("second"); 2: the same ordinal capitalized ("Second") */
        $pattern = _('%2$s Day within the Octave of the Nativity of the Lord');
        if (!$this->hasPattern($pattern, '%2$s Day within the Octave of the Nativity of the Lord')) {
            /**translators: %s is an ordinal number (second, third...). Being replaced by "%2$s Day within the Octave of the Nativity of the Lord" */
            return sprintf(_('%s Day of the Octave of Christmas'), Utilities::ucfirst($ordinal));
        }
        return Utilities::ucfirst(sprintf($pattern, $ordinal, self::titleCase($ordinal)));
    }

    /**
     * A weekday of Christmas Time from 2 January to the Saturday after Epiphany: "Monday - Christmas Weekday", (it) "Feria
     * propria del 3 gennaio", (la) "Feria II temporis Nativitatis".
     */
    public function christmasWeekday(DateTime $date): string
    {
        $weekday = (int) $date->format('w');
        if ($this->isLatin()) {
            return sprintf('%s temporis Nativitatis', $this->weekdayName($weekday));
        }
        /**translators: a weekday of Christmas Time from 2 January to the Baptism of the Lord. 1: the weekday ("Monday"); 2: the day and month ("3 January"); Italian: "Feria propria del %2$s". Use the placeholders your Missal's wording needs, in its order */
        $pattern = _('%1$s - Christmas Weekday');
        if (!$this->hasPattern($pattern, '%1$s - Christmas Weekday')) {
            if ($this->primaryLanguage === 'it') {
                return sprintf('Feria propria del %s', $this->dayAndMonth($date));
            }
            /**translators: Christmas weekday name pattern. Being replaced by "%1$s - Christmas Weekday" */
            return sprintf(_('%s - Christmas Weekday'), Utilities::ucfirst($this->weekdayName($weekday)));
        }
        // The day and month are formatted only for a pattern that uses them
        return Utilities::ucfirst(sprintf($pattern, $this->weekdayName($weekday), $this->dayAndMonth($date)));
    }

    /**
     * The day and month of a date in the language ("3 gennaio"); should ICU fail, the day and the English month.
     */
    private function dayAndMonth(DateTime $date): string
    {
        $formatted = $this->dateFormatter->getDayAndMonthFormatter()->format($date);
        return false === $formatted ? $date->format('j F') : $formatted;
    }
}
