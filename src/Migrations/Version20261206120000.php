<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Public client keys (#1090): `client_keys` holds the keys (stored as SHA-256 hash plus a display prefix),
 * `installations` the websites seen using them (one row per normalized host), `installation_origins` the
 * distinct browser Origins behind each website, and `installation_usage_daily` per-day request counts.
 */
final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add client key and installation tables (#1090)';
    }

    public function preUp(Schema $schema): void
    {
        $this->abortIf(!( $this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ), 'This migration targets PostgreSQL only.');
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE client_keys (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                key_hash VARCHAR(64) NOT NULL UNIQUE,
                key_prefix VARCHAR(20) NOT NULL,
                environment VARCHAR(4) NOT NULL CHECK (environment IN ('live', 'test')),
                component VARCHAR(100) NOT NULL,
                component_version VARCHAR(50) NOT NULL,
                notes TEXT,
                is_active BOOLEAN NOT NULL DEFAULT TRUE,
                registration_cap_per_hour INTEGER,
                created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                created_by VARCHAR(255) NOT NULL,
                revoked_at TIMESTAMPTZ,
                revoked_by VARCHAR(255),
                revoked_reason TEXT
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE installations (
                id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
                host VARCHAR(255) NOT NULL UNIQUE,
                first_client_key_id UUID NOT NULL REFERENCES client_keys(id),
                last_client_key_id UUID NOT NULL REFERENCES client_keys(id),
                first_seen_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                last_seen_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                is_blocked BOOLEAN NOT NULL DEFAULT FALSE,
                blocked_at TIMESTAMPTZ,
                blocked_by VARCHAR(255),
                blocked_reason TEXT
            )
            SQL);
        $this->addSql('CREATE INDEX idx_installations_first_key ON installations (first_client_key_id, first_seen_at)');
        $this->addSql('CREATE INDEX idx_installations_blocked_host ON installations (host) WHERE is_blocked');

        $this->addSql(<<<'SQL'
            CREATE TABLE installation_origins (
                installation_id UUID NOT NULL REFERENCES installations(id) ON DELETE CASCADE,
                origin VARCHAR(300) PRIMARY KEY,
                first_seen_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                last_seen_at TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);
        $this->addSql('CREATE INDEX idx_installation_origins_installation ON installation_origins (installation_id)');

        $this->addSql(<<<'SQL'
            CREATE TABLE installation_usage_daily (
                installation_id UUID NOT NULL REFERENCES installations(id) ON DELETE CASCADE,
                client_key_id UUID NOT NULL REFERENCES client_keys(id),
                day DATE NOT NULL,
                request_count BIGINT NOT NULL DEFAULT 0,
                PRIMARY KEY (installation_id, client_key_id, day)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_installation_usage_daily_key_day ON installation_usage_daily (client_key_id, day)');

        $this->addSql("COMMENT ON TABLE client_keys IS 'Public client keys (litclient_*), stored as SHA-256 hash plus display prefix'");
        $this->addSql("COMMENT ON TABLE installations IS 'Websites seen using client keys, one row per normalized Origin host'");
        $this->addSql("COMMENT ON TABLE installation_origins IS 'Distinct browser Origins seen for each installation'");
        $this->addSql("COMMENT ON TABLE installation_usage_daily IS 'Daily request counts per installation and client key'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS installation_usage_daily');
        $this->addSql('DROP TABLE IF EXISTS installation_origins');
        $this->addSql('DROP TABLE IF EXISTS installations');
        $this->addSql('DROP TABLE IF EXISTS client_keys');
    }
}
