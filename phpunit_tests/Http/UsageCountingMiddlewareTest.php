<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Middleware\UsageCountingMiddleware;
use LiturgicalCalendar\Api\Services\Usage\UsageCounters;
use LiturgicalCalendar\Api\Services\Usage\UsageSource;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(UsageCountingMiddleware::class)]
final class UsageCountingMiddlewareTest extends TestCase
{
    private const KEY    = '11111111-1111-4111-8111-111111111111';
    private const CLIENT = '22222222-2222-4222-8222-222222222222';

    /** @var list<array{UsageSource, string, string}> */
    private array $added = [];

    private function counters(): UsageCounters
    {
        $this->added = [];
        $test        = $this;

        return new class ($test) implements UsageCounters {
            public function __construct(private readonly UsageCountingMiddlewareTest $test)
            {
            }

            public function add(UsageSource $source, string $credentialId, string $route, \DateTimeImmutable $now): void
            {
                $this->test->record($source, $credentialId, $route);
            }
        };
    }

    public function record(UsageSource $source, string $credentialId, string $route): void
    {
        $this->added[] = [$source, $credentialId, $route];
    }

    /** @param array<string, mixed> $attributes */
    private function send(array $attributes, int $status, string $method = 'GET', ?\Throwable $throw = null): void
    {
        $middleware = new UsageCountingMiddleware($this->counters(), 'calendar');
        $request    = new ServerRequest($method, '/calendar');
        foreach ($attributes as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }
        $handler = new class ($status, $throw) implements RequestHandlerInterface {
            public function __construct(private readonly int $status, private readonly ?\Throwable $throw)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                if ($this->throw !== null) {
                    throw $this->throw;
                }

                return new Response($this->status);
            }
        };
        $middleware->process($request, $handler);
    }

    /** @return array<string, array{array<string, mixed>, int, UsageSource, string}> */
    public static function countedProvider(): array
    {
        return [
            'project key'              => [['api_key' => ['id' => self::KEY, 'is_system' => false]], 200, UsageSource::PROJECT, self::KEY],
            'system key, not modified' => [['api_key' => ['id' => self::KEY, 'is_system' => true]], 304, UsageSource::SYSTEM, self::KEY],
            'client key'               => [['client_key' => ['id' => self::CLIENT]], 200, UsageSource::CLIENT, self::CLIENT],
            'subscription'             => [['subscription' => true], 200, UsageSource::SUBSCRIPTION, ''],
            'subscription with a key'  => [['subscription' => true, 'api_key' => ['id' => self::KEY, 'is_system' => false]], 200, UsageSource::PROJECT, self::KEY],
            'nothing'                  => [[], 200, UsageSource::ANONYMOUS, ''],
        ];
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('countedProvider')]
    public function testAnsweredRequestsAreCounted(array $attributes, int $status, UsageSource $source, string $id): void
    {
        $this->send($attributes, $status);

        self::assertSame([[$source, $id, 'calendar']], $this->added);
    }

    /** @return array<string, array{int}> */
    public static function refusedProvider(): array
    {
        return ['400' => [400], '403' => [403], '404' => [404], '429' => [429], '500' => [500]];
    }

    #[DataProvider('refusedProvider')]
    public function testErrorsAreNotCounted(int $status): void
    {
        $this->send(['api_key' => ['id' => self::KEY, 'is_system' => false]], $status);

        self::assertSame([], $this->added);
    }

    public function testAnExceptionIsNotCounted(): void
    {
        try {
            $this->send([], 200, 'GET', new \RuntimeException('boom'));
            self::fail('The exception should propagate');
        } catch (\RuntimeException) {
            self::assertSame([], $this->added);
        }
    }

    public function testOptionsIsNotCounted(): void
    {
        $this->send([], 200, 'OPTIONS');

        self::assertSame([], $this->added);
    }

    public function testRouteNames(): void
    {
        self::assertSame('calendar', UsageCountingMiddleware::routeName(''));
        self::assertSame('calendar', UsageCountingMiddleware::routeName(null));
        self::assertSame('calendars', UsageCountingMiddleware::routeName('metadata'));
        self::assertSame('events', UsageCountingMiddleware::routeName('events'));
    }
}
