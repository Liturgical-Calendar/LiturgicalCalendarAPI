<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Usage;

/** Counts nothing: used when there is no Redis. */
final class NullUsageCounters implements UsageCounters
{
    public function add(UsageSource $source, string $credentialId, string $route, \DateTimeImmutable $now): void
    {
    }
}
