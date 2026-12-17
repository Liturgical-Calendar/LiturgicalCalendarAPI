<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Every client key each website has been seen with (`installation_client_keys`), and an index on the day of the daily
 * request counts.
 *
 * The admin statistics count a website under every component it used. Reading that from the daily counts scanned all of
 * them on every load, and missed keys used only between the first and the latest when Redis (which feeds the daily
 * counts) is unavailable. This table is written when a website is registered, touched, or counted, so it holds every
 * key without Redis and stays as small as the set of website and key pairs.
 *
 * The backfill takes each website's first and latest key and every key in its daily counts. Every statement is
 * idempotent, so a re-run changes nothing.
 */
final class Version20261206140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record every client key a website was seen with; index daily counts by day (#1090)';
    }

    public function preUp(Schema $schema): void
    {
        $this->abortIf(!( $this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ), 'This migration targets PostgreSQL only.');
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE IF NOT EXISTS installation_client_keys (
                installation_id UUID NOT NULL REFERENCES installations(id) ON DELETE CASCADE,
                client_key_id UUID NOT NULL REFERENCES client_keys(id),
                PRIMARY KEY (installation_id, client_key_id)
            )
            SQL);
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_installation_client_keys_key ON installation_client_keys (client_key_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_installation_usage_daily_day ON installation_usage_daily (day)');

        $this->addSql(<<<'SQL'
            INSERT INTO installation_client_keys (installation_id, client_key_id)
            SELECT id, first_client_key_id FROM installations
            UNION
            SELECT id, last_client_key_id FROM installations
            UNION
            SELECT DISTINCT installation_id, client_key_id FROM installation_usage_daily
            ON CONFLICT DO NOTHING
            SQL);

        $this->addSql("COMMENT ON TABLE installation_client_keys IS 'Every client key each installation was seen with'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_installation_usage_daily_day');
        $this->addSql('DROP TABLE IF EXISTS installation_client_keys');
    }
}
