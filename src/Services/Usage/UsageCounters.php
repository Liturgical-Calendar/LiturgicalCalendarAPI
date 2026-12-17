<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Usage;

interface UsageCounters
{
    /**
     * Count one answered request. Never throws: counting must not affect the response.
     *
     * @param string $credentialId The key's UUID for project, system and client; '' for subscription and anonymous.
     * @param string $route        The first path segment's route name (see UsageCountingMiddleware).
     */
    public function add(UsageSource $source, string $credentialId, string $route, \DateTimeImmutable $now): void;
}
