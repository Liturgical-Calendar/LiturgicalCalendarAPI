<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\ClientKeyAdminHandler;
use LiturgicalCalendar\Api\Handlers\Admin\InstallationAdminHandler;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\SiteOrigin;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Every admin mutation on client keys and websites commits together with its audit_log row: when the audit INSERT
 * fails, the mutation is rolled back (no stored key without a delivered plaintext, no revoke or block without its
 * record), and the block-list cache is invalidated only after a commit.
 */
#[CoversClass(ClientKeyAdminHandler::class)]
#[CoversClass(InstallationAdminHandler::class)]
final class ClientKeysAdminTransactionTest extends AbstractHandlerTestCase
{
    protected static bool $requiresDatabase = true;

    private \PDO $db;
    private ClientKeyRepository $keys;
    private InstallationRepository $installations;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertNotNull(self::$pdo);
        $this->db = self::$pdo;
        $this->db->exec('TRUNCATE TABLE client_keys, installations, installation_origins, installation_usage_daily, audit_log RESTART IDENTITY CASCADE');
        $this->keys          = new ClientKeyRepository($this->db);
        $this->installations = new InstallationRepository($this->db);
    }

    private function failingAudit(): AuditLogRepository
    {
        return new class ($this->db) extends AuditLogRepository {
            public function log(
                ?string $userId,
                string $action,
                string $resourceType,
                ?string $resourceId = null,
                ?array $details = null,
                ?string $ipAddress = null,
                ?string $userAgent = null,
                bool $success = true
            ): string {
                throw new \PDOException('audit_log is unavailable');
            }
        };
    }

    /** @param array<string, mixed>|null $body */
    private function post(string $uri, ?array $body = null): ServerRequestInterface
    {
        return $this->withOidcUser($this->requestFor('POST', $uri, [], $body));
    }

    private function rowsMatching(string $sql): int
    {
        $value = $this->db->query($sql)->fetchColumn();

        return is_numeric($value) ? (int) $value : -1;
    }

    private function newKeyId(): string
    {
        $id = $this->keys->generate('widget', '1.0.0', 'test', null, 'phpunit')['record']['id'];
        self::assertIsString($id);

        return $id;
    }

    private function newInstallationId(string $keyId, string $host): string
    {
        $origin = SiteOrigin::fromHeader('https://' . $host);
        self::assertNotNull($origin);
        $row = $this->installations->findOrRegister($origin, $keyId, 100);
        self::assertNotNull($row);

        return $row['id'];
    }

    /**
     * @param callable(): mixed $call
     */
    private function assertThrowsAuditFailure(callable $call): void
    {
        try {
            $call();
            self::fail('The audit failure must reach the caller.');
        } catch (\PDOException $e) {
            self::assertSame('audit_log is unavailable', $e->getMessage());
        }
        self::assertFalse($this->db->inTransaction(), 'The transaction must be closed.');
    }

    public function testMintIsRolledBackWhenTheAuditFails(): void
    {
        $handler = new ClientKeyAdminHandler($this->keys, $this->installations, $this->failingAudit());

        $this->assertThrowsAuditFailure(fn () => $handler->handle($this->post(
            '/admin/client-keys',
            ['component' => 'widget', 'component_version' => '1.0.0', 'environment' => 'live']
        )));

        self::assertSame(0, $this->rowsMatching('SELECT COUNT(*) FROM client_keys'));
    }

    public function testRevokeIsRolledBackWhenTheAuditFailsAndARetrySucceeds(): void
    {
        $id = $this->newKeyId();

        $failing = new ClientKeyAdminHandler($this->keys, $this->installations, $this->failingAudit());
        $this->assertThrowsAuditFailure(fn () => $failing->handle($this->post('/admin/client-keys/' . $id . '/revoke', ['reason' => 'leaked'])));
        self::assertSame(1, $this->rowsMatching('SELECT COUNT(*) FROM client_keys WHERE revoked_at IS NULL AND is_active'));

        $working = new ClientKeyAdminHandler($this->keys, $this->installations, new AuditLogRepository($this->db));
        self::assertSame(200, $working->handle($this->post('/admin/client-keys/' . $id . '/revoke', ['reason' => 'leaked']))->getStatusCode());
        self::assertSame(1, $this->rowsMatching("SELECT COUNT(*) FROM audit_log WHERE action = 'client_key.revoke'"));
    }

    public function testBlockIsRolledBackAndTheCacheKeptWhenTheAuditFails(): void
    {
        $id    = $this->newInstallationId($this->newKeyId(), 'a.example.org');
        $cache = $this->createMock(BlockedHostCache::class);
        $cache->expects(self::never())->method('invalidate');

        $handler = new InstallationAdminHandler($this->installations, $this->keys, $cache, $this->failingAudit());
        $this->assertThrowsAuditFailure(fn () => $handler->handle($this->post('/admin/installations/' . $id . '/block', ['reason' => 'abuse'])));

        self::assertSame(0, $this->rowsMatching('SELECT COUNT(*) FROM installations WHERE is_blocked'));
    }

    public function testUnblockIsRolledBackAndTheCacheKeptWhenTheAuditFails(): void
    {
        $id = $this->newInstallationId($this->newKeyId(), 'a.example.org');
        self::assertTrue($this->installations->block($id, 'phpunit', 'abuse'));
        $cache = $this->createMock(BlockedHostCache::class);
        $cache->expects(self::never())->method('invalidate');

        $handler = new InstallationAdminHandler($this->installations, $this->keys, $cache, $this->failingAudit());
        $this->assertThrowsAuditFailure(fn () => $handler->handle($this->post('/admin/installations/' . $id . '/unblock')));

        self::assertSame(1, $this->rowsMatching('SELECT COUNT(*) FROM installations WHERE is_blocked'));
    }

    public function testBulkBlockIsRolledBackAndTheCacheKeptWhenTheAuditFails(): void
    {
        $keyId = $this->newKeyId();
        $this->newInstallationId($keyId, 'a.example.org');
        $this->newInstallationId($keyId, 'b.example.org');
        $cache = $this->createMock(BlockedHostCache::class);
        $cache->expects(self::never())->method('invalidate');

        $handler = new InstallationAdminHandler($this->installations, $this->keys, $cache, $this->failingAudit());
        $this->assertThrowsAuditFailure(fn () => $handler->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => $keyId,
            'from'          => '2000-01-01T00:00:00Z',
            'until'         => '2999-01-01T00:00:00Z',
            'reason'        => 'burst',
        ])));

        self::assertSame(0, $this->rowsMatching('SELECT COUNT(*) FROM installations WHERE is_blocked'));
    }

    public function testTheCacheIsInvalidatedOnlyAfterTheBlockAndItsAuditCommit(): void
    {
        $id    = $this->newInstallationId($this->newKeyId(), 'a.example.org');
        $db    = $this->db;
        $cache = $this->createMock(BlockedHostCache::class);
        $cache->expects(self::once())->method('invalidate')->willReturnCallback(static function () use ($db): void {
            self::assertFalse($db->inTransaction(), 'invalidate() must run after the commit');
            $blocked = $db->query('SELECT COUNT(*) FROM installations WHERE is_blocked')->fetchColumn();
            $audited = $db->query("SELECT COUNT(*) FROM audit_log WHERE action = 'installation.block'")->fetchColumn();
            self::assertSame([1, 1], [is_numeric($blocked) ? (int) $blocked : -1, is_numeric($audited) ? (int) $audited : -1]);
        });

        $handler = new InstallationAdminHandler($this->installations, $this->keys, $cache, new AuditLogRepository($this->db));
        self::assertSame(200, $handler->handle($this->post('/admin/installations/' . $id . '/block', ['reason' => 'abuse']))->getStatusCode());
    }
}
