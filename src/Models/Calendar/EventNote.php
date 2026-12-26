<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar;

use LiturgicalCalendar\Api\Enum\EventNoteKind;

/**
 * A curator note on a liturgical event (#1270): where the API departs from the national Missal edition in use, what it
 * follows instead. Written in the edition's language.
 */
final readonly class EventNote implements \JsonSerializable
{
    public function __construct(
        public EventNoteKind $kind,
        public string $text,
        public string $sourceLabel,
        public ?string $sourceRegisterId,
        public string $missal
    ) {
    }

    /**
     * @return array{kind:string,text:string,source:array{label:string,register_id?:string},missal:string}
     */
    public function jsonSerialize(): array
    {
        $source = ['label' => $this->sourceLabel];
        if ($this->sourceRegisterId !== null) {
            $source['register_id'] = $this->sourceRegisterId;
        }
        return [
            'kind'   => $this->kind->value,
            'text'   => $this->text,
            'source' => $source,
            'missal' => $this->missal,
        ];
    }
}
