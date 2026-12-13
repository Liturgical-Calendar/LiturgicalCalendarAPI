<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Repositories;

/**
 * `transactional()` for a repository holding its connection in `$this->db`.
 *
 * Repositories built without an explicit PDO all share `Connection::getInstance()`, so a transaction opened through
 * one of them also covers the statements of the others: an admin mutation and its audit_log row commit together.
 */
trait TransactionalTrait
{
    /**
     * Run `$fn` inside one transaction on this repository's connection: committed when it returns, rolled back
     * (and the exception rethrown) when it throws. When the connection is already in a transaction, `$fn` joins it
     * and the caller keeps ownership of the commit.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function transactional(callable $fn): mixed
    {
        return $this->db->inTransaction() ? $fn() : $this->inNewTransaction($fn);
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function inNewTransaction(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $fn();
            $this->db->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
