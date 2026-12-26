<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Enum;

/**
 * What a curator note on a liturgical event explains (#1270).
 */
enum EventNoteKind: string
{
    /** The API names the celebration otherwise than the Missal edition in use prints it, following a later source. */
    case NAME_DIFFERS_FROM_MISSAL = 'name_differs_from_missal';
}
