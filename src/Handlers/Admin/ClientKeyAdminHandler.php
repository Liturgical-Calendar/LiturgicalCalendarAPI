<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\AbstractHandler;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestContentType;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Enum\StatusCode;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Admin routes for public client keys:
 * - GET  /admin/client-keys
 * - POST /admin/client-keys                  (mint; plaintext returned once)
 * - POST /admin/client-keys/{id}/revoke
 * - GET  /admin/client-keys/{id}/usage?days=
 *
 * Each mutation commits together with its audit_log row. The repositories must therefore share one connection, as
 * they do by default (`Connection::getInstance()`).
 */
final class ClientKeyAdminHandler extends AbstractHandler
{
    use ClientKeysAdminSupport;

    private ?ClientKeyRepository $keys;
    private ?InstallationRepository $installations;
    private ?AuditLogRepository $audit;

    public function __construct(
        ?ClientKeyRepository $keys = null,
        ?InstallationRepository $installations = null,
        ?AuditLogRepository $audit = null
    ) {
        parent::__construct();
        $this->keys          = $keys;
        $this->installations = $installations;
        $this->audit         = $audit;

        $this->allowedRequestMethods      = [RequestMethod::GET, RequestMethod::POST];
        $this->allowedAcceptHeaders       = [AcceptHeader::JSON];
        $this->allowedRequestContentTypes = [RequestContentType::JSON];
        $this->allowCredentials           = true;
    }

    private function keys(): ClientKeyRepository
    {
        return $this->keys ??= new ClientKeyRepository();
    }

    private function installations(): InstallationRepository
    {
        return $this->installations ??= new InstallationRepository();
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
        $sub     = $this->subPath($request, 'client-keys');

        if ($method === RequestMethod::GET) {
            if ($sub === []) {
                return $this->encodeResponseBody($response, ['client_keys' => $this->keys()->list()]);
            }
            if (count($sub) === 2 && $sub[1] === 'usage') {
                $id = $this->requireUuid($sub[0], 'Client key');
                $this->requireKey($id);

                return $this->encodeResponseBody($response, [
                    'client_key_id' => $id,
                    'usage'         => $this->installations()->usageForClientKey($id, $this->parseDays($request)),
                ]);
            }
        }

        if ($method === RequestMethod::POST) {
            if ($sub === []) {
                return $this->mint($request, $response, $adminId);
            }
            if (count($sub) === 2 && $sub[1] === 'revoke') {
                return $this->revoke($request, $response, $adminId, $sub[0]);
            }
        }

        if ($sub === [] || count($sub) === 2) {
            throw new MethodNotAllowedException();
        }
        throw new NotFoundException('Not found');
    }

    private function requireKey(string $id): void
    {
        if ($this->keys()->getById($id) === null) {
            throw new NotFoundException('Client key not found');
        }
    }

    private function mint(ServerRequestInterface $request, ResponseInterface $response, string $adminId): ResponseInterface
    {
        $body      = $this->bodyOf($request);
        $component = isset($body['component']) && is_string($body['component']) ? trim($body['component']) : '';
        $version   = isset($body['component_version']) && is_string($body['component_version']) ? trim($body['component_version']) : '';
        $env       = $body['environment'] ?? null;
        $notes     = isset($body['notes']) && is_string($body['notes']) && trim($body['notes']) !== '' ? trim($body['notes']) : null;

        if ($component === '' || mb_strlen($component) > 100) {
            throw new UnprocessableContentException('"component" is required (at most 100 characters)');
        }
        if ($version === '' || mb_strlen($version) > 50) {
            throw new UnprocessableContentException('"component_version" is required (at most 50 characters)');
        }
        if ($env !== 'live' && $env !== 'test') {
            throw new UnprocessableContentException('"environment" must be "live" or "test"');
        }
        if (isset($body['notes']) && !is_string($body['notes'])) {
            throw new UnprocessableContentException('"notes" must be a string');
        }

        // The key and its audit row commit together: a failed audit must not leave a stored key whose plaintext was
        // never delivered.
        $minted = $this->keys()->transactional(function () use ($component, $version, $env, $notes, $adminId): array {
            $minted = $this->keys()->generate($component, $version, $env, $notes, $adminId);
            $id     = is_string($minted['record']['id'] ?? null) ? $minted['record']['id'] : null;
            $this->audit()->log($adminId, 'client_key.mint', 'client_key', $id, [
                'component'         => $component,
                'component_version' => $version,
                'environment'       => $env,
            ]);

            return $minted;
        });

        return $this->encodeResponseBody($response, ['key' => $minted['key'], 'record' => $minted['record']], StatusCode::CREATED);
    }

    private function revoke(ServerRequestInterface $request, ResponseInterface $response, string $adminId, string $rawId): ResponseInterface
    {
        $id     = $this->requireUuid($rawId, 'Client key');
        $reason = $this->requireReason($this->bodyOf($request));
        $this->requireKey($id);

        $this->keys()->transactional(function () use ($id, $adminId, $reason): void {
            if (!$this->keys()->revoke($id, $adminId, $reason)) {
                throw new ConflictException('Client key is already revoked');
            }
            $this->audit()->log($adminId, 'client_key.revoke', 'client_key', $id, ['reason' => $reason]);
        });

        return $this->encodeResponseBody($response, ['revoked' => true, 'id' => $id]);
    }
}
