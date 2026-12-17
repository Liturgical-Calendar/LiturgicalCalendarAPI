<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\InstallationAdminHandler;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(InstallationAdminHandler::class)]
#[AllowMockObjectsWithoutExpectations]
final class InstallationAdminHandlerTest extends AbstractHandlerTestCase
{
    private const ID  = '11111111-2222-3333-4444-555555555555';
    private const KEY = '99999999-2222-3333-4444-555555555555';

    private InstallationRepository&MockObject $installations;
    private ClientKeyRepository&MockObject $keys;
    private BlockedHostCache&MockObject $cache;
    private AuditLogRepository&MockObject $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installations = $this->createMock(InstallationRepository::class);
        $this->keys          = $this->createMock(ClientKeyRepository::class);
        $this->cache         = $this->createMock(BlockedHostCache::class);
        $this->audit         = $this->createMock(AuditLogRepository::class);
        // Mutations run inside the repository's transaction: the double runs the callback and passes on its result.
        $this->installations->method('transactional')->willReturnCallback(static fn (callable $fn): mixed => $fn());
    }

    private function handler(): InstallationAdminHandler
    {
        return new InstallationAdminHandler($this->installations, $this->keys, $this->cache, $this->audit);
    }

    /** @param array<string,mixed>|null $body */
    private function post(string $uri, ?array $body = null): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->withOidcUser($this->requestFor('POST', $uri, [], $body));
    }

    public function testNonAdminGets403(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations'), 'v', ['viewer']));
    }

    public function testListFiltersByBlocked(): void
    {
        $this->installations->expects(self::once())->method('list')
            ->with(['blocked' => true, 'component' => 'widget', 'client_key_id' => self::KEY], 50, 10)
            ->willReturn([['id' => self::ID, 'host' => 'a.test']]);
        $response = $this->handler()->handle($this->withOidcUser($this->requestFor(
            'GET',
            '/admin/installations?blocked=true&component=widget&client_key_id=' . self::KEY . '&limit=50&offset=10'
        )));
        self::assertSame('a.test', $this->decodeJsonBody($response)['installations'][0]['host']);
    }

    public function testListAcceptsJavaScriptIsoStrings(): void
    {
        $this->installations->expects(self::once())->method('list')
            ->with([
                'first_seen_since' => '2026-12-01T00:00:00.000000+00:00',
                'first_seen_until' => '2026-12-02T10:20:30.123000+00:00',
            ], 100, 0)
            ->willReturn([]);
        $this->handler()->handle($this->withOidcUser($this->requestFor(
            'GET',
            '/admin/installations?first_seen_since=2026-12-01T00:00:00.000Z&first_seen_until=' . rawurlencode('2026-12-02T10:20:30.123Z')
        )));
    }

    public function testBulkBlockAcceptsFractionalSecondsButNotRolledOverDates(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::KEY]);
        $this->installations->expects(self::once())->method('bulkBlock')->willReturn(0);
        $this->handler()->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => self::KEY,
            'from'          => '2026-12-01T00:00:00.000Z',
            'until'         => '2026-12-02T00:00:00.5+01:00',
            'reason'        => 'burst',
        ]));

        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => self::KEY,
            'from'          => '2026-02-30T00:00:00.000Z',
            'until'         => '2026-03-05T00:00:00.000Z',
            'reason'        => 'burst',
        ]));
    }

    public function testListRejectsBadDatesAndLimit(): void
    {
        try {
            $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations?first_seen_since=yesterday')));
            self::fail('expected 422');
        } catch (UnprocessableContentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations?limit=501')));
    }

    public function testBlockInvalidatesCacheAndAudits(): void
    {
        $this->installations->method('getById')->willReturn(['id' => self::ID]);
        $this->installations->expects(self::once())->method('block')->with(self::ID, 'admin-user-1', 'abuse')->willReturn(true);
        $this->cache->expects(self::once())->method('invalidate');
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'installation.block', 'installation', self::ID);

        $response = $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/block', ['reason' => 'abuse']));
        self::assertSame(200, $response->getStatusCode());
    }

    public function testBlockRequiresReasonAndConflictsWhenAlreadyBlocked(): void
    {
        $this->installations->method('getById')->willReturn(['id' => self::ID]);
        $this->installations->method('block')->willReturn(false);
        $this->cache->expects(self::never())->method('invalidate');
        try {
            $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/block', []));
            self::fail('expected 422');
        } catch (UnprocessableContentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(ConflictException::class);
        $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/block', ['reason' => 'abuse']));
    }

    public function testUnblockNeedsNoReasonAndInvalidates(): void
    {
        $this->installations->method('getById')->willReturn(['id' => self::ID]);
        $this->installations->method('unblock')->with(self::ID, 'admin-user-1')->willReturn(true);
        $this->cache->expects(self::once())->method('invalidate');
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'installation.unblock', 'installation', self::ID);
        self::assertSame(200, $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/unblock'))->getStatusCode());
    }

    public function testUnblockConflictsWhenNotBlockedAnd404WhenUnknown(): void
    {
        $this->installations->method('getById')->willReturnOnConsecutiveCalls(['id' => self::ID], null);
        $this->installations->method('unblock')->willReturn(false);
        try {
            $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/unblock'));
            self::fail('expected 409');
        } catch (ConflictException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(NotFoundException::class);
        $this->handler()->handle($this->post('/admin/installations/' . self::ID . '/unblock'));
    }

    public function testBulkBlockValidatesTimes(): void
    {
        $this->installations->expects(self::never())->method('bulkBlock');
        $bad = [
            ['client_key_id' => self::KEY, 'from' => 'nope', 'until' => '2026-12-02T00:00:00+00:00', 'reason' => 'r'],
            ['client_key_id' => self::KEY, 'from' => '2026-12-02T00:00:00+00:00', 'until' => '2026-12-01T00:00:00+00:00', 'reason' => 'r'],
            ['client_key_id' => self::KEY, 'from' => '2026-12-01T00:00:00+00:00', 'until' => '2026-12-02T00:00:00+00:00', 'reason' => ''],
        ];
        $this->keys->method('getById')->willReturn(['id' => self::KEY]);
        foreach ($bad as $body) {
            try {
                $this->handler()->handle($this->post('/admin/installations/bulk-block', $body));
                self::fail('expected 422');
            } catch (UnprocessableContentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testBulkBlockInvalidatesAndAudits(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::KEY]);
        $this->installations->expects(self::once())->method('bulkBlock')->willReturn(3);
        $this->cache->expects(self::once())->method('invalidate');
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'installation.bulk_block', 'client_key', self::KEY, self::callback(
                static fn (array $d): bool => $d['count'] === 3 && isset($d['from'], $d['until'], $d['reason'])
            ));
        $response = $this->handler()->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => self::KEY,
            'from'          => '2026-12-01T00:00:00+00:00',
            'until'         => '2026-12-02T00:00:00+00:00',
            'reason'        => 'burst',
        ]));
        self::assertSame(3, $this->decodeJsonBody($response)['blocked']);
    }

    public function testUsageEndpoints(): void
    {
        $this->installations->method('getById')->willReturn(['id' => self::ID]);
        $this->installations->expects(self::once())->method('usageForInstallation')->with(self::ID, 30)
            ->willReturn([['day' => '2026-12-05', 'client_key_id' => self::KEY, 'request_count' => 9]]);
        $response = $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/' . self::ID . '/usage')));
        self::assertSame(9, $this->decodeJsonBody($response)['usage'][0]['request_count']);
    }

    public function testNulBytesInDatesAre422(): void
    {
        $this->installations->expects(self::never())->method('list');
        $this->installations->expects(self::never())->method('bulkBlock');
        $this->keys->method('getById')->willReturn(['id' => self::KEY]);
        try {
            $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations?first_seen_since=%00')));
            self::fail('expected 422 for a NUL byte in a query date');
        } catch (UnprocessableContentException) {
            self::addToAssertionCount(1);
        }
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => self::KEY,
            'from'          => "2026-12-01T00:00:00+00:00\0",
            'until'         => '2026-12-02T00:00:00+00:00',
            'reason'        => 'burst',
        ]));
    }

    public function testBulkBlockAuditKeepsFractionalSeconds(): void
    {
        $this->keys->method('getById')->willReturn(['id' => self::KEY]);
        $this->installations->method('bulkBlock')->willReturn(1);
        $this->audit->expects(self::once())->method('log')
            ->with('admin-user-1', 'installation.bulk_block', 'client_key', self::KEY, self::callback(
                static fn (array $d): bool => $d['from'] === '2026-12-01T00:00:00.200000+00:00'
                    && $d['until'] === '2026-12-01T00:00:00.700000+00:00'
            ));
        $this->handler()->handle($this->post('/admin/installations/bulk-block', [
            'client_key_id' => self::KEY,
            'from'          => '2026-12-01T00:00:00.200Z',
            'until'         => '2026-12-01T00:00:00.700Z',
            'reason'        => 'burst',
        ]));
    }

    /** @return array<string, mixed> */
    private function summaryFixture(int $days): array
    {
        return ['days' => $days, 'since' => '2026-09-07', 'totals' => ['websites' => 4], 'components' => []];
    }

    public function testSummaryPassesDaysAndReturnsTheRepositoryResult(): void
    {
        $this->installations->expects(self::once())->method('summary')->with(90)->willReturn($this->summaryFixture(90));
        $this->installations->expects(self::never())->method('getById');
        $response = $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/summary?days=90')));
        $body     = $this->decodeJsonBody($response);
        self::assertSame(4, $body['totals']['websites']);
        self::assertSame(90, $body['days']);
    }

    public function testSummaryDefaultsToThirtyDays(): void
    {
        $this->installations->expects(self::once())->method('summary')->with(30)->willReturn($this->summaryFixture(30));
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/summary')));
    }

    /** @return array<string, array{string}> */
    public static function badDays(): array
    {
        return ['zero' => ['0'], 'too many' => ['366'], 'word' => ['abc'], 'negative' => ['-1']];
    }

    #[DataProvider('badDays')]
    public function testSummaryRejectsBadDays(string $days): void
    {
        $this->installations->expects(self::never())->method('summary');
        $this->expectException(UnprocessableContentException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/summary?days=' . $days)));
    }

    public function testPostToSummaryIs405(): void
    {
        $this->expectException(MethodNotAllowedException::class);
        $this->handler()->handle($this->post('/admin/installations/summary'));
    }

    public function testSummaryNeedsAdmin(): void
    {
        $this->installations->expects(self::never())->method('summary');
        $this->expectException(ForbiddenException::class);
        $this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/summary'), 'v', ['viewer']));
    }
}
