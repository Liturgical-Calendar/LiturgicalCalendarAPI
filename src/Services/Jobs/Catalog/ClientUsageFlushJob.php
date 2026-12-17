<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\Jobs\Job;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;
use LiturgicalCalendar\Api\Services\Usage\DailyHashFlusher;

/**
 * Interval job: flushes per-website client-key usage counts and the daily answered-request totals from Redis into
 * Postgres. With no Redis there are no counts, so it does nothing. Both are flushed even when the first fails; the
 * first failure is then rethrown.
 */
final class ClientUsageFlushJob implements Job
{
    public function __construct(private readonly ?ClientUsageFlusher $flusher, private readonly ?DailyHashFlusher $usageFlusher = null)
    {
    }

    public function run(JobContext $context): void
    {
        if ($this->flusher === null) {
            $context->say('client-usage-flush: Redis unavailable, nothing flushed');

            return;
        }
        $first     = null;
        $rows      = 0;
        $usageRows = 0;
        try {
            $rows = $this->flusher->flush();
        } catch (\Throwable $e) {
            $first = $e;
        }
        try {
            $usageRows = $this->usageFlusher?->flush() ?? 0;
        } catch (\Throwable $e) {
            $first ??= $e;
        }
        $context->say(sprintf(
            'client-usage-flush rows=%d skipped=%d usage_rows=%d usage_skipped=%d',
            $rows,
            $this->flusher->skipped(),
            $usageRows,
            $this->usageFlusher?->skipped() ?? 0
        ));
        if ($first !== null) {
            throw $first;
        }
    }
}
