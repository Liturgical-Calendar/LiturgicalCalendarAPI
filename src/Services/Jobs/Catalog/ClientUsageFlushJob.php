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
        $rows      = null;
        $usageRows = 0;
        try {
            $rows = $this->flusher->flush();
        } catch (\Throwable $e) {
            $first = $e;
        }
        try {
            $usageRows = $this->usageFlusher === null ? 0 : $this->usageFlusher->flush();
        } catch (\Throwable $e) {
            $first   ??= $e;
            $usageRows = null;
        }
        // A flusher that threw lost its row count, though some days may have committed first: say so as "unknown".
        $context->say(sprintf(
            'client-usage-flush rows=%s skipped=%d usage_rows=%s usage_skipped=%d',
            $rows ?? 'unknown',
            $this->flusher->skipped(),
            $usageRows ?? 'unknown',
            $this->usageFlusher?->skipped() ?? 0
        ));
        if ($first !== null) {
            throw $first;
        }
    }
}
