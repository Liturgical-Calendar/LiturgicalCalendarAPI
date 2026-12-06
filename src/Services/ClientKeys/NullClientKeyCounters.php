<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

/** Used without Redis: no per-site ceiling and no usage counts. */
final class NullClientKeyCounters implements ClientKeyCounters
{
    public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int
    {
        return null;
    }

    public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void
    {
    }
}
