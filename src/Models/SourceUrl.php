<?php

namespace LiturgicalCalendar\Api\Models;

/**
 * The URL of a document a source row rests on, as it goes into the `href` of a calendar message.
 *
 * Source files are hydrated without being validated against their schemas, so the rules the schemas give
 * (an absolute `https://` URL) are enforced here too.
 */
final class SourceUrl
{
    /**
     * Sanitizes a URL, refuses any scheme but https and a URL with no host, and escapes it for HTML.
     *
     * @param string $url The URL the row gives.
     * @param string $field The name of the field, for the error message.
     * @throws \ValueError If the URL is not a valid https:// URL.
     */
    public static function sanitize(string $url, string $field = 'url'): string
    {
        $sanitized = filter_var($url, FILTER_SANITIZE_URL);
        if (false === $sanitized) {
            throw new \ValueError("`metadata.$field` parameter is not a valid URL");
        }
        if (false === str_starts_with(strtolower($sanitized), 'https://')) {
            throw new \ValueError("`metadata.$field` parameter must be an absolute https:// URL");
        }
        $host = parse_url($sanitized, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            throw new \ValueError("`metadata.$field` parameter must name a host");
        }
        return htmlspecialchars($sanitized, ENT_QUOTES);
    }

    /**
     * Puts a language token in place of each `%s` of a URL template, and leaves every other `%` alone, so that a
     * percent-encoded URL (`%20`) is kept as it is rather than read as a format directive.
     *
     * @param string $url The URL template.
     * @param string $lang The language token.
     */
    public static function withLanguage(string $url, string $lang): string
    {
        return str_replace('%s', $lang, $url);
    }
}
