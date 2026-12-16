<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Support;

use PDO;

/**
 * Keeps the test suite away from a database that is not a test database.
 *
 * The database tests empty their tables before every test. With the DB_* settings of a development
 * checkout that means its API keys, applications and audit log. So a database has to say that it may be
 * emptied, in the database itself, where a copied .env.local can't claim it by mistake:
 *
 *     ALTER DATABASE litcal SET litcal.test_database = 'on';
 *
 * `scripts/test-isolated.sh` and the CI workflow do that for the databases they create. For any other
 * database the bootstrap removes the DB_* settings, and the database tests are skipped.
 */
final class TestDatabaseGuard
{
    public const string MARK = 'litcal.test_database';

    private const array SETTINGS = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];

    /**
     * Removes the DB_* settings unless they lead to a marked database.
     *
     * @return ?string Why the settings were removed, or null when there was nothing to remove.
     */
    public static function apply(): ?string
    {
        $settings = [];
        foreach (self::SETTINGS as $name) {
            $value           = $_ENV[$name] ?? getenv($name);
            $settings[$name] = is_string($value) ? $value : '';
        }
        if ($settings['DB_HOST'] === '' || $settings['DB_NAME'] === '') {
            return null;
        }

        $reason = self::refusal($settings);
        if ($reason !== null) {
            foreach (self::SETTINGS as $name) {
                unset($_ENV[$name], $_SERVER[$name]);
                putenv($name);
            }
        }

        return $reason;
    }

    /** @param array<string, string> $settings */
    private static function refusal(array $settings): ?string
    {
        $port     = $settings['DB_PORT'] !== '' ? $settings['DB_PORT'] : '5432';
        $database = "\"{$settings['DB_NAME']}\" on {$settings['DB_HOST']}:{$port}";
        try {
            $pdo  = new PDO(
                "pgsql:host={$settings['DB_HOST']};port={$port};dbname={$settings['DB_NAME']}",
                $settings['DB_USER'],
                $settings['DB_PASSWORD'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
            );
            $mark = $pdo->query("SELECT current_setting('" . self::MARK . "', true)")->fetchColumn();
        } catch (\PDOException $e) {
            return "the database {$database} cannot be reached ({$e->getMessage()})";
        }

        return $mark === 'on' ? null : "the database {$database} is not marked as a test database, and the tests would empty its tables";
    }
}
