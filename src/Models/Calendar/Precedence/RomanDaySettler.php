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
 * 1. a proper feast, or a proper feast of the Lord, on a Sunday of Ordinary Time or Christmas Time, or on a feast of
 *    the Lord that is not proper, is omitted: all proper feasts rank at n. 8 of the Table, below n. 5 and n. 6;
 * 2. a proper solemnity replaces a Sunday of Ordinary Time or Christmas Time, or a feast of the Lord that is not proper;
 * 3. when the highest remaining rank is a feast or above, every memorial, optional memorial and commemoration is
 *    suppressed by the highest-ranking celebration; when it is an obligatory memorial, every optional memorial and
 *    commemoration is suppressed by it: only optional memorials allow other optional memorials and the weekday beside
 *    them. Two obligatory memorials that meet have already been reduced to optional memorials when the second was
 *    created, so both stay;
 * 4. when the highest remaining rank is a memorial or above, every weekday gives way to the highest-ranking
 *    celebration, except a privileged weekday (n. 9 of the Table: Lent, Advent from 17 December, the Octave of
 *    Christmas), which gives way only to a feast or above (see below).
 *
 * A celebration never omits or replaces itself: a Sunday that a row regrades is proper, and is the Sunday of rule 1 or the
 * Solemnity of rule 2, never also what that rule acts on.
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
 * **Weekdays** are the celebrations graded `WEEKDAY`. A privileged weekday (n. 9) precedes the obligatory memorials
 * (n. 10) and follows the feasts (nn. 5, 7, 8), as the General Roman Calendar has it (`calculateWeekdaysAdvent()`,
 * `calculateWeekdaysChristmasOctave()` and `calculateWeekdaysLent()` create no weekday on the day of a feast): a proper
 * feast or solemnity removes it, and a proper memorial, which upstream is reduced there to a commemoration with no
 * rank, leaves it.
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

        return [
            ...self::omitProperFeasts($proper, $sundays, $feastsOfTheLord, $remaining),
            ...self::replaceBySolemnity($proper, $sundays, $feastsOfTheLord, $remaining),
            ...self::suppressMemorials($remaining),
            ...$this->removeWeekdays($date, $remaining),
        ];
    }

    /**
     * Rule 1: a proper feast, of the Lord or not, gives way to a Sunday of Ordinary Time or Christmas Time, or to a
     * feast of the Lord that is not proper.
     *
     * @param array<string,LiturgicalEvent> $proper
     * @param array<string,LiturgicalEvent> $sundays
     * @param array<string,LiturgicalEvent> $feastsOfTheLord
     * @param array<string,LiturgicalEvent> $remaining What is left of the day; the omitted feasts are taken out.
     * @return list<SettleAction>
     */
    private static function omitProperFeasts(array $proper, array $sundays, array $feastsOfTheLord, array &$remaining): array
    {
        $impeding = array_key_first($sundays) ?? array_key_first($feastsOfTheLord);
        if (null === $impeding) {
            return [];
        }
        $actions = [];
        foreach ($proper as $key => $event) {
            // A Sunday that a row regraded is proper itself, and never omitted for meeting itself
            if ($key !== $impeding && ( $event->grade === LitGrade::FEAST || $event->grade === LitGrade::FEAST_LORD )) {
                $actions[] = new SettleAction(SettleOutcome::OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD, $key, $impeding);
                unset($remaining[$key]);
            }
        }
        return $actions;
    }

    /**
     * Rule 2: a proper solemnity replaces a Sunday of Ordinary Time or Christmas Time, or a feast of the Lord.
     *
     * @param array<string,LiturgicalEvent> $proper
     * @param array<string,LiturgicalEvent> $sundays
     * @param array<string,LiturgicalEvent> $feastsOfTheLord
     * @param array<string,LiturgicalEvent> $remaining What is left of the day; the replaced celebrations are taken out.
     * @return list<SettleAction>
     */
    private static function replaceBySolemnity(array $proper, array $sundays, array $feastsOfTheLord, array &$remaining): array
    {
        $solemnity = array_find_key($proper, static fn (LiturgicalEvent $event): bool => $event->grade->value >= LitGrade::SOLEMNITY->value);
        if (null === $solemnity) {
            return [];
        }
        $actions = [];
        foreach (array_keys($sundays) as $key) {
            // A Sunday regraded to a Solemnity is that Solemnity, and does not replace itself
            if ($key !== $solemnity) {
                $actions[] = new SettleAction(SettleOutcome::SUNDAY_REPLACED_BY_SOLEMNITY, $key, $solemnity);
                unset($remaining[$key]);
            }
        }
        foreach (array_keys($feastsOfTheLord) as $key) {
            $actions[] = new SettleAction(SettleOutcome::FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY, $key, $solemnity);
            unset($remaining[$key]);
        }
        return $actions;
    }

    /**
     * Rule 3: a feast or higher suppresses memorials, optional memorials and commemorations; an obligatory memorial
     * suppresses optional memorials and commemorations.
     *
     * @param array<string,LiturgicalEvent> $remaining What is left of the day; the suppressed celebrations are taken out.
     * @return list<SettleAction>
     */
    private static function suppressMemorials(array &$remaining): array
    {
        $highest = self::highestRanking($remaining);
        if (null === $highest) {
            return [];
        }
        $suppressed = match (true) {
            $remaining[$highest]->grade->value >= LitGrade::FEAST->value => [LitGrade::MEMORIAL, LitGrade::MEMORIAL_OPT, LitGrade::COMMEMORATION],
            $remaining[$highest]->grade === LitGrade::MEMORIAL           => [LitGrade::MEMORIAL_OPT, LitGrade::COMMEMORATION],
            default                                                       => []
        };
        $actions = [];
        foreach ($remaining as $key => $event) {
            if ($key !== $highest && in_array($event->grade, $suppressed, true)) {
                $actions[] = new SettleAction(SettleOutcome::MEMORIAL_SUPPRESSED, $key, $highest);
                unset($remaining[$key]);
            }
        }
        return $actions;
    }

    /**
     * Rule 4: a memorial or higher removes the weekday; only a feast or higher removes a privileged weekday.
     *
     * @param array<string,LiturgicalEvent> $remaining What is left of the day.
     * @return list<SettleAction>
     */
    private function removeWeekdays(DateTime $date, array $remaining): array
    {
        $highest   = self::highestRanking($remaining);
        $threshold = $this->isPrivilegedWeekday($date) ? LitGrade::FEAST : LitGrade::MEMORIAL;
        if (null === $highest || $remaining[$highest]->grade->value < $threshold->value) {
            return [];
        }
        return array_values(array_map(
            static fn (string $key): SettleAction => new SettleAction(SettleOutcome::WEEKDAY_REMOVED, $key, $highest),
            array_keys(array_filter($remaining, static fn (LiturgicalEvent $event): bool => $event->grade === LitGrade::WEEKDAY))
        ));
    }

    /**
     * Whether a day is a privileged weekday (Table of Liturgical Days, n. 9): a weekday of Lent, of Advent from
     * 17 December to 24 December, or within the Octave of Christmas.
     */
    private function isPrivilegedWeekday(DateTime $date): bool
    {
        return $this->cal->inWeekdaysLent($date)
            || $this->cal->inWeekdaysAdventAfterDec17($date)
            || ( $this->cal->inWeekdaysChristmas($date) && (int) $date->format('n') === 12 );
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
