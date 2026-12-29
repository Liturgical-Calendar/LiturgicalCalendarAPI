<?php

namespace LiturgicalCalendar\Api\Models;

use LiturgicalCalendar\Api\Models\RegionalData\NationalData\LitCalItemCreateNewMobile;
use LiturgicalCalendar\Api\Models\RegionalData\DiocesanData\DiocesanLitCalItemCreateNewMobile;

abstract class LiturgicalEventData extends AbstractJsonSrcData
{
    public protected(set) string $event_key;

    public string $name;

    protected function __construct(string $event_key)
    {
        $this->event_key = $event_key;
    }

    /**
     * @return bool Whether the liturgical event is an instance of a mobile event (i.e. can fall on different days, since it is relative to another date or liturgical event).
     */
    public function isMobile(): bool
    {
        return ( $this instanceof LitCalItemCreateNewMobile || $this instanceof DiocesanLitCalItemCreateNewMobile );
    }

    /**
     * Check whether a given month value is valid.
     *
     * @param int $month The month value to check.
     *
     * @return bool Whether the month value is valid. A month value is valid if it is between 1 and 12 (inclusive).
     */
    protected static function isValidMonthValue(int $month): bool
    {
        return $month > 0 && $month < 13;
    }

    /**
     * Checks whether a given day value is valid for a given month.
     *
     * A day value is valid for a given month if it is between 1 and the number of days in the month (inclusive).
     * @param int $month The month value to check against.
     * @param int $day The day value to check.
     * @return bool Whether the day value is valid for the given month.
     */
    protected static function isValidDayValueForMonth(int $month, int $day): bool
    {
        switch ($month) {
            case 2:
                // February
                return $day > 0 && $day < 29;
            case 1:
            case 3:
            case 5:
            case 7:
            case 8:
            case 10:
            case 12:
                // January, March, May, July, August, October, December
                return $day > 0 && $day < 32;
            default:
                // September, April, June, November
                return $day > 0 && $day < 31;
        }
    }

    /**
     * Reads the optional `only_where_applicable` property of a createNew row: true for a celebration kept only in the
     * churches it concerns, such as the anniversary of the dedication of churches whose date is unknown.
     *
     * Presence is asked separately from the value, so that an explicit `null`, which the source schemas refuse, is not
     * mistaken for an absent property.
     *
     * @param bool $present Whether the row has the property at all.
     * @param mixed $value The value of the property; ignored when the row does not have it.
     * @return bool Whether the celebration is kept only where it applies; false when the property is absent.
     * @throws \ValueError If the property is present and is not a boolean, `null` included.
     */
    protected static function onlyWhereApplicableFrom(bool $present, mixed $value): bool
    {
        if (false === $present) {
            return false;
        }
        if (false === is_bool($value)) {
            throw new \ValueError('invalid only_where_applicable: expected a boolean');
        }
        return $value;
    }

    /**
     * Reads the optional `name_key` property of a row: the key, in the calendar's i18n files, of the name the row
     * gives its event, when it is not the event_key (#1331).
     *
     * @param mixed $value The value of the property, or null when the row does not have it.
     * @return string|null The key, or null when the row has none.
     * @throws \ValueError If the property is present and is not a string.
     */
    protected static function nameKeyFrom(mixed $value): ?string
    {
        if (null !== $value && false === is_string($value)) {
            throw new \ValueError('`name_key` must be a string');
        }
        return $value;
    }

    /**
     * @param \stdClass $data
     * @return static
     */
    abstract protected static function fromObjectInternal(\stdClass $data): static;

    abstract protected static function fromArrayInternal(array $data): static;
}
