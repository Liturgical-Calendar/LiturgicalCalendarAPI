<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar\Precedence;

use LiturgicalCalendar\Api\DateTime;
use LiturgicalCalendar\Api\Enum\LitGrade;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEvent;
use LiturgicalCalendar\Api\Models\Calendar\LiturgicalEventCollection;

/**
 * Decides, by the Table of Liturgical Days, what the proper celebrations of a layer (a wider region or a nation) do to
 * the rest of one day of the Roman calendar.
 *
 * It only decides: {@see RomanDaySettler::settle()} returns a list of {@see SettleAction} and never changes the
 * collection. The rules are applied in this order, each one to what the earlier ones left:
 *
 * 1. a proper feast on a Sunday of Ordinary Time or Christmas Time, or on a feast of the Lord that is not proper, is
 *    omitted;
 * 2. a proper solemnity replaces a Sunday of Ordinary Time or Christmas Time, or a feast of the Lord that is not proper;
 * 3. when the highest remaining rank is a feast or above, every memorial, optional memorial and commemoration is
 *    suppressed by the highest-ranking celebration;
 * 4. when the highest remaining rank is a memorial or above, every weekday gives way to the highest-ranking
 *    celebration.
 *
 * A day that holds no proper celebration is left alone. A celebration kept only where it applies
 * ({@see LiturgicalEvent::$only_where_applicable}) is ignored entirely: it is never acted on and never acts on anything.
 * A Sunday of Advent, Lent or Easter is never touched: it is graded higher than a feast of the Lord, so rules 1 and 2
 * never see it.
 *
 * **Sundays of Ordinary Time and Christmas Time** are the temporale Sundays proper: a celebration on a Sunday whose key
 * is `OrdSunday<n>` or `Christmas2`. The Holy Family and the Baptism of the Lord also keep a Sunday, but they are
 * feasts of the Lord of the General Roman Calendar, so rule 2 replaces them as feasts of the Lord, and rule 1 omits a
 * feast on them all the same.
 *
 * **Weekdays** are the celebrations graded `WEEKDAY`. A privileged weekday (Advent from 17 December, the Octave of
 * Christmas, Lent) is protected upstream: a proper memorial on it is reduced to a commemoration, which has no rank, so
 * rule 4 never reaches it.
 */
final class RomanDaySettler
{
    public function __construct(private readonly LiturgicalEventCollection $cal)
    {
    }

    /**
     * @param DateTime $date The day to settle.
     * @param list<string> $properKeys The keys of the celebrations the layer created or changed.
     * @return list<SettleAction> The decisions, in rule order.
     */
    public function settle(DateTime $date, array $properKeys): array
    {
        /** @var array<string,LiturgicalEvent> $remaining */
        $remaining = array_filter(
            $this->cal->getCalEventsFromDate($date),
            static fn (LiturgicalEvent $event): bool => false === $event->only_where_applicable
        );

        $proper = array_filter(
            $remaining,
            static fn (LiturgicalEvent $event, string $key): bool => in_array($key, $properKeys, true),
            ARRAY_FILTER_USE_BOTH
        );
        if (count($proper) === 0) {
            return [];
        }

        $isSunday = LiturgicalEventCollection::dateIsSunday($date);

        $sundays         = array_filter(
            $remaining,
            static fn (LiturgicalEvent $event, string $key): bool => $isSunday && self::isSundayOfOrdinaryOrChristmasTime($key),
            ARRAY_FILTER_USE_BOTH
        );
        $feastsOfTheLord = array_filter(
            $remaining,
            static fn (LiturgicalEvent $event, string $key): bool => $event->grade === LitGrade::FEAST_LORD
                && false === array_key_exists($key, $sundays)
                && false === in_array($key, $properKeys, true),
            ARRAY_FILTER_USE_BOTH
        );

        $actions = [];

        // Rule 1: a proper feast gives way to a Sunday of Ordinary Time or Christmas Time, or to a feast of the Lord
        $impeding = array_key_first($sundays) ?? array_key_first($feastsOfTheLord);
        if (null !== $impeding) {
            foreach ($proper as $key => $event) {
                if ($event->grade === LitGrade::FEAST) {
                    $actions[] = new SettleAction(SettleOutcome::OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD, $key, $impeding);
                    unset($remaining[$key]);
                }
            }
        }

        // Rule 2: a proper solemnity replaces a Sunday of Ordinary Time or Christmas Time, or a feast of the Lord
        $solemnity = null;
        foreach ($proper as $key => $event) {
            if ($event->grade->value >= LitGrade::SOLEMNITY->value) {
                $solemnity = $key;
                break;
            }
        }
        if (null !== $solemnity) {
            foreach (array_keys($sundays) as $key) {
                $actions[] = new SettleAction(SettleOutcome::SUNDAY_REPLACED_BY_SOLEMNITY, $key, $solemnity);
                unset($remaining[$key]);
            }
            foreach (array_keys($feastsOfTheLord) as $key) {
                $actions[] = new SettleAction(SettleOutcome::FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY, $key, $solemnity);
                unset($remaining[$key]);
            }
        }

        // Rule 3: a feast or higher suppresses memorials, optional memorials and commemorations
        $highest = self::highestRanking($remaining);
        if (null !== $highest && $remaining[$highest]->grade->value >= LitGrade::FEAST->value) {
            foreach ($remaining as $key => $event) {
                if (in_array($event->grade, [LitGrade::MEMORIAL, LitGrade::MEMORIAL_OPT, LitGrade::COMMEMORATION], true)) {
                    $actions[] = new SettleAction(SettleOutcome::MEMORIAL_SUPPRESSED, $key, $highest);
                    unset($remaining[$key]);
                }
            }
        }

        // Rule 4: a memorial or higher removes the weekday
        $highest = self::highestRanking($remaining);
        if (null !== $highest && $remaining[$highest]->grade->value >= LitGrade::MEMORIAL->value) {
            foreach ($remaining as $key => $event) {
                if ($event->grade === LitGrade::WEEKDAY) {
                    $actions[] = new SettleAction(SettleOutcome::WEEKDAY_REMOVED, $key, $highest);
                }
            }
        }

        return $actions;
    }

    /**
     * Whether a key names a temporale Sunday of Ordinary Time or of Christmas Time.
     */
    private static function isSundayOfOrdinaryOrChristmasTime(string $key): bool
    {
        return $key === 'Christmas2' || preg_match('/^OrdSunday[1-9][0-9]*$/', $key) === 1;
    }

    /**
     * The key of the highest-graded celebration, the first of them on a tie; null when there is none.
     *
     * @param array<string,LiturgicalEvent> $events
     */
    private static function highestRanking(array $events): ?string
    {
        $highest = null;
        foreach ($events as $key => $event) {
            if (null === $highest || $event->grade->value > $events[$highest]->grade->value) {
                $highest = $key;
            }
        }
        return $highest;
    }
}
