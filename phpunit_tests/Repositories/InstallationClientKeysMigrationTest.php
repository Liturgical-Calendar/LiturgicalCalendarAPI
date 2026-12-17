<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Query\Query;
use LiturgicalCalendar\Api\Migrations\Version20261206140000;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use PHPUnit\Framework\Attributes\CoversNothing;
use Psr\Log\NullLogger;

/**
 * The backfill of `installation_client_keys` from the keys already on record: each website's first and latest key,
 * and every key in its daily counts. The statements come out of the migration itself, as in WiderRegionIdMigrationTest.
 */
#[CoversNothing]
final class InstallationClientKeysMigrationTest extends RepositoryTestCase
{
    private static ?Connection $dbal = null;

    public static function tearDownAfterClass(): void
    {
        self::$dbal?->close();
        self::$dbal = null;

        parent::tearDownAfterClass();
    }

    public function testItRecordsTheFirstLatestAndCountedKeysOnce(): void
    {
        $keys  = new ClientKeyRepository(self::$pdo);
        $first = (string) $keys->generate('react', '1', 'test', null, 'cli')['record']['id'];
        $last  = (string) $keys->generate('jquery', '1', 'test', null, 'cli')['record']['id'];
        $used  = (string) $keys->generate('vue', '1', 'test', null, 'cli')['record']['id'];

        $stmt = self::$pdo->prepare('INSERT INTO installations (host, first_client_key_id, last_client_key_id) VALUES (:h, :f, :l) RETURNING id');
        $stmt->execute(['h' => 'a.example.org', 'f' => $first, 'l' => $last]);
        $site  = (string) $stmt->fetchColumn();
        $usage = self::$pdo->prepare('INSERT INTO installation_usage_daily (installation_id, client_key_id, day, request_count) VALUES (:i, :k, :d, 1)');
        foreach ([[$used, '2026-12-01'], [$used, '2026-12-02'], [$first, '2026-12-02']] as [$key, $day]) {
            $usage->execute(['i' => $site, 'k' => $key, 'd' => $day]);
        }
        self::$pdo->exec('TRUNCATE installation_client_keys');

        $this->runMigration();
        $this->runMigration();

        $pairs = self::$pdo->query('SELECT installation_id, client_key_id FROM installation_client_keys')->fetchAll();
        self::assertCount(3, $pairs);
        self::assertSame([$site], array_values(array_unique(array_column($pairs, 'installation_id'))));
        $expected = [$first, $last, $used];
        sort($expected);
        $actual = array_column($pairs, 'client_key_id');
        sort($actual);
        self::assertSame($expected, $actual);
    }

    private function runMigration(): void
    {
        $migration = new Version20261206140000(self::dbalConnection(), new NullLogger());
        $migration->preUp(new Schema());
        $migration->up(new Schema());

        foreach (array_map(static fn (Query $query): string => $query->getStatement(), $migration->getSql()) as $sql) {
            self::$pdo->exec($sql);
        }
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
