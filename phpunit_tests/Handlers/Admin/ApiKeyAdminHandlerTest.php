<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\ApiKeyAdminHandler;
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
    private function patch(string $id, array|string|null $body, string $sub = 'admin-user-1', string $role = 'admin'): \Psr\Http\Message\ResponseInterface
    {
        return ( new ApiKeyAdminHandler() )->handle(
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

    public function testNonAdminIsForbidden(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->patch($this->keyId, ['rate_limit' => 5000], 'dev-user-1', 'developer');
    }

    public function testUnknownKeyIs404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->patch('00000000-0000-0000-0000-000000000000', ['rate_limit' => 5000]);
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
