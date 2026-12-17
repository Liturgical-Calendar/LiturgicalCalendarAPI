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
     * Does nothing until that migration has run (`usage_daily` exists), so code deployed ahead of it never deletes
     * what the migration has not taken over. Runs in a transaction with short statement and lock timeouts, so a
     * blocked DELETE fails fast.
     *
     * @return ?int Rows deleted; null when skipped because the migration has not run.
     * @throws \Throwable When the DELETE fails or times out.
     */
    public function purgeApiRequestAudit(int $statementTimeoutMs = 5000, int $lockTimeoutMs = 2000): ?int
    {
        $exists = $this->db->query("SELECT to_regclass('public.usage_daily') IS NOT NULL");
        if ($exists === false || $exists->fetchColumn() !== true) {
            return null;
        }

        return $this->transactional(function () use ($statementTimeoutMs, $lockTimeoutMs): int {
            $this->db->exec('SET LOCAL statement_timeout = ' . max(1, $statementTimeoutMs));
            $this->db->exec('SET LOCAL lock_timeout = ' . max(1, $lockTimeoutMs));

            return $this->db->exec("DELETE FROM audit_log WHERE action = 'api_request'") ?: 0;
        });
    }
}
