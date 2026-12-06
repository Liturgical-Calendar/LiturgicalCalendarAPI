<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\Jobs\Job;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;

/**
 * Interval job: flushes per-website client-key usage counts from Redis into Postgres. With no Redis there are
 * no counts, so it does nothing.
 */
final class ClientUsageFlushJob implements Job
{
    public function __construct(private readonly ?ClientUsageFlusher $flusher)
    {
    }

    public function run(JobContext $context): void
    {
        if ($this->flusher === null) {
            $context->say('client-usage-flush: Redis unavailable, nothing flushed');

            return;
        }
        $rows = $this->flusher->flush();
        $context->say(sprintf('client-usage-flush rows=%d skipped=%d', $rows, $this->flusher->skipped()));
    }
}
