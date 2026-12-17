<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Daily request totals (#630): `usage_daily` counts answered requests per day, caller kind, credential and route. It
 * holds no IP address and has no foreign key, so deleting a key keeps its totals. The per-request `api_request` rows
 * in `audit_log`, which carried the client IP, are deleted: the totals replace them.
 */
final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add usage_daily and delete api_request audit rows (#630)';
    }

    public function preUp(Schema $schema): void
    {
        $this->abortIf(!( $this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ), 'This migration targets PostgreSQL only.');
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE usage_daily (
                day DATE NOT NULL,
                source VARCHAR(16) NOT NULL CHECK (source IN ('project', 'system', 'client', 'subscription', 'anonymous')),
                credential_id VARCHAR(36) NOT NULL DEFAULT '',
                route VARCHAR(40) NOT NULL,
                requests BIGINT NOT NULL DEFAULT 0,
                PRIMARY KEY (day, source, credential_id, route)
            )
            SQL);
        $this->addSql("COMMENT ON TABLE usage_daily IS 'Answered requests per day, caller kind, credential and route; no IP address, no foreign key'");

        $this->addSql("DELETE FROM audit_log WHERE action = 'api_request'");
    }

    /**
     * Drops the table. The `api_request` audit rows deleted by up() do not come back.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS usage_daily');
    }
}
