<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Jobs\Catalog;

use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Api\Services\Jobs\Job;
use LiturgicalCalendar\Api\Services\Jobs\JobContext;

/**
 * Interval job: deletes `api_request` rows from `audit_log`. They carry a client IP and are no longer written, but
 * a rollback to an older release writes them again, and a later forward deploy would not rerun the migration that
 * deleted them. It has its own schedule and timeout so a stuck usage flush cannot keep it from running.
 *
 * The delete is bounded (statement and lock timeouts) and waits for the migration: `audit_purged=skipped` means
 * `usage_daily` does not exist yet. A timeout or failure is reported as `audit_purged=unknown` and fails the run.
 */
final class ApiRequestAuditPurgeJob implements Job
{
    public function __construct(private readonly UsageRepository $usage)
    {
    }

    public function run(JobContext $context): void
    {
        try {
            $purged = $this->usage->purgeApiRequestAudit();
        } catch (\Throwable $e) {
            $context->say('api-request-audit-purge audit_purged=unknown');

            throw $e;
        }
        $context->say('api-request-audit-purge audit_purged=' . ( $purged ?? 'skipped' ));
    }
}
