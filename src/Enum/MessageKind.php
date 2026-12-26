<?php

namespace LiturgicalCalendar\Api\Enum;

/**
 * What a message of the `/calendar` response is about. The values are the JSON values.
 */
enum MessageKind: string
{
    use EnumToArrayTrait;

    /** A celebration is added by a missal, a decree or a calendar layer. */
    case ADDED = 'added';

    /** A celebration is transferred or anticipated, by a rule, a row, a decree or a setting. */
    case MOVED = 'moved';

    /** A celebration is suppressed, superseded, omitted, impeded without transfer, or not kept on a day. */
    case SUPPRESSED = 'suppressed';

    /** A celebration that would have been suppressed is kept. */
    case REINSTATED = 'reinstated';

    /** Two celebrations meet and one or both are reduced, or the case is referred to the Dicastery or the Conference. */
    case COINCIDING = 'coinciding';

    /** The grade of a celebration is changed. */
    case GRADE_CHANGED = 'grade_changed';

    /** The name of a celebration is changed. */
    case RENAMED = 'renamed';

    /** A row of a calendar could not be applied in this year. */
    case NOT_APPLIED = 'not_applied';

    /** A setting of the calendar shapes the year. */
    case SETTINGS = 'settings';

    /** The source data is wrong or inconsistent. */
    case DATA_ISSUE = 'data_issue';

    /** Anything else about the calendar as a whole. */
    case INFO = 'info';
}
