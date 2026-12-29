<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\NationalData;

use LiturgicalCalendar\Api\Models\LiturgicalEventData;

final class LitCalItemSetPropertyName extends LiturgicalEventData
{
    /**
     * The key, in the calendar's i18n files, of the name this row gives the event. Null means the event_key itself.
     * A second key lets two rows for one event carry different names in different years (#1331).
     */
    public readonly ?string $name_key;

    private function __construct(string $event_key, string $name, ?string $name_key = null)
    {
        parent::__construct($event_key);
        $this->name     = $name;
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
     * Creates a new instance from an array.
     *
     * The array must have the following keys:
     * - `event_key` (string): The event key.
     * - `name` (string): The new name of the liturgical event.
     * - `name_key` (string, optional): The i18n key of the event's name, if not the event_key.
     *
     * @param array{event_key:string,name:string,name_key?:string} $data The associative array containing the properties of the class.
     * @return static A new instance.
     * @throws \ValueError If the required keys are not present in the array or have invalid values.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('event_key', $data) || false === array_key_exists('name', $data)) {
            throw new \ValueError('`liturgical_event->event_key` and `liturgical_event->name` parameters are required for a `metadata->action` of `setProperty` and when the property is `name`');
        }
        return new static($data['event_key'], $data['name'], static::nameKeyFrom($data['name_key'] ?? null));
    }

    /**
     * Creates an instance of LitCalItemSetPropertyName from an object containing the required properties.
     *
     * The stdClass object must have the following properties:
     * - `event_key` (string): The key of the event.
     * - `name` (string): The new name of the liturgical event.
     * - `name_key` (string, optional): The i18n key of the event's name, if not the event_key.
     *
     * @param \stdClass&object{event_key:string,name:string,name_key?:string} $data The stdClass object containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required properties are not present in the stdClass object or if the properties have invalid types.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'event_key') || false === property_exists($data, 'name')) {
            throw new \ValueError('`liturgical_event->event_key` and `liturgical_event->name` properties are required for a `metadata->action` of `setProperty` and when the property is `name`');
        }
        return new static($data->event_key, $data->name, static::nameKeyFrom($data->name_key ?? null));
    }
}
