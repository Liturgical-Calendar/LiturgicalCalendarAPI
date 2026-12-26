<?php

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\MessageKind;

/**
 * One message of the `/calendar` response: its text, what it is about, when, and which celebrations it concerns.
 */
final class CalendarMessage implements \JsonSerializable
{
    public readonly ?DateTime $date;

    /**
     * The celebration the message is about first, then the one that causes it; no duplicates.
     *
     * @var list<string>
     */
    public readonly array $eventKeys;

    /**
     * @param MessageKind $kind What the message is about.
     * @param string $text The translated text.
     * @param ?DateTime $date The date the message is about, if any; it is cloned.
     * @param string[] $eventKeys The keys of the celebrations concerned.
     * @param ?string $appliesWhile The key of the celebration the message adds: the message is dropped when that
     *                              celebration is not in the calendar on `$date`. Never serialized.
     */
    public function __construct(
        public readonly MessageKind $kind,
        public readonly string $text,
        ?DateTime $date = null,
        array $eventKeys = [],
        public readonly ?string $appliesWhile = null
    ) {
        $this->date      = null === $date ? null : clone $date;
        $this->eventKeys = array_values(array_unique($eventKeys));
    }

    /**
     * The date is given in UTC as RFC 3339, like the `litcal` dates, and is absent when the message has none.
     *
     * @return array{text:string,kind:string,date?:string,event_keys:list<string>}
     */
    public function jsonSerialize(): array
    {
        $json = [
            'text' => $this->text,
            'kind' => $this->kind->value
        ];

        if (null !== $this->date) {
            $json['date'] = ( clone $this->date )->setTimezone(new \DateTimeZone('UTC'))->format('c');
        }

        $json['event_keys'] = $this->eventKeys;

        return $json;
    }
}
