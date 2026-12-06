<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\ClientKeyAdminHandler;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(ClientKeyAdminHandler::class)]
#[AllowMockObjectsWithoutExpectations]
final class ClientKeyAdminHandlerTest extends AbstractHandlerTestCase
{
    private const ID = '11111111-2222-3333-4444-555555555555';

    private ClientKeyRepository&MockObject $keys;
    private InstallationRepository&MockObject $installations;
    private AuditLogRepository&MockObject $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keys          = $this->createMock(ClientKeyRepository::class);
        $this->installations = $this->createMock(InstallationRepository::class);
        $this->audit         = $this->createMock(AuditLogRepository::class);
        // Mutations run inside the repository's transaction: the double runs the callback and passes on its result.
        $this->keys->method('transactional')->willReturnCallback(static fn (callable $fn): mixed => $fn());
    }

    private function handler(): ClientKeyAdminHandler
    {
        return new ClientKeyAdminHandler($this->keys, $this->installations, $this->audit);
    }

    public function testNonAdminGets403(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/client-keys'), 'viewer', ['viewer']));
    }

    public function testMintReturnsPlaintextOnce(): void
    {
        $plain  = 'litclient_live_' . str_repeat('a', 64);
        $record = ['id' => self::ID, 'key_prefix' => substr($plain, 0, 20), 'component' => 'widget'];
        $this->keys->expects(self::once())->method('generate')
            ->with('widget', '1.2.0', 'live', null, 'admin-user-1')
            ->willReturn(['key' => $plain, 'record' => $record]);
        $this->keys->method('list')->willReturn([$record]);
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'client_key.mint', 'client_key', self::ID);

        $response = $this->handler()->handle($this->withOidcUser($this->requestFor(
            'POST',
            '/admin/client-keys',
            [],
            ['component' => 'widget', 'component_version' => '1.2.0', 'environment' => 'live']
        )));
        self::assertSame(201, $response->getStatusCode());
        $body = $this->decodeJsonBody($response);
        self::assertSame($plain, $body['key']);

        $list = $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/client-keys')));
        $raw  = (string) $list->getBody();
        self::assertStringNotContainsString($plain, $raw);
        self::assertStringNotContainsString('key_hash', $raw);
    }

    public function testMintValidatesFields(): void
    {
        $this->keys->expects(self::never())->method('generate');
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor(
            'POST',
            '/admin/client-keys',
            [],
            ['component' => 'widget', 'component_version' => '1', 'environment' => 'staging']
        )));
    }

    public function testRevokeRequiresReason(): void
    {
        $this->keys->expects(self::never())->method('revoke');
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor(
            'POST',
            '/admin/client-keys/' . self::ID . '/revoke',
            [],
            ['reason' => '  ']
        )));
    }

    public function testRevokeAuditsAndConflictsWhenAlreadyRevoked(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::ID]);
        $this->keys->method('revoke')->willReturnOnConsecutiveCalls(true, false);
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'client_key.revoke', 'client_key', self::ID);

        $req = $this->withOidcUser($this->requestFor('POST', '/admin/client-keys/' . self::ID . '/revoke', [], ['reason' => 'leaked']));
        self::assertSame(200, $this->handler()->handle($req)->getStatusCode());

        $this->expectException(ConflictException::class);
        $this->handler()->handle($req);
    }

    public function testRevokeUnknownOrMalformedIdIs404(): void
    {
        $this->keys->method('getById')->willReturn(null);
        $req = $this->withOidcUser($this->requestFor('POST', '/admin/client-keys/' . self::ID . '/revoke', [], ['reason' => 'x']));
        try {
            $this->handler()->handle($req);
            self::fail('expected 404');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(NotFoundException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('POST', '/admin/client-keys/nope/revoke', [], ['reason' => 'x'])));
    }

    public function testUsageEndpoint(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::ID]);
        $this->installations->expects(self::once())->method('usageForClientKey')->with(self::ID, 7)
            ->willReturn([['day' => '2026-12-05', 'request_count' => 4]]);
        $response = $this->handler()->handle($this->withOidcUser(
            $this->requestFor('GET', '/admin/client-keys/' . self::ID . '/usage?days=7')
        ));
        $body     = $this->decodeJsonBody($response);
        self::assertSame(4, $body['usage'][0]['request_count']);
    }

    public function testUsageDaysOutOfRangeIs422(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::ID]);
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/client-keys/' . self::ID . '/usage?days=400')));
    }
}
