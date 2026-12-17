<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers;

use LiturgicalCalendar\Api\Handlers\StatisticsHandler;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Repositories\UsageRepository;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(StatisticsHandler::class)]
#[AllowMockObjectsWithoutExpectations]
final class StatisticsHandlerTest extends AbstractHandlerTestCase
{
    private UsageRepository&MockObject $usage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usage = $this->createMock(UsageRepository::class);
    }

    public function testAnswers200WithPrivateCaching(): void
    {
        $this->usage->method('publicSummary')->willReturn([
            'since'        => '2026-12-01',
            'applications' => 3,
            'websites'     => ['total' => 12, 'active_30_days' => 9],
            'requests'     => ['monthly' => [['month' => '2026-12', 'external' => 5, 'own' => 2, 'subscriptions' => 1]]],
        ]);

        $response = new StatisticsHandler($this->usage)->handle($this->requestFor('GET', '/statistics'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('private, max-age=3600', $response->getHeaderLine('Cache-Control'));
        $body = $this->decodeJsonBody($response);
        self::assertSame(['since', 'applications', 'websites', 'requests'], array_keys($body));
        self::assertSame(3, $body['applications']);
    }

    public function testBodyNamesNoApplicationWebsiteOrOwner(): void
    {
        // The repository's public shape carries counts only: whatever it returns is what is served.
        $this->usage->method('publicSummary')->willReturn([
            'since'        => null,
            'applications' => 0,
            'websites'     => ['total' => 0, 'active_30_days' => 0],
            'requests'     => ['monthly' => []],
        ]);

        $json = (string) new StatisticsHandler($this->usage)->handle($this->requestFor('GET', '/statistics'))->getBody();

        foreach (['name', 'host', 'owner', 'owner_id', 'credential', 'installations'] as $forbidden) {
            self::assertStringNotContainsString('"' . $forbidden . '"', $json);
        }
    }

    public function testOnlyGetIsAllowed(): void
    {
        $this->expectException(MethodNotAllowedException::class);
        new StatisticsHandler($this->usage)->handle($this->requestFor('POST', '/statistics'));
    }

    public function testHeadIsAllowed(): void
    {
        $this->usage->method('publicSummary')->willReturn([
            'since'        => null,
            'applications' => 0,
            'websites'     => ['total' => 0, 'active_30_days' => 0],
            'requests'     => ['monthly' => []],
        ]);

        $response = new StatisticsHandler($this->usage)->handle($this->requestFor('HEAD', '/statistics'));

        self::assertSame(200, $response->getStatusCode());
    }

    public function testWithoutDatabaseAnswers503(): void
    {
        $this->usage->method('publicSummary')->willThrowException(new \RuntimeException('no database'));

        $this->expectException(ServiceUnavailableException::class);
        new StatisticsHandler($this->usage)->handle($this->requestFor('GET', '/statistics'));
    }
}
