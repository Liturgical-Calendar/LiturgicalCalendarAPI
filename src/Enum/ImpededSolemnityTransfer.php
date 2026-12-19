<?php

namespace LiturgicalCalendar\Api\Enum;

use LiturgicalCalendar\Api\DateTime;

/**
 * Where a national calendar transfers its proper Solemnity that falls on a Sunday of Advent, Lent or Easter
 * (General Norms for the Liturgical Year and the Calendar, n. 5): to the Monday after, as the Norms say, or to the
 * Saturday before, as they said before a change reported in *Notitiae* 25 (1989) 504.
 */
enum ImpededSolemnityTransfer: string
{
    use EnumToArrayTrait;

    case MONDAY_AFTER = 'MONDAY_AFTER';

    case SATURDAY_BEFORE = 'SATURDAY_BEFORE';

    /**
     * The day to which a Solemnity impeded by a Sunday is transferred.
     *
     * @param DateTime $sunday The Sunday that impedes the Solemnity.
     */
    public function dateFor(DateTime $sunday): DateTime
    {
        $date = clone $sunday;
        return $this === self::MONDAY_AFTER ? $date->add(new \DateInterval('P1D')) : $date->sub(new \DateInterval('P1D'));
    }
}
