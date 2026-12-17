<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\AbstractHandler;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestContentType;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Admin route for developer API keys:
 * - PATCH /admin/api-keys/{id}   body {"rate_limit": n}
 *
 * Developers may choose a limit up to `API_KEY_DEFAULT_RATE_LIMIT` (1000 unless set otherwise); only an administrator
 * can set a higher one, here. The update commits together with its audit_log row, so the repositories must share one
 * connection, as they do by default (`Connection::getInstance()`).
 */
final class ApiKeyAdminHandler extends AbstractHandler
{
    use ClientKeysAdminSupport;

    private ?ApiKeyRepository $keys;
    private ?AuditLogRepository $audit;

    public function __construct(?ApiKeyRepository $keys = null, ?AuditLogRepository $audit = null)
    {
        parent::__construct();
        $this->keys  = $keys;
        $this->audit = $audit;

        $this->allowedRequestMethods      = [RequestMethod::PATCH];
        $this->allowedAcceptHeaders       = [AcceptHeader::JSON];
        $this->allowedRequestContentTypes = [RequestContentType::JSON];
        $this->allowCredentials           = true;
    }

    private function keys(): ApiKeyRepository
    {
        return $this->keys ??= new ApiKeyRepository();
    }

    private function audit(): AuditLogRepository
    {
        return $this->audit ??= new AuditLogRepository();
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

        $adminId = $this->requireAdmin($request);
        $sub     = $this->subPath($request, 'api-keys');

        if (count($sub) !== 1) {
            if ($sub === []) {
                throw new MethodNotAllowedException();
            }
            throw new NotFoundException('Not found');
        }

        return $this->setRateLimit($request, $response, $adminId, $this->requireUuid($sub[0], 'API key'));
    }

    private function setRateLimit(ServerRequestInterface $request, ResponseInterface $response, string $adminId, string $id): ResponseInterface
    {
        $old = $this->keys()->getById($id);
        if ($old === null) {
            throw new NotFoundException('API key not found');
        }

        $limit = $this->bodyOf($request)['rate_limit'] ?? null;
        if (!is_int($limit) || $limit < 1) {
            throw new UnprocessableContentException('"rate_limit" must be an integer of at least 1');
        }
        if ($limit > 2147483647) {
            throw new UnprocessableContentException('"rate_limit" may be at most 2147483647');
        }

        $oldLimit = $old['rate_limit_per_hour'] ?? null;
        $this->keys()->transactional(function () use ($id, $limit, $oldLimit, $adminId): void {
            $this->keys()->setRateLimit($id, $limit);
            $this->audit()->log($adminId, 'api_key.set_rate_limit', 'api_key', $id, [
                'key_id' => $id,
                'old'    => $oldLimit,
                'new'    => $limit,
            ]);
        });

        $key = $this->keys()->getById($id);
        if ($key === null) {
            throw new NotFoundException('API key not found');
        }
        // The owner's id is not part of the key row the applications endpoints return.
        unset($key['zitadel_user_id']);

        return $this->encodeResponseBody($response, $key);
    }
}
