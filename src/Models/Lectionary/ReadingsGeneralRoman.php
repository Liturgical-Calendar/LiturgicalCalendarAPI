<?php

namespace LiturgicalCalendar\Api\Models\Lectionary;

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Services\SupportedLocales;

/**
 * @phpstan-import-type ReadingsFerialArray from ReadingsMap
 * @phpstan-import-type ReadingsFestiveArray from ReadingsMap
 * @phpstan-import-type ReadingsPalmSundayArray from ReadingsMap
 * @phpstan-import-type ReadingsMultipleSchemasArray from ReadingsMap
 * @phpstan-import-type ReadingsChristmasArray from ReadingsMap
 * @phpstan-import-type ReadingsFestiveWithVigilArray from ReadingsMap
 * @phpstan-import-type ReadingsEasterVigilArray from ReadingsMap
 * @phpstan-import-type ReadingsWithEveningArray from ReadingsMap
 * @phpstan-import-type ReadingsSeasonalArray from ReadingsMap
 * @phpstan-import-type ReadingsByCycleArray from ReadingsMap
 */
final class ReadingsGeneralRoman
{
    private ReadingsMap $sanctorale;
    private ReadingsMap $sundaysSolemnitiesCycleA;
    private ReadingsMap $sundaysSolemnitiesCycleB;
    private ReadingsMap $sundaysSolemnitiesCycleC;
    private ReadingsMap $weekdaysCycleI;
    private ReadingsMap $weekdaysCycleII;
    private ReadingsMap $weekdaysAdvent;
    private ReadingsMap $weekdaysChristmas;
    private ReadingsMap $weekdaysEaster;
    private ReadingsMap $weekdaysLent;
    private ReadingsMap $decreeReadings;

    /**
     * @param string $locale The language of the base lectionary files, e.g. `it`.
     * @param string|null $overridesLocale The full locale of the calendar, e.g. `it_IT`: where a section has a sparse
     *                                     file for it, its citations replace those of the base ({@see LectionaryOverrides}).
     */
    public function __construct(private readonly string $locale, private readonly ?string $overridesLocale = null)
    {
        $filesToLoad = [
            'sanctorale'               => strtr(
                JsonData::LECTIONARY_SAINTS_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'sundaysSolemnitiesCycleA' => strtr(
                JsonData::LECTIONARY_SUNDAYS_SOLEMNITIES_A_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'sundaysSolemnitiesCycleB' => strtr(
                JsonData::LECTIONARY_SUNDAYS_SOLEMNITIES_B_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'sundaysSolemnitiesCycleC' => strtr(
                JsonData::LECTIONARY_SUNDAYS_SOLEMNITIES_C_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysCycleI'           => strtr(
                JsonData::LECTIONARY_WEEKDAYS_ORDINARY_I_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysCycleII'          => strtr(
                JsonData::LECTIONARY_WEEKDAYS_ORDINARY_II_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysAdvent'           => strtr(
                JsonData::LECTIONARY_WEEKDAYS_ADVENT_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysChristmas'        => strtr(
                JsonData::LECTIONARY_WEEKDAYS_CHRISTMAS_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysLent'             => strtr(
                JsonData::LECTIONARY_WEEKDAYS_LENT_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'weekdaysEaster'           => strtr(
                JsonData::LECTIONARY_WEEKDAYS_EASTER_FILE->path(),
                [ '{locale}' => $locale ]
            ),
            'decreeReadings'           => strtr(
                JsonData::LECTIONARY_DECREES_FILE->path(),
                [ '{locale}' => $locale ]
            )
        ];

        $isOfficial = SupportedLocales::isOfficial($locale);

        foreach ($filesToLoad as $key => $file) {
            if (false === $isOfficial && false === is_file($file)) {
                // A language still being worked on may have no lectionary yet: its calendar has blank readings,
                // as it does for a missing entry ({@see ReadingsMap::getReadings()}).
                $this->{$key} = new ReadingsMap();
                $this->{$key}->setLocale($locale);
                continue;
            }
            $this->{$key} = ReadingsMap::fromFile(
                $file,
                $locale,
                null === $overridesLocale ? null : LectionaryOverrides::fileFor($file, $overridesLocale)
            );
        }
    }

    /**
     * Whether these are the readings of the given language and overrides locale.
     */
    public function isFor(string $locale, ?string $overridesLocale): bool
    {
        return $this->locale === $locale && $this->overridesLocale === $overridesLocale;
    }

    /**
     * Retrieves the ReadingsMap for the specified liturgical cycle.
     *
     * The available cycles are:
     * - 'A': Sundays and solemnities for Cycle A.
     * - 'B': Sundays and solemnities for Cycle B.
     * - 'C': Sundays and solemnities for Cycle C.
     * - 'I': Weekdays for Cycle I.
     * - 'II': Weekdays for Cycle II.
     *
     * @param string $cycle The liturgical cycle identifier.
     * @return ReadingsMap The readings map for the specified cycle.
     * @throws \InvalidArgumentException If the cycle identifier is invalid.
     */
    public function getCycle(string $cycle): ReadingsMap
    {
        switch ($cycle) {
            case 'A':
                return $this->sundaysSolemnitiesCycleA;
            case 'B':
                return $this->sundaysSolemnitiesCycleB;
            case 'C':
                return $this->sundaysSolemnitiesCycleC;
            case 'I':
                return $this->weekdaysCycleI;
            case 'II':
                return $this->weekdaysCycleII;
            default:
                throw new \InvalidArgumentException("Invalid cycle: $cycle");
        }
    }

    /**
     * Retrieves the readings for the specified offset during weekdays of Advent.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': resolves an entry whose readings depend on the Sunday cycle.
     * @return ReadingsAbstract The readings associated with the specified offset.
     */
    public function getWeekdaysAdventReadings(string $offset, ?string $sundayCycle = null): ReadingsAbstract
    {
        $readings = $this->weekdaysAdvent->getReadings($offset, $sundayCycle);

        if (false === $readings instanceof ReadingsAbstract) {
            throw new \UnexpectedValueException('The readings for weekdays of Advent are expected to be an instance that extends ReadingsAbstract');
        }

        return $readings;
    }

    /**
     * Retrieves the readings for the specified offset during weekdays of Christmas.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': resolves an entry whose readings depend on the Sunday cycle.
     * @return ReadingsAbstract The readings associated with the specified offset.
     */
    public function getWeekdaysChristmasReadings(string $offset, ?string $sundayCycle = null): ReadingsAbstract
    {
        $readings = $this->weekdaysChristmas->getReadings($offset, $sundayCycle);
        if (false === $readings instanceof ReadingsAbstract) {
            throw new \UnexpectedValueException('The readings for weekdays of Christmas are expected to be an instance that extends ReadingsAbstract');
        }
        return $readings;
    }

    /**
     * Retrieves the readings for the specified offset during weekdays of Lent.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': resolves an entry whose readings depend on the Sunday cycle.
     * @return ReadingsAbstract The readings associated with the specified offset.
     */
    public function getWeekdaysLentReadings(string $offset, ?string $sundayCycle = null): ReadingsAbstract
    {
        $readings = $this->weekdaysLent->getReadings($offset, $sundayCycle);
        if (false === $readings instanceof ReadingsAbstract) {
            throw new \UnexpectedValueException('The readings for weekdays of Lent are expected to be an instance that extends ReadingsAbstract');
        }
        return $readings;
    }

    /**
     * Retrieves the readings for the specified offset during weekdays of Easter.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': resolves an entry whose readings depend on the Sunday cycle.
     * @return ReadingsAbstract The readings associated with the specified offset.
     */
    public function getWeekdaysEasterReadings(string $offset, ?string $sundayCycle = null): ReadingsAbstract
    {
        $readings = $this->weekdaysEaster->getReadings($offset, $sundayCycle);
        if (false === $readings instanceof ReadingsAbstract) {
            throw new \UnexpectedValueException('The readings for weekdays of Easter are expected to be an instance that extends ReadingsAbstract');
        }
        return $readings;
    }

    /**
     * Retrieves the list of keys for the sanctorale readings.
     *
     * Returns an array of strings, where each string is a key that can be used
     * to retrieve the corresponding readings from the sanctorale using the
     * getSanctoraleReadings() method.
     *
     * @return string[] List of keys for the sanctorale readings.
     */
    public function getSanctoraleKeys(): array
    {
        return $this->sanctorale->keys();
    }

    /**
     * Retrieves the readings for the specified sanctorale offset.
     *
     * Pretty much all of the readings in the Sanctorale Lectionary are of type ReadingsAbstract and its subclasses.
     * The only exception is All Souls Day, or commemoration of the Faithful Departed, which offers three schemas
     * and is of type ReadingsMultipleSchemas.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': resolves an entry whose readings depend on the Sunday cycle (the Transfiguration).
     * @return ReadingsAbstract|ReadingsSeasonal|ReadingsMultipleSchemas The readings for the specified sanctorale offset.
     */
    public function getSanctoraleReadings(string $offset, ?string $sundayCycle = null): ReadingsAbstract|ReadingsSeasonal|ReadingsMultipleSchemas
    {
        $readings = $this->sanctorale->getReadings($offset, $sundayCycle);

        if (
            false === $readings instanceof ReadingsAbstract
            && false === $readings instanceof ReadingsSeasonal
            && false === $readings instanceof ReadingsMultipleSchemas
        ) {
            throw new \UnexpectedValueException('The readings for the sanctorale are expected to be an instance of ReadingsSeasonal, of ReadingsMultipleSchemas, or an instance that extends ReadingsAbstract');
        }

        return $readings;
    }

    /**
     * Retrieves the vigil Mass readings of an event whose lectionary entry has its own vigil.
     *
     * The getters for the Sunday cycles and the sanctorale return only the day Mass of an entry
     * that has a vigil (Pentecost; NativityJohnBaptist, StsPeterPaulAp, Assumption), so the vigil
     * Mass created from that event cannot recover its own readings from the event. This returns
     * them, but only from the entry whose day Mass is the very object `$dayReadings` is: an event
     * whose readings came from somewhere else (a national decree, the Ambrosian placeholders, a
     * different cycle) is never paired with a vigil it does not belong to.
     *
     * @param string $offset The event key of the event whose vigil Mass is being created.
     * @param object $dayReadings The readings already set on that event.
     * @return ReadingsFestive|null The vigil readings, or null when the entry has none of its own.
     */
    public function getVigilReadingsFor(string $offset, object $dayReadings): ?ReadingsFestive
    {
        foreach ([$this->sanctorale, $this->sundaysSolemnitiesCycleA, $this->sundaysSolemnitiesCycleB, $this->sundaysSolemnitiesCycleC] as $map) {
            if (false === $map->offsetExists($offset)) {
                continue;
            }
            $entry = $map[$offset];
            if ($entry instanceof ReadingsFestiveWithVigil && $entry->day === $dayReadings) {
                return $entry->vigil;
            }
        }

        return null;
    }

    /**
     * Checks if the sanctorale readings contain the specified offset.
     *
     * @param string $offset The offset to check for.
     * @return bool True if the sanctorale readings contain the specified offset, false otherwise.
     */
    public function hasSanctoraleReadings(string $offset): bool
    {
        return $this->sanctorale->offsetExists($offset);
    }

    /**
     * @param array<string,ReadingsFerialArray|ReadingsFestiveArray|ReadingsFestiveWithVigilArray|ReadingsSeasonalArray|ReadingsMultipleSchemasArray|ReadingsByCycleArray> $readings
     */
    public function addSanctoraleReadings(array $readings): void
    {
        $this->sanctorale->addFromArray($readings);
    }

    /**
     * Adds the readings from the specified file to the sanctorale.
     *
     * @param string $file The file to read the readings from.
     * @param string $keyPrefix Prepended to every key of the file: a member of a group of dioceses keeps its readings
     *                          under `{diocese_id}_{event_key}`, the key of its rows, so that members sharing a key each
     *                          keep their own.
     */
    public function addSanctoraleReadingsFromFile(string $file, string $keyPrefix = ''): void
    {
        $this->sanctorale->addFromFile($file, $keyPrefix);
    }

    /**
     * Whether the given readings are one year of the decrees lectionary's by-cycle entry for the event.
     *
     * True only when the event still carries the set the decree gave it for some year of the Sunday cycle,
     * compared by identity: readings a national or diocesan lectionary set in its place are never matched,
     * so a caller can re-pick the year without overriding them.
     *
     * @param string $offset The event key.
     * @param object $readings The readings the event currently carries.
     */
    public function isDecreeCycleReadings(string $offset, object $readings): bool
    {
        if (false === $this->decreeReadings->offsetExists($offset)) {
            return false;
        }
        $entry = $this->decreeReadings[$offset];
        if (false === $entry instanceof ReadingsByCycle) {
            return false;
        }
        return $readings === $entry->year_a || $readings === $entry->year_b || $readings === $entry->year_c;
    }

    /**
     * Whether an event created by a decree has to do without readings of its own, so that it is referred to the Common.
     *
     * Only a language still being worked on may lack an entry. An official one promises complete data, so for it
     * this is always false and {@see self::getReadingsForDecreedEvent()} reports the gap.
     *
     * @param string $offset The event key.
     */
    public function lacksDecreeReadings(string $offset): bool
    {
        return false === $this->decreeReadings->offsetExists($offset) && false === SupportedLocales::isOfficial($this->locale);
    }

    /**
     * Retrieves the readings for a decreed event.
     *
     * The decrees lectionary is validated by the same `SourceReadings` as every other lectionary file, so an entry
     * may depend on the year of the Sunday cycle (`ReadingsByCycle`); the cycle of the event's date resolves it.
     *
     * @param string $offset The offset to retrieve the readings for.
     * @param string|null $sundayCycle 'A', 'B' or 'C': the Sunday cycle of the liturgical year the event falls in.
     * @return ReadingsAbstract The readings for the specified decreed event.
     */
    public function getReadingsForDecreedEvent(string $offset, ?string $sundayCycle = null): ReadingsAbstract
    {
        $readings = $this->decreeReadings->getReadings($offset, $sundayCycle);

        if (false === $readings instanceof ReadingsAbstract) {
            throw new \UnexpectedValueException('The readings for decreed events are expected to be an instance that extends ReadingsAbstract');
        }

        return $readings;
    }
}
