<?php

namespace LiturgicalCalendar\Api;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\LocaleConfigurator;

/**
 * Generates localized names for ferial (weekday) liturgical events.
 *
 * This class parses event_keys for ferial events and generates appropriate
 * localized names using gettext, IntlDateFormatter, and NumberFormatter.
 *
 * Event key patterns supported:
 * - AdventWeekday{week}{day} (e.g., AdventWeekday1Monday)
 * - AdventWeekdayDec{date} (e.g., AdventWeekdayDec17)
 * - ChristmasWeekdayDec{date} (e.g., ChristmasWeekdayDec29)
 * - ChristmasWeekdayJan{date} (e.g., ChristmasWeekdayJan2)
 * - DayAfterEpiphany{day} (e.g., DayAfterEpiphanyMonday)
 * - DayAfterEpiphanyJan{date} (e.g., DayAfterEpiphanyJan8)
 * - {day}AfterAshWednesday (e.g., ThursdayAfterAshWednesday)
 * - LentWeekday{week}{day} (e.g., LentWeekday1Monday)
 * - {day}OctaveEaster (e.g., MonOctaveEaster)
 * - EasterWeekday{week}{day} (e.g., EasterWeekday2Monday)
 * - OrdWeekday{week}{day} (e.g., OrdWeekday1Monday)
 *
 * The seasonal weekday names come from WeekdayNameBuilder, which CalendarHandler uses as well (#1260).
 */
class FerialEventNameGenerator
{
    private string $locale;
    private string $primaryLanguage;
    private WeekdayNameBuilder $weekdayNames;

    /**
     * Mapping of English day abbreviations to full day names.
     */
    private const array DAY_ABBREV_MAP = [
        'Mon' => 'Monday',
        'Tue' => 'Tuesday',
        'Wed' => 'Wednesday',
        'Thu' => 'Thursday',
        'Fri' => 'Friday',
        'Sat' => 'Saturday',
        'Sun' => 'Sunday',
    ];

    /**
     * Mapping of English day names to day-of-week numbers (0=Sunday).
     */
    private const array DAY_TO_NUMBER = [
        'Sunday'    => 0,
        'Monday'    => 1,
        'Tuesday'   => 2,
        'Wednesday' => 3,
        'Thursday'  => 4,
        'Friday'    => 5,
        'Saturday'  => 6,
    ];

    /**
     * Create a new FerialEventNameGenerator instance.
     *
     * @param string $locale The locale to use for name generation
     */
    public function __construct(string $locale)
    {
        $this->locale = $locale;
        // Derive primary language from either underscore or hyphen separated tags (e.g. "en_US", "en-US")
        $parts                 = preg_split('/[-_]/', $locale);
        $this->primaryLanguage = $parts[0] ?? $locale;

        $this->weekdayNames = new WeekdayNameBuilder($locale);
        $this->initializeGettext();
    }

    /**
     * Initialize gettext for the locale.
     *
     * Delegates process-global locale/LANGUAGE/ICU setup to the shared
     * LocaleConfigurator (#745) — which resets for Latin and pins the catalog for
     * translated locales, overriding any state a prior request left in this worker —
     * then binds the gettext text domain. Latin reads the Latin catalogue like any other
     * language (#1223); Latin day names and ordinals are forms, taken from LatinUtils as
     * in CalendarHandler.
     */
    private function initializeGettext(): void
    {
        LocaleConfigurator::configure($this->locale);

        // Bind textdomain using Router::$apiFilePath if available, else fall back.
        $i18nPath = Router::$apiFilePath . 'i18n';
        if (!is_dir($i18nPath)) {
            $i18nPath = dirname(__DIR__) . '/i18n';
        }

        bindtextdomain('litcal', $i18nPath);
        bind_textdomain_codeset('litcal', 'UTF-8');
        textdomain('litcal');
    }

    /**
     * Generate a localized name for a ferial event.
     *
     * @param string $eventKey The event key to generate a name for
     * @return string|null The generated name, or null if the event key is not recognized
     */
    public function generateName(string $eventKey): ?string
    {
        // gettext is process-global: if another generator (or request) has switched it to another language since
        // this one was built, switch it back, so the frames come from this generator's catalogue.
        if (LitLocale::$PRIMARY_LANGUAGE !== $this->primaryLanguage) {
            $this->initializeGettext();
        }

        // Try each pattern in order
        if (preg_match('/^AdventWeekdayDec(\d+)$/', $eventKey, $matches)) {
            return $this->generateAdventWeekdayDecName((int) $matches[1]);
        }

        if (preg_match('/^AdventWeekday(\d)(\w+)$/', $eventKey, $matches)) {
            return $this->generateAdventWeekdayName((int) $matches[1], $matches[2]);
        }

        if (preg_match('/^ChristmasWeekdayDec(\d+)$/', $eventKey, $matches)) {
            return $this->generateChristmasOctaveName((int) $matches[1]);
        }

        if (preg_match('/^ChristmasWeekdayJan(\d+)$/', $eventKey, $matches)) {
            return $this->generateChristmasWeekdayJanName((int) $matches[1]);
        }

        if (preg_match('/^DayAfterEpiphanyJan(\d+)$/', $eventKey, $matches)) {
            return $this->generateDayAfterEpiphanyJanName((int) $matches[1]);
        }

        if (preg_match('/^DayAfterEpiphany(\w+)$/', $eventKey, $matches)) {
            return $this->generateDayAfterEpiphanyName($matches[1]);
        }

        if (preg_match('/^(Thursday|Friday|Saturday)AfterAshWednesday$/', $eventKey, $matches)) {
            return $this->generateAfterAshWednesdayName($matches[1]);
        }

        if (preg_match('/^LentWeekday(\d)(\w+)$/', $eventKey, $matches)) {
            return $this->generateLentWeekdayName((int) $matches[1], $matches[2]);
        }

        if (preg_match('/^(Mon|Tue|Wed|Thu|Fri|Sat)OctaveEaster$/', $eventKey, $matches)) {
            return $this->generateEasterOctaveName($matches[1]);
        }

        if (preg_match('/^EasterWeekday(\d)(\w+)$/', $eventKey, $matches)) {
            return $this->generateEasterWeekdayName((int) $matches[1], $matches[2]);
        }

        if (preg_match('/^OrdWeekday(\d+)(\w+)$/', $eventKey, $matches)) {
            return $this->generateOrdinaryTimeWeekdayName((int) $matches[1], $matches[2]);
        }

        if (preg_match('/^(Mon|Tue|Wed)HolyWeek$/', $eventKey, $matches)) {
            return $this->generateHolyWeekName($matches[1]);
        }

        return null;
    }

    /**
     * The localized name of a weekday, from its English name ("Monday") or abbreviation ("Mon").
     */
    private function weekdayName(string $day): string
    {
        return $this->weekdayNames->weekdayName(self::weekdayNumber($day));
    }

    /**
     * The weekday number (0 for Sunday) of an English weekday name ("Monday") or abbreviation ("Mon").
     */
    private static function weekdayNumber(string $day): int
    {
        return self::DAY_TO_NUMBER[self::DAY_ABBREV_MAP[$day] ?? $day] ?? 1;
    }

    /**
     * Generate name for Advent weekday with specific December date (Dec 17-24).
     */
    private function generateAdventWeekdayDecName(int $dayOfMonth): string
    {
        if ($this->primaryLanguage === 'la') {
            return sprintf('%s Decembris', $dayOfMonth);
        }

        /**translators: %s is a day number (17, 18, etc.) - for Advent weekdays Dec 17-24 */
        return sprintf(_('December %s'), $dayOfMonth);
    }

    /**
     * Generate name for Advent weekday (e.g., "Monday of the First Week of Advent").
     */
    private function generateAdventWeekdayName(int $week, string $day): string
    {
        return $this->weekdayNames->adventWeekday($week, self::weekdayNumber($day));
    }

    /**
     * Generate name for Christmas Octave day (Dec 26-31).
     */
    private function generateChristmasOctaveName(int $dayOfMonth): string
    {
        // Dec 25 is the first day of the Octave
        return $this->weekdayNames->christmasOctaveDay($dayOfMonth - 24);
    }

    /**
     * Generate name for a Christmas weekday in January (Jan 2-6), whose weekday changes from year to year.
     */
    private function generateChristmasWeekdayJanName(int $dayOfMonth): string
    {
        if ($this->primaryLanguage === 'la') {
            return sprintf('%s Ianuarii', $dayOfMonth);
        }

        /**translators: %s is a day number (2, 3, etc.) - for the weekdays of Christmas Time in January, whose weekday changes from year to year (Italian: "Feria propria del %s gennaio") */
        $pattern = _('January %s');
        // @todo Remove once the Italian catalogue carries "Feria propria del %s gennaio" (#1260): until then the name matches /calendar
        if ($this->primaryLanguage === 'it' && $pattern === '%s Gennaio') {
            return sprintf('Feria propria del %s gennaio', $dayOfMonth);
        }
        return Utilities::ucfirst(sprintf($pattern, $dayOfMonth));
    }

    /**
     * Generate name for day after Epiphany (when Epiphany is on a Sunday).
     */
    private function generateDayAfterEpiphanyName(string $day): string
    {
        /**translators: %s is a day of the week - for days after Epiphany */
        return Utilities::ucfirst(sprintf(_('%s after Epiphany'), $this->weekdayName($day)));
    }

    /**
     * Generate name for day after Epiphany with specific January date.
     */
    private function generateDayAfterEpiphanyJanName(int $dayOfMonth): string
    {
        return $this->generateChristmasWeekdayJanName($dayOfMonth);
    }

    /**
     * Generate name for days after Ash Wednesday.
     */
    private function generateAfterAshWednesdayName(string $day): string
    {
        return $this->weekdayNames->afterAshWednesday(self::weekdayNumber($day));
    }

    /**
     * Generate name for Lent weekday (e.g., "Monday of the First Week of Lent").
     */
    private function generateLentWeekdayName(int $week, string $day): string
    {
        return $this->weekdayNames->lentWeekday($week, self::weekdayNumber($day));
    }

    /**
     * Generate name for Easter Octave day.
     */
    private function generateEasterOctaveName(string $dayAbbrev): string
    {
        /**translators: %s is a day of the week - Easter Octave pattern */
        return Utilities::ucfirst(sprintf(_('%s within the Octave of Easter'), $this->weekdayName($dayAbbrev)));
    }

    /**
     * Generate name for Easter weekday (e.g., "Monday of the Second Week of Easter").
     */
    private function generateEasterWeekdayName(int $week, string $day): string
    {
        return $this->weekdayNames->easterWeekday($week, self::weekdayNumber($day));
    }

    /**
     * Generate name for Ordinary Time weekday.
     */
    private function generateOrdinaryTimeWeekdayName(int $week, string $day): string
    {
        return $this->weekdayNames->ordinaryTimeWeekday($week, self::weekdayNumber($day));
    }

    /**
     * Generate name for Holy Week days (Mon, Tue, Wed).
     */
    private function generateHolyWeekName(string $dayAbbrev): string
    {
        /**translators: %s is a day of the week - Holy Week pattern */
        return Utilities::ucfirst(sprintf(_('%s of Holy Week'), $this->weekdayName($dayAbbrev)));
    }
}
