<?php

namespace LiturgicalCalendar\Api\Enum;

/**
 * When a calendar celebrates a solemnity that has a fixed date, such as the Assumption or All Saints (#1151).
 */
enum SundayTransfer: string
{
    use EnumToArrayTrait;

    case FIXED_DATE = 'FIXED_DATE';

    /** On the Sunday after its date, or on its date when that is a Sunday. */
    case SUNDAY_AFTER = 'SUNDAY_AFTER';

    /**
     * The day on which the solemnity is celebrated, given its fixed date.
     */
    public function dateFor(\DateTimeInterface $fixedDate): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromInterface($fixedDate);
        return $this === self::FIXED_DATE ? $date : $date->add(new \DateInterval('P' . ( 7 - (int) $date->format('N') ) . 'D'));
    }
}
