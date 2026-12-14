<?php

namespace LiturgicalCalendar\Api\Models\Decrees;

use LiturgicalCalendar\Api\Enum\GrammaticalGender;
use LiturgicalCalendar\Api\Models\Calendar\LitCommons;

final class DecreeItemMakeDoctor extends DecreeEventData
{
    public readonly LitCommons $common;

    /**
     * The saint's grammatical gender, so that the Doctor message agrees with it in gendered languages (#1109).
     */
    public readonly GrammaticalGender $gender;

    private function __construct(string $event_key, string $name, string $calendar, LitCommons $common, GrammaticalGender $gender)
    {

        parent::__construct($event_key, $calendar);
        $this->name   = $name;
        $this->common = $common;
        $this->gender = $gender;
    }

    /**
     * Creates an instance of LitCalItemMakePatron from a stdClass object.
     *
     * The stdClass object must have the following properties:
     * - event_key (string): The key of the event.
     * - common (array): The liturgical common of the event.
     * - gender (string): The saint's grammatical gender, `feminine` or `masculine`.
     *
     * @param \stdClass&object{event_key:string,name:string,calendar:string,common:string[],gender:string} $data The stdClass object containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required properties are not present in the stdClass object or if the properties have invalid types.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        $required_properties = ['event_key', 'name', 'calendar', 'common', 'gender'];
        $current_properties  = array_keys(get_object_vars($data));
        $missing_properties  = array_diff($required_properties, $current_properties);

        if (!empty($missing_properties)) {
            throw new \ValueError(sprintf(
                'The following properties are required: %s. Found properties: %s',
                implode(', ', $missing_properties),
                implode(', ', $current_properties)
            ));
        }

        $commons = LitCommons::create($data->common);

        if (false === $commons instanceof LitCommons) {
            throw new \ValueError('`$common` must be an array of LitCommon enum cases, of LitCommon values, or of LitMassVariousNeeds instances');
        }

        $gender = GrammaticalGender::tryFrom($data->gender);
        if (null === $gender) {
            throw new \ValueError('`gender` must be one of: ' . implode(', ', GrammaticalGender::values()));
        }

        return new static(
            $data->event_key,
            $data->name,
            $data->calendar,
            $commons,
            $gender
        );
    }

    /**
     * Creates an instance of LitCalItemMakePatron from an associative array.
     *
     * The array must have the following keys:
     * - event_key (string): The key of the event.
     * - name (string): The name of the event.
     * - calendar (string): The calendar of the event.
     * - common (array): The liturgical common of the event.
     * - gender (string): The saint's grammatical gender, `feminine` or `masculine`.
     *
     * @param array{event_key:string,name:string,calendar:string,common:string[],gender:string} $data The associative array containing the properties of the class.
     * @return static The newly created instance.
     * @throws \ValueError if the required keys are not present in the array or have invalid values.
     */
    protected static function fromArrayInternal(array $data): static
    {
        $required_properties = ['event_key', 'name', 'calendar', 'common', 'gender'];
        $current_properties  = array_keys($data);
        $missing_properties  = array_diff($required_properties, $current_properties);

        if (!empty($missing_properties)) {
            throw new \ValueError(sprintf(
                'The following properties are required: %s. Found properties: %s',
                implode(', ', $missing_properties),
                implode(', ', $current_properties)
            ));
        }

        $commons = LitCommons::create($data['common']);

        if (false === $commons instanceof LitCommons) {
            throw new \ValueError('`$common` must be an array of LitCommon enum cases, of LitCommon values, or of LitMassVariousNeeds instances');
        }

        $gender = GrammaticalGender::tryFrom($data['gender']);
        if (null === $gender) {
            throw new \ValueError('`gender` must be one of: ' . implode(', ', GrammaticalGender::values()));
        }

        return new static(
            $data['event_key'],
            $data['name'],
            $data['calendar'],
            $commons,
            $gender
        );
    }
}
