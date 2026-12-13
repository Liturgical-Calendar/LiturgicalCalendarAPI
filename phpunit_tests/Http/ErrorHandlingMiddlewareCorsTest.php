<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Tests\Http;

use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Middleware\ErrorHandlingMiddleware;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ErrorHandlingMiddlewareCorsTest extends TestCase
{
    /**
     * The middleware installs process-wide handlers in its constructor; restore them.
     *
     * @param list<string> $allowed
     */
    private function errorResponse(array $allowed, bool $publicRead, string $origin): ResponseInterface
    {
        $middleware = new ErrorHandlingMiddleware(new Psr17Factory(), false, $allowed, null, $publicRead);
        $handler    = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new ForbiddenException('blocked');
            }
        };

        try {
            return $middleware->process(new ServerRequest('GET', '/calendar', ['Origin' => $origin]), $handler);
        } finally {
            restore_error_handler();
            restore_exception_handler();
        }
    }

    public function testPublicReadRouteAnswersUnlistedOriginWithWildcardAndNoCredentials(): void
    {
        $response = $this->errorResponse(['https://listed.example'], true, 'https://other.example');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('*', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
    }

    public function testNonPublicRouteAddsNoCorsHeadersForUnlistedOrigin(): void
    {
        $response = $this->errorResponse(['https://listed.example'], false, 'https://other.example');

        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
        self::assertFalse($response->hasHeader('Access-Control-Allow-Credentials'));
    }

    public function testListedOriginIsReflectedWithCredentialsOnEitherKindOfRoute(): void
    {
        foreach ([true, false] as $publicRead) {
            $response = $this->errorResponse(['https://listed.example'], $publicRead, 'https://listed.example');

            self::assertSame('https://listed.example', $response->getHeaderLine('Access-Control-Allow-Origin'));
            self::assertSame('true', $response->getHeaderLine('Access-Control-Allow-Credentials'));
        }
    }
}
