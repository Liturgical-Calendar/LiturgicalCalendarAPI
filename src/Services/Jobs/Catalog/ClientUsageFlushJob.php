<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\ClientUsageFlusher;
use LiturgicalCalendar\Api\Services\Jobs\Job;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;
use LiturgicalCalendar\Api\Services\Usage\DailyHashFlusher;

/**
 * Interval job: flushes per-website client-key usage counts and the daily answered-request totals from Redis into
 * Postgres. With no Redis there are no counts, so it does nothing. Both are flushed even when the first fails; the
 * first failure is then rethrown. After flushing, each run also deletes any
 * `api_request` audit rows, which carry an IP address and are no longer written (a rollback can bring them back).
 */
final class ClientUsageFlushJob implements Job
{
    /** @param ?UsageRepository $usage When given, each run also deletes the `api_request` audit rows (see {@see UsageRepository::purgeApiRequestAudit()}). */
    public function __construct(
        private readonly ?ClientUsageFlusher $flusher,
        private readonly ?DailyHashFlusher $usageFlusher = null,
        private readonly ?UsageRepository $usage = null
    ) {
    }

    public function run(JobContext $context): void
    {
        $first     = null;
        $rows      = null;
        $usageRows = 0;
        if ($this->flusher !== null) {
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
        }

        // Last, so flushing never waits on it. A failure or timeout is reported as unknown; null means the migration has not run.
        $purgedPart = '';
        if ($this->usage !== null) {
            try {
                $purged = $this->usage->purgeApiRequestAudit();
            } catch (\Throwable $e) {
                $first ??= $e;
                $purged = 'unknown';
            }
            $purgedPart = ' audit_purged=' . ( $purged ?? 'skipped' );
        }

        if ($this->flusher === null) {
            $context->say('client-usage-flush: Redis unavailable, nothing flushed' . $purgedPart);
        } else {
            // A flusher that threw lost its row count, though some days may have committed first: say so as "unknown".
            $context->say(sprintf(
                'client-usage-flush rows=%s skipped=%d usage_rows=%s usage_skipped=%d',
                $rows ?? 'unknown',
                $this->flusher->skipped(),
                $usageRows ?? 'unknown',
                $this->usageFlusher?->skipped() ?? 0
            ) . $purgedPart);
        }
        if ($first !== null) {
            throw $first;
        }
    }
}
