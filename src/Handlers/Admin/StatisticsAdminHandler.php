<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\AbstractHandler;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestContentType;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Repositories\UsageRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /admin/statistics?days=: per-application, per-component and per-route request figures, for administrators.
 */
final class StatisticsAdminHandler extends AbstractHandler
{
    use ClientKeysAdminSupport;

    private ?UsageRepository $usage;

    public function __construct(?UsageRepository $usage = null)
    {
        parent::__construct();
        $this->usage = $usage;

        $this->allowedRequestMethods      = [RequestMethod::GET, RequestMethod::HEAD];
        $this->allowedAcceptHeaders       = [AcceptHeader::JSON];
        $this->allowedRequestContentTypes = [RequestContentType::JSON];
        $this->allowCredentials           = true;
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
        $response = $response->withHeader('Content-Type', $mime)->withHeader('Cache-Control', 'no-store');

        $this->requireAdmin($request);
        if ($this->subPath($request, 'statistics') !== []) {
            throw new NotFoundException('Not found');
        }
        $days = $this->parseDays($request);

        $summary = ( $this->usage ?? new UsageRepository() )->adminSummary($days, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return $this->encodeResponseBody($response, $summary);
    }
}
