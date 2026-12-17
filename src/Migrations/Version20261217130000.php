<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Migrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * `api_keys.rotated_from`: the key a rotation replaced, set on the successor in the rotation's transaction. It lets an
 * administrator find the live key that took a retired key's limit. Deleting the predecessor leaves the successor with
 * no link (ON DELETE SET NULL).
 */
final class Version20261217130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add api_keys.rotated_from, the key a rotation replaced';
    }

    public function preUp(Schema $schema): void
    {
        $this->abortIf(!( $this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform ), 'This migration targets PostgreSQL only.');
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_keys ADD COLUMN IF NOT EXISTS rotated_from UUID NULL REFERENCES api_keys(id) ON DELETE SET NULL');
        $this->addSql("COMMENT ON COLUMN api_keys.rotated_from IS 'The key this one replaced by rotation; null when it was created directly or its predecessor was deleted'");
    }

    /**
     * Drops the column: which key replaced which is lost.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE api_keys DROP COLUMN IF EXISTS rotated_from');
    }
}
