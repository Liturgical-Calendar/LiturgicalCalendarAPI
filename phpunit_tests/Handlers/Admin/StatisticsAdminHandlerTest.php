<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\Admin\StatisticsAdminHandler;
use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\UnauthorizedException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\UsageRepository;
use LiturgicalCalendar\Tests\Handlers\AbstractHandlerTestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(StatisticsAdminHandler::class)]
#[AllowMockObjectsWithoutExpectations]
final class StatisticsAdminHandlerTest extends AbstractHandlerTestCase
{
    private UsageRepository&MockObject $usage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usage = $this->createMock(UsageRepository::class);
    }

    /** @return array<string, mixed> */
    private function summary(int $days): array
    {
        return ['days' => $days, 'applications' => [], 'components' => [], 'routes' => [], 'subscriptions' => 0, 'anonymous' => 0, 'deleted_keys' => 0];
    }

    public function testSignedOutGets401(): void
    {
        $this->expectException(UnauthorizedException::class);
        new StatisticsAdminHandler($this->usage)->handle($this->requestFor('GET', '/admin/statistics'));
    }

    public function testNonAdminGets403(): void
    {
        $this->expectException(ForbiddenException::class);
        new StatisticsAdminHandler($this->usage)->handle($this->withOidcUser($this->requestFor('GET', '/admin/statistics'), 'v', ['viewer']));
    }

    #[DataProvider('badDays')]
    public function testBadDaysGets422(string $days): void
    {
        $this->expectException(UnprocessableContentException::class);
        new StatisticsAdminHandler($this->usage)->handle($this->withOidcUser($this->requestFor('GET', '/admin/statistics?days=' . $days)));
    }

    /** @return array<string, array{string}> */
    public static function badDays(): array
    {
        return ['zero' => ['0'], 'too many' => ['366'], 'not a number' => ['abc']];
    }

    public function testDaysDefaultTo30(): void
    {
        $this->usage->expects(self::once())->method('adminSummary')->with(30, self::anything())->willReturn($this->summary(30));

        $response = new StatisticsAdminHandler($this->usage)->handle($this->withOidcUser($this->requestFor('GET', '/admin/statistics')));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(30, $this->decodeJsonBody($response)['days']);
    }

    public function testHeadIsAllowedAndPostIsNot(): void
    {
        $this->usage->method('adminSummary')->willReturn($this->summary(30));
        $handler = new StatisticsAdminHandler($this->usage);

        $response = $handler->handle($this->withOidcUser($this->requestFor('HEAD', '/admin/statistics')));
        self::assertSame(200, $response->getStatusCode());

        $this->expectException(MethodNotAllowedException::class);
        $handler->handle($this->withOidcUser($this->requestFor('POST', '/admin/statistics')));
    }

    public function testDaysAreForwarded(): void
    {
        $this->usage->expects(self::once())->method('adminSummary')->with(365, self::anything())->willReturn($this->summary(365));

        new StatisticsAdminHandler($this->usage)->handle($this->withOidcUser($this->requestFor('GET', '/admin/statistics?days=365')));
    }
}
