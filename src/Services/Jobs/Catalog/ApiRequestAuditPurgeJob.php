<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\Jobs\DestructiveJob;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;

/**
 * Destructive interval job: deletes `api_request` rows from `audit_log`. They carry a client IP and are no longer
 * written, but a rollback to an older release writes them again, and a later forward deploy would not rerun the
 * migration that deleted them. It has its own schedule and timeout so a stuck usage flush cannot keep it from running.
 *
 * It deletes rows, so it is a {@see DestructiveJob}: `--dry-run` counts them and deletes nothing, and the preflight
 * refuses until the migration has run (`usage_daily` exists), so code deployed ahead of it never deletes what the
 * migration has not taken over. It deletes in bounded batches (see {@see UsageRepository::purgeApiRequestAudit()}), so a large backlog is cleared over
 * several runs; a timeout fails the run but keeps the batches already committed.
 */
final class ApiRequestAuditPurgeJob implements DestructiveJob
{
    public function __construct(private readonly UsageRepository $usage, private readonly int $batchSize = UsageRepository::PURGE_BATCH_SIZE)
    {
    }

    public function preflight(): ?string
    {
        return $this->usage->totalsTableExists() ? null : 'usage_daily does not exist yet (migration not run)';
    }

    /** @throws \Throwable When a batch fails or times out, after saying how many rows earlier batches deleted. */
    public function run(JobContext $context): void
    {
        $deleted = 0;
        try {
            $count = $this->usage->purgeApiRequestAudit($context->dryRun, $deleted, $this->batchSize);
        } catch (\Throwable $e) {
            $context->say(sprintf('api-request-audit-purge failed deleted=%d', $deleted));

            throw $e;
        }

        $context->say(
            $context->dryRun
                ? sprintf('api-request-audit-purge dry_run would_delete=%d', $count)
                : sprintf('api-request-audit-purge deleted=%d', $count)
        );
    }
}
