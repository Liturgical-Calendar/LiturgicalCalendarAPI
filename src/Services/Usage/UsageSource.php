<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Usage;

/** Who made an answered request: the kind of caller, not the person. */
enum UsageSource: string
{
    case PROJECT      = 'project';
    case SYSTEM       = 'system';
    case CLIENT       = 'client';
    case SUBSCRIPTION = 'subscription';
    case ANONYMOUS    = 'anonymous';
}
