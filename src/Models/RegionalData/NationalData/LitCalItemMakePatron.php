<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\NationalData;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\LiturgicalEventData;

final class LitCalItemMakePatron extends LiturgicalEventData
{
    public readonly LitGrade $grade;

    /**
     * The key, in the calendar's i18n files, of the name this row gives the event. Null means the
     * event_key itself. A second key lets two rows for one event carry different names in
     * different years: Italy names St Catherine of Siena its patron from 1939, but a Doctor of the
     * Church only from 1971.
     */
    public readonly ?string $name_key;

    private function __construct(string $event_key, LitGrade $grade, ?string $name_key = null)
    {

        parent::__construct($event_key);

        $this->grade    = $grade;
        $this->name_key = $name_key;
    }

    /**
     * The key under which this row's name is found in the calendar's i18n files.
     */
    public function nameKey(): string
    {
        return $this->name_key ?? $this->event_key;
    }

    /**
     * Creates an instance of LitCalItemMakePatron from a stdClass object.
     *
     * The stdClass object must have the following properties:
     * - event_key (string): The key of the event.
     * - grade (integer): The liturgical grade of the event.
     * - name_key (string, optional): The i18n key of the event's name, if not the event_key.
     *
     * @param \stdClass&object{event_key:string,grade:int,name_key?:string} $data The stdClass object containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required properties are not present in the stdClass object or if the properties have invalid types.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'event_key') || false === property_exists($data, 'grade')) {
            throw new \ValueError('`event_key` and `grade` properties are required');
        }

        $nameKey = property_exists($data, 'name_key') ? $data->name_key : null;
        if (null !== $nameKey && false === is_string($nameKey)) {
            throw new \ValueError('`name_key` must be a string');
        }

        return new static($data->event_key, LitGrade::from($data->grade), $nameKey);
    }

    /**
     * Creates an instance of LitCalItemMakePatron from an associative array.
     *
     * The array must have the following keys:
     * - event_key (string): The key of the event.
     * - grade (integer): The liturgical grade of the event.
     * - name_key (string, optional): The i18n key of the event's name, if not the event_key.
     *
     * @param array{event_key:string,grade:int,name_key?:string} $data The associative array containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required keys are not present in the array or have invalid values.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('event_key', $data) || false === array_key_exists('grade', $data)) {
            throw new \ValueError('`event_key` and `grade` parameters are required');
        }

        $nameKey = $data['name_key'] ?? null;
        if (null !== $nameKey && false === is_string($nameKey)) {
            throw new \ValueError('`name_key` must be a string');
        }

        return new static($data['event_key'], LitGrade::from($data['grade']), $nameKey);
    }
}
