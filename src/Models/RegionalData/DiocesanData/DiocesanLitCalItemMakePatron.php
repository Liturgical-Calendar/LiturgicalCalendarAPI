<?php

namespace LiturgicalCalendar\Api\Models\RegionalData\DiocesanData;

use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\LiturgicalEventData;

/**
 * A diocesan `makePatron` item: makes a celebration that already exists in the calendar (of the General Roman Calendar
 * or of the nation) the diocese's own patronal celebration, with the diocese's name for it and, when the diocese ranks
 * it differently, its own grade.
 *
 * The same celebration is not a conflict: a diocese whose patron is a celebration of the General Roman Calendar or of
 * its nation names that celebration, rather than creating a second one on the same day.
 *
 * Diocesan calendars keep their names in the per-locale i18n tree, keyed by the `event_key` this item targets;
 * `DiocesanData::setNames()` stamps the inherited `$name` property from it. A name is given only when the diocese adds a
 * title of its own (such as "patron of the diocese"); without one, `$name` is empty and the celebration keeps its name.
 */
final class DiocesanLitCalItemMakePatron extends LiturgicalEventData
{
    public readonly LitGrade $grade;

    private function __construct(string $event_key, LitGrade $grade)
    {
        if ($grade === LitGrade::HIGHER_SOLEMNITY) {
            throw new \ValueError('A diocesan patronal celebration cannot have grade HIGHER_SOLEMNITY');
        }
        parent::__construct($event_key);
        $this->grade = $grade;
    }

    /**
     * Whether the diocese gives the celebration a name of its own; if not, it keeps the name it has.
     */
    public function hasOwnName(): bool
    {
        return isset($this->name) && '' !== $this->name;
    }

    /**
     * @param \stdClass&object{event_key:string,grade:int} $data
     * @return static
     * @throws \ValueError if `event_key` or `grade` is missing.
     */
    protected static function fromObjectInternal(\stdClass $data): static
    {
        if (false === property_exists($data, 'event_key') || false === property_exists($data, 'grade')) {
            throw new \ValueError('`liturgical_event->event_key` and `liturgical_event->grade` are required for a `metadata->action` of `makePatron`');
        }
        return new static($data->event_key, LitGrade::from($data->grade));
    }

    /**
     * @param array{event_key:string,grade:int} $data
     * @return static
     * @throws \ValueError if `event_key` or `grade` is missing.
     */
    protected static function fromArrayInternal(array $data): static
    {
        if (false === array_key_exists('event_key', $data) || false === array_key_exists('grade', $data)) {
            throw new \ValueError('`liturgical_event->event_key` and `liturgical_event->grade` are required for a `metadata->action` of `makePatron`');
        }
        return new static($data['event_key'], LitGrade::from($data['grade']));
    }
}
