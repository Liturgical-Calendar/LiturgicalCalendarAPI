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

    /** Rows deleted per batch by {@see self::purgeApiRequestAudit()}. */
    public const PURGE_BATCH_SIZE = 5000;

    /** Seconds {@see self::purgeApiRequestAudit()} keeps starting batches; the job's timeout is 60. */
    public const PURGE_BUDGET_SECONDS = 45.0;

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

    /** Whether the migration that introduced the totals (and deleted the `api_request` rows once) has run. */
    public function totalsTableExists(): bool
    {
        $exists = $this->db->query("SELECT to_regclass('public.usage_daily') IS NOT NULL");

        return $exists !== false && $exists->fetchColumn() === true;
    }

    /**
     * Delete `api_request` rows from `audit_log`: they carry the client IP and are no longer written. The migration
     * that introduced the totals deleted them once; this repeats it, so rows an older release wrote during a rollback
     * do not survive a later forward deploy (which would not rerun the migration).
     *
     * Deletes in batches of at most `$batchSize` rows, each in its own short transaction with statement and lock
     * timeouts, so a large backlog makes progress run after run: committed batches stay deleted even if a later one
     * times out. Stops when a batch comes up short, or when `$budgetSeconds` have passed (the rest waits for the next
     * run). Callers that must not delete ahead of the migration check {@see self::totalsTableExists()} first.
     *
     * @param bool  $dryRun  Count the rows instead of deleting them.
     * @param int   $deleted Receives the rows committed so far, kept up to date so a caller can report them when this throws.
     * @return int Rows deleted, or, on a dry run, rows that would be.
     * @throws \Throwable When a statement fails or times out; earlier batches stay deleted.
     */
    public function purgeApiRequestAudit(
        bool $dryRun = false,
        int &$deleted = 0,
        int $batchSize = self::PURGE_BATCH_SIZE,
        float $budgetSeconds = self::PURGE_BUDGET_SECONDS,
        int $statementTimeoutMs = 5000,
        int $lockTimeoutMs = 2000
    ): int {
        $deleted   = 0;
        $batchSize = max(1, $batchSize);
        $deadline  = microtime(true) + $budgetSeconds;

        do {
            $rows     = $this->transactional(function () use ($dryRun, $batchSize, $statementTimeoutMs, $lockTimeoutMs): int {
                $this->db->exec('SET LOCAL statement_timeout = ' . max(1, $statementTimeoutMs));
                $this->db->exec('SET LOCAL lock_timeout = ' . max(1, $lockTimeoutMs));

                if ($dryRun) {
                    $count = $this->db->query("SELECT count(*) FROM audit_log WHERE action = 'api_request'");

                    return $count === false ? 0 : (int) $count->fetchColumn();
                }

                return $this->db->exec(
                    "DELETE FROM audit_log WHERE id IN (SELECT id FROM audit_log WHERE action = 'api_request' LIMIT {$batchSize})"
                ) ?: 0;
            });
            $deleted += $rows;
        } while (!$dryRun && $rows >= $batchSize && microtime(true) < $deadline);

        return $deleted;
    }
}
