<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Query\Query;
use LiturgicalCalendar\Api\Migrations\Version20261217130000;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use PHPUnit\Framework\Attributes\CoversNothing;
use Psr\Log\NullLogger;

/**
 * `api_keys.rotated_from`: down() drops it, up() adds it back (and is safe to repeat), and deleting a predecessor
 * leaves its successor without a link. The statements come out of the migration itself, as in
 * InstallationClientKeysMigrationTest.
 */
#[CoversNothing]
final class ApiKeyRotatedFromMigrationTest extends RepositoryTestCase
{
    private static ?Connection $dbal = null;

    public static function tearDownAfterClass(): void
    {
        self::$dbal?->close();
        self::$dbal = null;

        parent::tearDownAfterClass();
    }

    public function testDownDropsTheColumnAndUpRestoresIt(): void
    {
        try {
            $this->migrate('down');
            self::assertFalse($this->hasColumn());
        } finally {
            // Whatever happened above, the schema the rest of the suite needs is restored.
            $this->migrate('up');
        }
        self::assertTrue($this->hasColumn());
        $this->migrate('up');
        self::assertTrue($this->hasColumn(), 'Running up() twice is harmless');
    }

    public function testDeletingThePredecessorClearsTheLink(): void
    {
        $owner = 'user_' . bin2hex(random_bytes(4));
        $appId = $this->insertApplication(['zitadel_user_id' => $owner, 'status' => 'approved', 'is_active' => true]);
        $repo  = new ApiKeyRepository(self::$pdo);
        /** @var string $oldId */
        $oldId   = $repo->generate($appId, 'k')['record']['id'];
        $rotated = $repo->rotate($oldId, $owner);
        self::assertNotNull($rotated);
        self::assertIsArray($rotated['record']);
        /** @var string $newId */
        $newId = $rotated['record']['id'];

        self::assertTrue($repo->delete($oldId, $owner, $appId));
        $row = $repo->getById($newId);
        self::assertNotNull($row);
        $stmt = self::$pdo->prepare('SELECT rotated_from FROM api_keys WHERE id = :id');
        $stmt->execute(['id' => $newId]);
        self::assertNull($stmt->fetchColumn());
    }

    private function hasColumn(): bool
    {
        return (bool) self::$pdo->query(
            "SELECT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_name = 'api_keys' AND column_name = 'rotated_from')"
        )->fetchColumn();
    }

    /** @param 'up'|'down' $direction */
    private function migrate(string $direction): void
    {
        $migration = new Version20261217130000(self::dbalConnection(), new NullLogger());
        if ($direction === 'up') {
            $migration->preUp(new Schema());
            $migration->up(new Schema());
        } else {
            $migration->down(new Schema());
        }

        foreach (self::statements($migration) as $sql) {
            self::$pdo->exec($sql);
        }
    }

    /** @return list<string> */
    private static function statements(AbstractMigration $migration): array
    {
        return array_values(array_map(static fn (Query $query): string => $query->getStatement(), $migration->getSql()));
    }

    private static function dbalConnection(): Connection
    {
        if (self::$dbal === null) {
            self::$dbal = DriverManager::getConnection([
                'driver'   => 'pdo_pgsql',
                'host'     => self::env('DB_HOST'),
                'port'     => (int) ( self::env('DB_PORT') ?? '5432' ),
                'dbname'   => self::env('DB_NAME'),
                'user'     => self::env('DB_USER'),
                'password' => self::env('DB_PASSWORD'),
            ]);
        }

        return self::$dbal;
    }
}
