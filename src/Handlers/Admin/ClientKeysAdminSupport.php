<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Handlers\Admin;

use LiturgicalCalendar\Api\Http\Exception\ForbiddenException;
use LiturgicalCalendar\Api\Http\Exception\NotFoundException;
use LiturgicalCalendar\Api\Http\Exception\UnauthorizedException;
use LiturgicalCalendar\Api\Http\Exception\UnprocessableContentException;
use LiturgicalCalendar\Api\Http\Middleware\OidcAuthMiddleware;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Shared request checks for the client-key and installation admin handlers.
 */
trait ClientKeysAdminSupport
{
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /**
     * @return string The admin's OIDC subject.
     */
    private function requireAdmin(ServerRequestInterface $request): string
    {
        /** @var array{sub?: string, roles?: array<string>}|null $oidcUser */
        $oidcUser = $request->getAttribute('oidc_user');
        if ($oidcUser === null) {
            throw new UnauthorizedException('Authentication required');
        }
        if (!OidcAuthMiddleware::isAdmin($oidcUser)) {
            throw new ForbiddenException('Admin role required');
        }
        $adminId = $oidcUser['sub'] ?? '';
        if ($adminId === '') {
            throw new UnauthorizedException('Invalid authentication token');
        }

        return $adminId;
    }

    /**
     * @return list<string> Path segments after `/admin/{$root}`.
     */
    private function subPath(ServerRequestInterface $request, string $root): array
    {
        $parts = explode('/', trim($request->getUri()->getPath(), '/'));
        $index = array_search($root, $parts, true);
        if ($index === false) {
            throw new NotFoundException('Not found');
        }

        return array_values(array_slice($parts, $index + 1));
    }

    private function requireUuid(string $id, string $what): string
    {
        if (preg_match(self::UUID_PATTERN, $id) !== 1) {
            throw new NotFoundException($what . ' not found');
        }

        return strtolower($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function bodyOf(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return [];
        }
        $out = [];
        foreach ($body as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function requireReason(array $body): string
    {
        $reason = isset($body['reason']) && is_string($body['reason']) ? trim($body['reason']) : '';
        if ($reason === '') {
            throw new UnprocessableContentException('A non-empty "reason" is required');
        }
        if (mb_strlen($reason) > 1000) {
            throw new UnprocessableContentException('"reason" must be at most 1000 characters');
        }

        return $reason;
    }

    /**
     * An RFC 3339 date-time with an offset or `Z`, with or without fractional seconds (JavaScript's `toISOString()` sends
     * `2026-12-01T00:00:00.000Z`). Dates that would roll over (`2026-02-30`) are refused, and so is a NUL byte, which
     * would make `createFromFormat()` throw a ValueError.
     */
    private function parseRfc3339(mixed $value, string $field): \DateTimeImmutable
    {
        if (is_string($value) && !str_contains($value, "\0")) {
            foreach ([\DATE_ATOM, 'Y-m-d\\TH:i:s.uP'] as $format) {
                $date = \DateTimeImmutable::createFromFormat($format, $value);
                $err  = \DateTimeImmutable::getLastErrors();
                if ($date !== false && ( $err === false || ( $err['warning_count'] === 0 && $err['error_count'] === 0 ) )) {
                    return $date;
                }
            }
        }

        throw new UnprocessableContentException(sprintf('"%s" must be an RFC 3339 date-time, e.g. 2026-12-01T00:00:00+00:00', $field));
    }

    private function parseDays(ServerRequestInterface $request): int
    {
        $raw = $request->getQueryParams()['days'] ?? null;
        if ($raw === null || $raw === '') {
            return 30;
        }
        if (!is_string($raw) || preg_match('/^[0-9]+$/', $raw) !== 1 || (int) $raw < 1 || (int) $raw > 365) {
            throw new UnprocessableContentException('"days" must be an integer from 1 to 365');
        }

        return (int) $raw;
    }
}
