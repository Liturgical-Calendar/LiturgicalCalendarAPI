<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar\Precedence;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\MessageKind;
use LiturgicalCalendar\Api\LocaleDateFormatter;
use LiturgicalCalendar\Api\Models\Calendar\CalendarMessage;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;
use LiturgicalCalendar\Api\Params\CalendarParams;

/**
 * Carries the handler's shared mutable state into a PrecedenceResolver so the
 * extracted computation behaves identically to the inline version.
 *
 * The message sink is passed by reference so that any message appended by a
 * resolver lands in the handler's own `$this->Messages` array, in the exact same
 * order it would have been emitted by the original inline code.
 */
final class PrecedenceContext
{
    /**
     * @param list<CalendarMessage> $messages message sink held by reference so that
     *                                     appends land in the handler's own
     *                                     collection in emission order
     */
    public function __construct(
        public readonly LiturgicalEventCollection $cal,
        public readonly CalendarParams $params,
        public readonly LocaleDateFormatter $localeDateFormatter,
        public array &$messages
    ) {
    }

    /**
     * Adds a message to the handler's messages, as the handler's own `message()` does.
     *
     * @param MessageKind $kind What the message is about.
     * @param string $text The message.
     * @param ?DateTime $date The day the message is about, if any.
     * @param string[] $eventKeys The keys of the celebrations the message is about.
     * @param ?string $appliesWhile For a message that says a celebration has been added, the key of the celebration.
     */
    public function addMessage(MessageKind $kind, string $text, ?DateTime $date = null, array $eventKeys = [], ?string $appliesWhile = null): void
    {
        $this->messages[] = new CalendarMessage($kind, $text, $date, $eventKeys, $appliesWhile);
    }
}
