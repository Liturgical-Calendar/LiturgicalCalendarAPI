<?php

namespace LiturgicalCalendar\Api\Enum;

use LiturgicalCalendar\Api\DateTime;

/**
 * The day of Holy Week on which the Chrism Mass (`HolyThursChrism`) is celebrated (#1263).
 *
 * The Roman Missal places it on the morning of Holy Thursday, and allows the bishop to move it to an earlier day close
 * to Easter when it is hard for the clergy and people to gather with him on that day. Only the days of Holy Week from
 * Monday to Thursday are offered. On Monday to Wednesday it is celebrated beside the weekday of Holy Week, which keeps
 * its own Mass.
 */
enum ChrismMass: string
{
    use EnumToArrayTrait;

    case HOLY_THURSDAY = 'HOLY_THURSDAY';

    case HOLY_WEDNESDAY = 'HOLY_WEDNESDAY';

    case HOLY_TUESDAY = 'HOLY_TUESDAY';

    case HOLY_MONDAY = 'HOLY_MONDAY';

    /**
     * How many days before Easter Sunday the day falls.
     */
    public function daysBeforeEaster(): int
    {
        return match ($this) {
            self::HOLY_THURSDAY  => 3,
            self::HOLY_WEDNESDAY => 4,
            self::HOLY_TUESDAY   => 5,
            self::HOLY_MONDAY    => 6,
        };
    }

    /**
     * The day on which the Chrism Mass is celebrated, given Easter Sunday.
     *
     * @param DateTime $easter Easter Sunday.
     */
    public function dateFor(DateTime $easter): DateTime
    {
        $date = clone $easter;
        return $date->sub(new \DateInterval('P' . $this->daysBeforeEaster() . 'D'));
    }
}
