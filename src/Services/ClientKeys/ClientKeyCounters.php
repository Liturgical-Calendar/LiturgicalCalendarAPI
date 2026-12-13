<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

interface ClientKeyCounters
{
    /**
     * Count one request against a website for the current hour.
     *
     * @return int|null The hourly count including this request, or null when counting is unavailable.
     */
    public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int;

    /** Record one use of a client key on a website for the day. A no-op when counting is unavailable. */
    public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void;
}
