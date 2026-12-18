<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar\Precedence;

/**
 * One decision of {@see RomanDaySettler}: what happens to the celebration `$eventKey`, and which celebration of the day
 * causes it.
 */
final readonly class SettleAction
{
    /**
     * @param SettleOutcome $outcome    What happens to the celebration.
     * @param string        $eventKey   The celebration acted on.
     * @param string|null   $byEventKey The celebration that causes it.
     */
    public function __construct(
        public SettleOutcome $outcome,
        public string $eventKey,
        public ?string $byEventKey
    ) {
    }
}
