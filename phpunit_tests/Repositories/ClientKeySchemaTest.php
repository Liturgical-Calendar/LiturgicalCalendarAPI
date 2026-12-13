<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Repositories;

use PDOException;

final class ClientKeySchemaTest extends RepositoryTestCase
{
    private function insertClientKey(string $environment = 'live'): string
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO client_keys (key_hash, key_prefix, environment, component, component_version, created_by)
             VALUES (:hash, :prefix, :env, :component, :version, :by) RETURNING id'
        );
        $stmt->execute([
            'hash'      => hash('sha256', bin2hex(random_bytes(8))),
            'prefix'    => 'litclient_live_abcde',
            'env'       => $environment,
            'component' => 'liturgy-components-js',
            'version'   => '1.0.0',
            'by'        => 'tester',
        ]);

        return (string) $stmt->fetchColumn();
    }

    private function insertInstallation(string $keyId, string $host): string
    {
        $stmt = self::$pdo->prepare(
            'INSERT INTO installations (host, first_client_key_id, last_client_key_id) VALUES (:host, :k, :k) RETURNING id'
        );
        $stmt->execute(['host' => $host, 'k' => $keyId]);

        return (string) $stmt->fetchColumn();
    }

    public function testTablesAndConstraintsExist(): void
    {
        $keyId  = $this->insertClientKey();
        $instId = $this->insertInstallation($keyId, 'example.org');

        $row = self::$pdo->query("SELECT is_active, is_blocked FROM client_keys, installations WHERE installations.id = '$instId'")->fetch();
        self::assertNotFalse($row);
        self::assertTrue($row['is_active']);
        self::assertFalse($row['is_blocked']);

        try {
            $this->insertInstallation($keyId, 'example.org');
            self::fail('Duplicate host must be rejected.');
        } catch (PDOException $e) {
            self::assertSame('23505', $e->getCode());
        }
    }

    public function testEnvironmentCheckConstraint(): void
    {
        $this->expectException(PDOException::class);
        $this->insertClientKey('prod');
    }

    public function testOriginsAndUsageCascadeWithInstallation(): void
    {
        $keyId  = $this->insertClientKey();
        $instId = $this->insertInstallation($keyId, 'example.org');

        self::$pdo->prepare('INSERT INTO installation_origins (installation_id, origin) VALUES (?, ?)')->execute([$instId, 'https://example.org']);
        self::$pdo->prepare('INSERT INTO installation_usage_daily (installation_id, client_key_id, day, request_count) VALUES (?, ?, CURRENT_DATE, 3)')
            ->execute([$instId, $keyId]);

        self::$pdo->prepare('DELETE FROM installations WHERE id = ?')->execute([$instId]);

        self::assertSame(0, (int) self::$pdo->query('SELECT COUNT(*) FROM installation_origins')->fetchColumn());
        self::assertSame(0, (int) self::$pdo->query('SELECT COUNT(*) FROM installation_usage_daily')->fetchColumn());
    }
}
