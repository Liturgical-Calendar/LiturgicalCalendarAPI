<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers;

use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestContentType;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\ServiceUnavailableException;
use LiturgicalCalendar\Api\Repositories\UsageRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /statistics: usage totals open to anyone holding a key. Names no application, website or owner.
 */
final class StatisticsHandler extends AbstractHandler
{
    private ?UsageRepository $usage;

    public function __construct(?UsageRepository $usage = null)
    {
        parent::__construct();
        $this->usage = $usage;

        $this->allowedRequestMethods      = [RequestMethod::GET, RequestMethod::HEAD];
        $this->allowedAcceptHeaders       = [AcceptHeader::JSON];
        $this->allowedRequestContentTypes = [RequestContentType::JSON];
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $response = static::initResponse($request);
        $method   = RequestMethod::tryFrom($request->getMethod());

        if ($method === RequestMethod::OPTIONS) {
            return $this->handlePreflightRequest($request, $response);
        }

        $response = $this->setAccessControlAllowOriginHeader($request, $response);
        $this->validateRequestMethod($request);
        $mime     = $this->validateAcceptHeader($request, AcceptabilityLevel::LAX);
        $response = $response->withHeader('Content-Type', $mime);

        if ($this->usage === null && !Connection::isConfigured()) {
            throw new ServiceUnavailableException('Usage statistics are not available');
        }

        try {
            $summary = ( $this->usage ?? new UsageRepository() )->publicSummary(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        } catch (\PDOException | \RuntimeException $e) {
            throw new ServiceUnavailableException('Usage statistics are not available', $e);
        }

        return $this->encodeResponseBody($response->withHeader('Cache-Control', 'private, max-age=3600'), $summary);
    }
}
