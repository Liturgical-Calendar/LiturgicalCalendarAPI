<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\ApiKeyAdminHandler;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(ApiKeyAdminHandler::class)]
final class ApiKeyAdminHandlerTest extends AbstractHandlerTestCase
{
    protected static bool $requiresDatabase = true;

    private string $keyId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $appId       = $this->insertApplication(['zitadel_user_id' => 'dev-user-1', 'status' => 'approved', 'is_active' => true]);
        $generated   = ( new ApiKeyRepository(self::$pdo) )->generate($appId, 'k', 'read', 100);
        $this->keyId = is_array($generated['record']) && is_string($generated['record']['id']) ? $generated['record']['id'] : '';
    }

    /**
     * @param array<string, mixed>|string|null $body
     */
    private function patch(
        string $id,
        array|string|null $body,
        string $sub = 'admin-user-1',
        string $role = 'admin',
        ?ApiKeyRepository $keys = null
    ): \Psr\Http\Message\ResponseInterface {
        return ( new ApiKeyAdminHandler($keys) )->handle(
            $this->withOidcUser($this->requestFor('PATCH', '/admin/api-keys/' . $id, [], $body), $sub, [$role])
        );
    }

    private function storedLimit(): int
    {
        return (int) self::$pdo->query("SELECT rate_limit_per_hour FROM api_keys WHERE id = '" . $this->keyId . "'")->fetchColumn();
    }

    public function testAdminRaisesLimitAboveTheDeveloperCap(): void
    {
        $response = $this->patch($this->keyId, ['rate_limit' => 5000]);

        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame(5000, $body['rate_limit_per_hour']);
        self::assertSame($this->keyId, $body['id']);
        self::assertArrayNotHasKey('key_hash', $body);
        self::assertStringNotContainsString('key_hash', (string) $response->getBody());
        self::assertSame(5000, $this->storedLimit());
    }

    public function testChangeIsAuditedWithOldAndNewLimits(): void
    {
        $this->patch($this->keyId, ['rate_limit' => 5000]);

        $stmt = self::$pdo->prepare("SELECT zitadel_user_id, resource_type, resource_id, details FROM audit_log WHERE action = 'api_key.set_rate_limit'");
        $stmt->execute();
        $rows = $stmt->fetchAll();
        self::assertCount(1, $rows);
        self::assertSame('admin-user-1', $rows[0]['zitadel_user_id']);
        self::assertSame($this->keyId, $rows[0]['resource_id']);
        $details = json_decode((string) $rows[0]['details'], true);
        self::assertIsArray($details);
        self::assertSame(100, $details['old']);
        self::assertSame(5000, $details['new']);
        self::assertSame($this->keyId, $details['key_id']);
    }

    private function auditCount(): int
    {
        return (int) self::$pdo->query("SELECT COUNT(*) FROM audit_log WHERE action = 'api_key.set_rate_limit'")->fetchColumn();
    }

    /**
     * The owner deletes the key between the read and the update: nothing is audited, the administrator gets 404.
     */
    public function testKeyGoneBeforeTheUpdateIs404AndAuditsNothing(): void
    {
        $keys = new class (self::$pdo) extends ApiKeyRepository {
            public function setRateLimit(string $keyId, int $perHour): ?array
            {
                return null;
            }
        };

        try {
            $this->patch($this->keyId, ['rate_limit' => 5000], 'admin-user-1', 'admin', $keys);
            self::fail('expected 404');
        } catch (NotFoundException) {
            self::assertSame(0, $this->auditCount(), 'No success is recorded for an update that changed nothing');
            self::assertSame(100, $this->storedLimit());
        }
    }

    /**
     * The response is the row this update wrote, not a later read that could show another administrator's change; and
     * the audited old limit is the one read under the lock.
     */
    public function testResponseAndAuditComeFromTheLockedReadAndTheUpdate(): void
    {
        $keys = new class (self::$pdo) extends ApiKeyRepository {
            public function getById(string $id): ?array
            {
                throw new \LogicException('The handler must not read the key outside its transaction');
            }
        };

        $response = $this->patch($this->keyId, ['rate_limit' => 5000], 'admin-user-1', 'admin', $keys);

        self::assertSame(200, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame(5000, $body['rate_limit_per_hour']);
        self::assertSame($this->keyId, $body['id']);
        self::assertArrayNotHasKey('zitadel_user_id', $body);
        self::assertArrayNotHasKey('key_hash', $body);
        $details = json_decode((string) self::$pdo->query("SELECT details FROM audit_log WHERE action = 'api_key.set_rate_limit'")->fetchColumn(), true);
        self::assertIsArray($details);
        self::assertSame(100, $details['old']);
        self::assertSame(5000, $details['new']);
    }

    /**
     * A revoked (for instance rotated) or expired key is refused with 409 and nothing changes: its limit governs nothing,
     * and a 200 would hide that a rotation took the limit to a successor.
     */
    public function testRevokedOrExpiredKeyIs409AndChangesNothing(): void
    {
        foreach (
            [
                'revoked' => 'UPDATE api_keys SET is_active = FALSE WHERE id = :id',
                'expired' => "UPDATE api_keys SET is_active = TRUE, expires_at = now() - interval '2 days' WHERE id = :id",
            ] as $label => $sql
        ) {
            self::$pdo->prepare($sql)->execute(['id' => $this->keyId]);
            try {
                $this->patch($this->keyId, ['rate_limit' => 5000]);
                self::fail($label . ': expected 409');
            } catch (ConflictException $e) {
                self::assertStringContainsString('the active key whose rotated_from is this key', $e->getMessage(), $label);
            }
            self::assertSame(100, $this->storedLimit(), $label);
            self::assertSame(0, $this->auditCount(), $label);
        }
    }

    public function testNonAdminIsForbidden(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->patch($this->keyId, ['rate_limit' => 5000], 'dev-user-1', 'developer');
    }

    public function testUnknownKeyIs404(): void
    {
        try {
            $this->patch('00000000-0000-0000-0000-000000000000', ['rate_limit' => 5000]);
            self::fail('expected 404');
        } catch (NotFoundException) {
            self::assertSame(0, $this->auditCount());
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidLimits(): array
    {
        return [
            'zero'     => [0],
            'negative' => [-5],
            'string'   => ['5000'],
            'float'    => [5000.5],
            'bool'     => [true],
            'null'     => [null],
        ];
    }

    #[DataProvider('invalidLimits')]
    public function testInvalidLimitIs422AndChangesNothing(mixed $value): void
    {
        try {
            $this->patch($this->keyId, ['rate_limit' => $value]);
            self::fail('expected 422');
        } catch (UnprocessableContentException) {
            self::assertSame(100, $this->storedLimit());
        }
    }

    public function testLimitBeyondTheColumnMaximumIs422(): void
    {
        try {
            $this->patch($this->keyId, ['rate_limit' => 2147483648]);
            self::fail('expected 422');
        } catch (UnprocessableContentException) {
            self::assertSame(100, $this->storedLimit());
        }
    }

    public function testMissingLimitIs422(): void
    {
        $this->expectException(UnprocessableContentException::class);
        $this->patch($this->keyId, ['other' => 1]);
    }
}
