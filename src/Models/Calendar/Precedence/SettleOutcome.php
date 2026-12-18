<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Calendar\Precedence;

/**
 * What {@see RomanDaySettler} decides for one celebration of a day.
 */
enum SettleOutcome
{
    /** A proper feast falls on a Sunday of Ordinary Time or Christmas Time, or on a General Calendar feast of the Lord, and is omitted. */
    case OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD;

    /** A Sunday of Ordinary Time or Christmas Time gives way to a proper solemnity. */
    case SUNDAY_REPLACED_BY_SOLEMNITY;

    /** A General Calendar feast of the Lord gives way to a proper solemnity. */
    case FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY;

    /** A memorial, optional memorial or commemoration is impeded by a feast or higher on its day. */
    case MEMORIAL_SUPPRESSED;

    /** A weekday gives way to a memorial or higher on its day. */
    case WEEKDAY_REMOVED;
}
