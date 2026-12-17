<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use PDO;

/**
 * Daily request totals per caller kind, credential and route (`usage_daily`). Carries no IP address.
 */
class UsageRepository
{
    use TransactionalTrait;

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    /** Add `$count` to the total for the day, source, credential and route, creating the row when new. */
    public function add(string $day, UsageSource $source, string $credentialId, string $route, int $count): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO usage_daily (day, source, credential_id, route, requests)
             VALUES (CAST(:day AS date), :source, :credential_id, :route, :count)
             ON CONFLICT (day, source, credential_id, route)
             DO UPDATE SET requests = usage_daily.requests + EXCLUDED.requests'
        );
        $stmt->bindValue('day', $day);
        $stmt->bindValue('source', $source->value);
        $stmt->bindValue('credential_id', $credentialId);
        $stmt->bindValue('route', $route);
        $stmt->bindValue('count', $count, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * Delete `api_request` rows from `audit_log`: they carry the client IP and are no longer written. The migration
     * that introduced the totals deleted them once; this repeats it, so rows an older release wrote during a rollback
     * do not survive a later forward deploy (which would not rerun the migration).
     *
     * @return int Rows deleted.
     */
    public function purgeApiRequestAudit(): int
    {
        return $this->db->exec("DELETE FROM audit_log WHERE action = 'api_request'") ?: 0;
    }
}
