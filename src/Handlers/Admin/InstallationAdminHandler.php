<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Admin;

use LiturgicalCalendar\Api\Handlers\AbstractHandler;
use LiturgicalCalendar\Api\Http\Enum\AcceptabilityLevel;
use LiturgicalCalendar\Api\Http\Enum\AcceptHeader;
use LiturgicalCalendar\Api\Http\Enum\RequestContentType;
use LiturgicalCalendar\Api\Http\Enum\RequestMethod;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Http\Exception\MethodNotAllowedException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Http\Logs\LoggerFactory;
use LiturgicalCalendar\Api\Repositories\AuditLogRepository;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;
use LiturgicalCalendar\Api\Repositories\InstallationRepository;
use LiturgicalCalendar\Api\Services\ClientKeys\BlockedHostCache;
use LiturgicalCalendar\Api\Services\ClientKeys\RedisKeyValueStore;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Admin routes for websites recorded by client keys:
 * - GET  /admin/installations                 (filters: client_key_id, component, blocked, first_seen_since/until, limit, offset)
 * - POST /admin/installations/{id}/block
 * - POST /admin/installations/{id}/unblock
 * - POST /admin/installations/bulk-block
 * - GET  /admin/installations/{id}/usage?days=
 * - GET  /admin/installations/summary?days=    (totals, and counts per component: every component a website was seen with)
 *
 * Each mutation commits together with its audit_log row (the repositories share one connection, as they do by
 * default); the block-list cache is invalidated only after that commit.
 */
final class InstallationAdminHandler extends AbstractHandler
{
    use ClientKeysAdminSupport;

    private ?InstallationRepository $installations;
    private ?ClientKeyRepository $keys;
    private ?BlockedHostCache $cache;
    private ?AuditLogRepository $audit;

    public function __construct(
        ?InstallationRepository $installations = null,
        ?ClientKeyRepository $keys = null,
        ?BlockedHostCache $cache = null,
        ?AuditLogRepository $audit = null
    ) {
        parent::__construct();
        $this->installations = $installations;
        $this->keys          = $keys;
        $this->cache         = $cache;
        $this->audit         = $audit;

        $this->allowedRequestMethods      = [RequestMethod::GET, RequestMethod::POST];
        $this->allowedAcceptHeaders       = [AcceptHeader::JSON];
        $this->allowedRequestContentTypes = [RequestContentType::JSON];
        $this->allowCredentials           = true;
    }

    private function installations(): InstallationRepository
    {
        return $this->installations ??= new InstallationRepository();
    }

    private function keys(): ClientKeyRepository
    {
        return $this->keys ??= new ClientKeyRepository();
    }

    private function cache(): BlockedHostCache
    {
        if ($this->cache === null) {
            $logger      = LoggerFactory::create('client_keys', null, 30, false, true, false);
            $this->cache = new BlockedHostCache($this->installations(), RedisKeyValueStore::fromEnv($logger), $logger);
        }

        return $this->cache;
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
        $sub     = $this->subPath($request, 'installations');

        if ($method === RequestMethod::GET) {
            if ($sub === []) {
                return $this->list($request, $response);
            }
            if ($sub === ['summary']) {
                return $this->encodeResponseBody($response, $this->installations()->summary($this->parseDays($request)));
            }
            if (count($sub) === 2 && $sub[1] === 'usage') {
                $id = $this->requireInstallation($sub[0]);

                return $this->encodeResponseBody($response, [
                    'installation_id' => $id,
                    'usage'           => $this->installations()->usageForInstallation($id, $this->parseDays($request)),
                ]);
            }
        }

        if ($method === RequestMethod::POST) {
            if ($sub === ['bulk-block']) {
                return $this->bulkBlock($request, $response, $adminId);
            }
            if (count($sub) === 2 && $sub[1] === 'block') {
                return $this->block($request, $response, $adminId, $sub[0]);
            }
            if (count($sub) === 2 && $sub[1] === 'unblock') {
                return $this->unblock($response, $adminId, $sub[0]);
            }
        }

        if ($sub === [] || count($sub) === 2 || $sub === ['bulk-block'] || $sub === ['summary']) {
            throw new MethodNotAllowedException();
        }
        throw new NotFoundException('Not found');
    }

    private function requireInstallation(string $rawId): string
    {
        $id = $this->requireUuid($rawId, 'Website');
        if ($this->installations()->getById($id) === null) {
            throw new NotFoundException('Website not found');
        }

        return $id;
    }

    private function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $q       = $request->getQueryParams();
        $filters = [];

        if (isset($q['client_key_id']) && $q['client_key_id'] !== '') {
            if (!is_string($q['client_key_id']) || preg_match(self::UUID_PATTERN, $q['client_key_id']) !== 1) {
                throw new UnprocessableContentException('"client_key_id" must be a UUID');
            }
            $filters['client_key_id'] = strtolower($q['client_key_id']);
        }
        if (isset($q['component']) && $q['component'] !== '') {
            if (!is_string($q['component'])) {
                throw new UnprocessableContentException('"component" must be a string');
            }
            $filters['component'] = $q['component'];
        }
        if (isset($q['blocked']) && $q['blocked'] !== '') {
            $blocked = is_string($q['blocked']) ? filter_var($q['blocked'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : null;
            if ($blocked === null) {
                throw new UnprocessableContentException('"blocked" must be true or false');
            }
            $filters['blocked'] = $blocked;
        }
        foreach (['first_seen_since', 'first_seen_until'] as $field) {
            if (isset($q[$field]) && $q[$field] !== '') {
                $filters[$field] = $this->parseRfc3339($q[$field], $field)->format('Y-m-d\\TH:i:s.uP');
            }
        }

        $limit  = $this->intParam($q['limit'] ?? null, 'limit', 1, 500, 100);
        $offset = $this->intParam($q['offset'] ?? null, 'offset', 0, PHP_INT_MAX, 0);

        return $this->encodeResponseBody($response, [
            'installations' => $this->installations()->list($filters, $limit, $offset),
            'limit'         => $limit,
            'offset'        => $offset,
        ]);
    }

    private function intParam(mixed $raw, string $name, int $min, int $max, int $default): int
    {
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (!is_string($raw) || preg_match('/^[0-9]{1,18}$/', $raw) !== 1 || (int) $raw < $min || (int) $raw > $max) {
            throw new UnprocessableContentException(sprintf('"%s" must be an integer from %d to %d', $name, $min, $max));
        }

        return (int) $raw;
    }

    private function block(ServerRequestInterface $request, ResponseInterface $response, string $adminId, string $rawId): ResponseInterface
    {
        $id     = $this->requireUuid($rawId, 'Website');
        $reason = $this->requireReason($this->bodyOf($request));
        $id     = $this->requireInstallation($id);

        $this->installations()->transactional(function () use ($id, $adminId, $reason): void {
            if (!$this->installations()->block($id, $adminId, $reason)) {
                throw new ConflictException('Website is already blocked');
            }
            $this->audit()->log($adminId, 'installation.block', 'installation', $id, ['reason' => $reason]);
        });
        $this->cache()->invalidate();

        return $this->encodeResponseBody($response, ['blocked' => true, 'id' => $id]);
    }

    private function unblock(ResponseInterface $response, string $adminId, string $rawId): ResponseInterface
    {
        $id = $this->requireInstallation($rawId);

        $this->installations()->transactional(function () use ($id, $adminId): void {
            if (!$this->installations()->unblock($id, $adminId)) {
                throw new ConflictException('Website is not blocked');
            }
            $this->audit()->log($adminId, 'installation.unblock', 'installation', $id);
        });
        $this->cache()->invalidate();

        return $this->encodeResponseBody($response, ['blocked' => false, 'id' => $id]);
    }

    private function bulkBlock(ServerRequestInterface $request, ResponseInterface $response, string $adminId): ResponseInterface
    {
        $body  = $this->bodyOf($request);
        $keyId = isset($body['client_key_id']) && is_string($body['client_key_id']) ? $body['client_key_id'] : '';
        if (preg_match(self::UUID_PATTERN, $keyId) !== 1) {
            throw new UnprocessableContentException('"client_key_id" must be a UUID');
        }
        $keyId  = strtolower($keyId);
        $from   = $this->parseRfc3339($body['from'] ?? null, 'from');
        $until  = $this->parseRfc3339($body['until'] ?? null, 'until');
        $reason = $this->requireReason($body);
        if ($from >= $until) {
            throw new UnprocessableContentException('"from" must be before "until"');
        }
        if ($this->keys()->getById($keyId) === null) {
            throw new NotFoundException('Client key not found');
        }

        $count = $this->installations()->transactional(function () use ($keyId, $from, $until, $adminId, $reason): int {
            $count = $this->installations()->bulkBlock($keyId, $from, $until, $adminId, $reason);
            $this->audit()->log($adminId, 'installation.bulk_block', 'client_key', $keyId, [
                'from'   => $from->format('Y-m-d\\TH:i:s.uP'),
                'until'  => $until->format('Y-m-d\\TH:i:s.uP'),
                'reason' => $reason,
                'count'  => $count,
            ]);

            return $count;
        });
        $this->cache()->invalidate();

        return $this->encodeResponseBody($response, ['blocked' => $count, 'client_key_id' => $keyId]);
    }
}
