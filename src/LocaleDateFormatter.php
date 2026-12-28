<?php

namespace LiturgicalCalendar\Api;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\DateTime;

/**
 * Locale-aware date formatting utility.
 *
 * Provides localized date formatting for liturgical calendar displays,
 * handling Latin, English, Italian, and other locales with appropriate
 * formatting patterns.
 */
class LocaleDateFormatter
{
    private \IntlDateFormatter $dayAndMonth;
    private \IntlDateFormatter $dayOfTheWeek;
    private string $locale;
    private string $primaryLanguage;

    /**
     * Create a new LocaleDateFormatter instance.
     *
     * @param string $locale The locale to use for formatting (e.g., 'en_US', 'it_IT', 'la')
     * @throws \RuntimeException If IntlDateFormatter creation fails
     */
    public function __construct(string $locale)
    {
        $this->locale          = $locale;
        $this->primaryLanguage = str_contains($locale, '_')
            ? substr($locale, 0, (int) strpos($locale, '_'))
            : $locale;

        $this->createFormatters();
    }

    /**
     * Create the IntlDateFormatter instances for the current locale.
     *
     * @throws \RuntimeException If formatter creation fails
     */
    private function createFormatters(): void
    {
        try {
            $dayAndMonth = \IntlDateFormatter::create(
                $this->primaryLanguage,
                \IntlDateFormatter::FULL,
                \IntlDateFormatter::NONE,
                'UTC',
                \IntlDateFormatter::GREGORIAN,
                'd MMMM'
            );

            $dayOfTheWeek = \IntlDateFormatter::create(
                $this->primaryLanguage,
                \IntlDateFormatter::FULL,
                \IntlDateFormatter::NONE,
                'UTC',
                \IntlDateFormatter::GREGORIAN,
                'EEEE'
            );
        } catch (\ValueError $e) {
            // PHP 8.4+ throws ValueError for invalid locales
            throw new \RuntimeException(
                sprintf('Invalid locale "%s": %s', $this->locale, $e->getMessage()),
                0,
                $e
            );
        }

        if (null === $dayAndMonth || null === $dayOfTheWeek) {
            throw new \RuntimeException(
                sprintf('Failed to create IntlDateFormatter for locale "%s"', $this->locale)
            );
        }

        $this->dayAndMonth  = $dayAndMonth;
        $this->dayOfTheWeek = $dayOfTheWeek;
    }

    /**
     * Get the current locale.
     *
     * @return string The current locale
     */
    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * Get the primary language from the locale.
     *
     * @return string The primary language code (e.g., 'en' from 'en_US')
     */
    public function getPrimaryLanguage(): string
    {
        return $this->primaryLanguage;
    }

    /**
     * Format a date according to the current locale.
     *
     * Handles Latin (using LatinUtils::LATIN_MONTHS), English (F jS format),
     * and other locales (using dayAndMonth IntlDateFormatter).
     *
     * @param DateTime $date The date to format
     * @return string The formatted date string
     */
    public function formatLocalizedDate(DateTime $date): string
    {
        if (str_starts_with($this->locale, LitLocale::LATIN_PRIMARY_LANGUAGE)) {
            return $date->format('j') . ' ' . LatinUtils::LATIN_MONTHS[(int) $date->format('n')];
        }
        if (str_starts_with($this->locale, 'en')) {
            return $date->format('F jS');
        }
        $formatted = $this->dayAndMonth->format($date);
        return $formatted !== false ? $formatted : $date->format('j/n');
    }

    /**
     * Format a date with its year according to the current locale: Latin as "22 <month> 2000" (LatinUtils::LATIN_MONTHS),
     * English as "June 22, 2000", and other locales with the locale's long date format.
     *
     * @param DateTime $date The date to format
     * @return string The formatted date string
     */
    public function formatLocalizedFullDate(DateTime $date): string
    {
        if (str_starts_with($this->locale, LitLocale::LATIN_PRIMARY_LANGUAGE)) {
            return $date->format('j') . ' ' . LatinUtils::LATIN_MONTHS[(int) $date->format('n')] . ' ' . $date->format('Y');
        }
        if (str_starts_with($this->locale, 'en')) {
            return $date->format('F j, Y');
        }
        $formatter = \IntlDateFormatter::create($this->primaryLanguage, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN);
        $formatted = $formatter?->format($date);
        return is_string($formatted) ? $formatted : $date->format('j/n/Y');
    }

    /**
     * Get the day and month formatter.
     *
     * Useful for testing or when direct access to the formatter is needed.
     *
     * @return \IntlDateFormatter The day and month formatter
     */
    public function getDayAndMonthFormatter(): \IntlDateFormatter
    {
        return $this->dayAndMonth;
    }

    /**
     * Get the day of the week formatter.
     *
     * Useful for testing or when direct access to the formatter is needed.
     *
     * @return \IntlDateFormatter The day of the week formatter
     */
    public function getDayOfTheWeekFormatter(): \IntlDateFormatter
    {
        return $this->dayOfTheWeek;
    }

    /**
     * Set the day and month formatter.
     *
     * Primarily for testing purposes to inject mock formatters.
     *
     * @param \IntlDateFormatter $formatter The formatter to use
     * @return self
     */
    public function setDayAndMonthFormatter(\IntlDateFormatter $formatter): self
    {
        $this->dayAndMonth = $formatter;
        return $this;
    }

    /**
     * Set the day of the week formatter.
     *
     * Primarily for testing purposes to inject mock formatters.
     *
     * @param \IntlDateFormatter $formatter The formatter to use
     * @return self
     */
    public function setDayOfTheWeekFormatter(\IntlDateFormatter $formatter): self
    {
        $this->dayOfTheWeek = $formatter;
        return $this;
    }
}
