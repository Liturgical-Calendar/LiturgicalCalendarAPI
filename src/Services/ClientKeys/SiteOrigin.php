<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\ClientKeys;

/**
 * A browser `Origin` header, normalised into the website a public client key is recorded against.
 *
 * `origin` is `scheme://host[:port]` (default ports dropped). `website` is the host lowercased, IDN converted to
 * punycode, trailing dot removed and one leading `www.` removed; scheme and port are ignored. `isPublic` is false for
 * hosts no public site has (single-label names, non-public TLDs, `home.arpa`, non-global IP literals).
 * Nothing is resolved or fetched.
 */
final readonly class SiteOrigin
{
    public const MAX_LENGTH = 255;

    /** TLDs that name no public site (RFC 6761, RFC 6762, RFC 8375 and common private-network conventions). */
    private const INTERNAL_TLDS = [
        'localhost',
        'local',
        'localdomain',
        'internal',
        'intranet',
        'lan',
        'home',
        'corp',
        'private',
        'test',
        'example',
        'invalid',
    ];

    private function __construct(
        public string $origin,
        public string $website,
        public bool $isPublic
    ) {
    }

    /** The site behind an Origin header, or null when it is not an http(s) origin of at most 255 characters. */
    public static function fromHeader(string $header): ?self
    {
        if ($header === '' || $header === 'null' || strlen($header) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7F]/', $header) === 1) {
            return null;
        }
        $parts = parse_url($header);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $host = strtolower($parts['host']);
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            if (filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
                return null;
            }
            $website = $host;
        } else {
            $host = rtrim($host, '.');
            if ($host === '') {
                return null;
            }
            if (preg_match('/^[\x00-\x7F]+$/', $host) !== 1) {
                $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
                if ($ascii === false) {
                    return null;
                }
                $host = strtolower($ascii);
            }
            if (preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)*$/', $host) !== 1) {
                return null;
            }
            $website = $host;
            if (str_starts_with($website, 'www.') && strlen($website) > 4) {
                $website = substr($website, 4);
            }
        }

        $port    = $parts['port'] ?? null;
        $default = $scheme === 'https' ? 443 : 80;
        $origin  = $scheme . '://' . $host . ( $port !== null && $port !== $default ? ':' . $port : '' );
        if (strlen($origin) > self::MAX_LENGTH) {
            return null;
        }

        return new self($origin, $website, !self::isInternal($host));
    }

    /** A host no public site has: see the class comment. */
    public static function isInternal(string $host): bool
    {
        $host = strtolower($host);
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return !self::isPublicIp(substr($host, 1, -1));
        }
        $host = rtrim($host, '.');
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            return !self::isPublicIp($host);
        }
        $labels = explode('.', $host);
        $tld    = end($labels);
        // A single label, an empty one (a..b); a numeric last label (no TLD is numeric or hexadecimal:
        // 2130706433, 127.1, 0x7f000001 are addresses in disguise).
        if (count($labels) < 2 || in_array('', $labels, true) || ctype_digit($tld) || preg_match('/^0x[0-9a-f]+$/', $tld) === 1) {
            return true;
        }
        return in_array($tld, self::INTERNAL_TLDS, true) || $host === 'home.arpa' || str_ends_with($host, '.home.arpa');
    }

    private static function isPublicIp(string $ip): bool
    {
        $packed = inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16) {
            // An IPv4 address mapped into IPv6 (::ffff:0:0/96), however it is spelled, is judged as the IPv4 address.
            if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
                return self::isPublicIpv4((string) inet_ntop(substr($packed, 12)));
            }
            // Only global unicast (2000::/3) is public. The documentation prefix 3fff::/20 (RFC 9637) lies inside
            // 2000::/3 and is unknown to the filter; 6to4 (2002::/16, deprecated by RFC 7526) is refused.
            return ( ord($packed[0]) & 0xe0 ) === 0x20
                && !( $packed[0] === "\x3f" && $packed[1] === "\xff" && ( ord($packed[2]) & 0xf0 ) === 0 )
                && !str_starts_with($packed, "\x20\x02")
                && filter_var((string) inet_ntop($packed), FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
        }
        return self::isPublicIpv4($ip);
    }

    private static function isPublicIpv4(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }
        // Shared address space (CGNAT, RFC 6598) and multicast (224/4), not public whatever the filter says.
        return !self::inIpv4Range($ip, '100.64.0.0', 10) && !self::inIpv4Range($ip, '224.0.0.0', 4);
    }

    private static function inIpv4Range(string $ip, string $base, int $bits): bool
    {
        $a = ip2long($ip);
        $b = ip2long($base);
        if ($a === false || $b === false) {
            return false;
        }
        $mask = -1 << ( 32 - $bits );
        return ( $a & $mask ) === ( $b & $mask );
    }
}
