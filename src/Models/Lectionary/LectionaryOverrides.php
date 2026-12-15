<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Models\Lectionary;

/**
 * The citations that one bishops' conference's lectionary prints differently from the base
 * lectionary of its language (issue #1126).
 *
 * A lectionary section holds one complete file per LANGUAGE (`{section}/it.json`). A conference whose
 * printed lectionary departs from it records only the departures, in a sparse file named by full
 * LOCALE, in the section's `overrides` folder (`{section}/overrides/it_IT.json`):
 *
 * ```json
 * { "Lent2": { "gospel_acclamation": "…" } }
 * ```
 *
 * The folder is a child of the section, not the section itself, because everything that lists a section's
 * files (the temporale and missal write routes, the readiness checker, the `covers` step) takes each one to
 * be a language the corpus is complete in.
 *
 * An override changes the value of a citation, never the shape of an entry. {@see self::merge()} is total:
 * whatever the override holds, the result has exactly the keys of the base. A path the base does not have
 * is ignored here, so that a mistake in a sparse file cannot take a calendar down, and is reported by
 * `composer lint:lectionary-overrides` ({@see \LiturgicalCalendar\Api\Services\Lectionary\LectionaryOverridesLinter}).
 */
final class LectionaryOverrides
{
    /** The folder, inside a lectionary section, that holds the section's sparse per-locale files. */
    public const string FOLDER = 'overrides';

    /**
     * The override file that goes with a base lectionary file, or null when the locale has none.
     *
     * @param string $baseFile The language's complete file, e.g. `…/sanctorum/it.json`.
     * @param string $locale   The full locale the calendar is requested in, e.g. `it_IT`.
     */
    public static function fileFor(string $baseFile, string $locale): ?string
    {
        $canonical = \Locale::canonicalize($locale);
        if (null === $canonical || false === self::isFullLocale($canonical)) {
            // A bare language has no overrides: it IS the base.
            return null;
        }

        $file = dirname($baseFile) . DIRECTORY_SEPARATOR . self::FOLDER . DIRECTORY_SEPARATOR . $canonical . '.json';

        return is_file($file) && is_readable($file) ? $file : null;
    }

    /**
     * Whether an override file may be named by this locale: a language with at least one more subtag, and
     * none of the keywords (`it_IT@calendar=gregorian`) that a locale may also carry.
     */
    public static function isFullLocale(string $locale): bool
    {
        return 1 === preg_match('/^[A-Za-z]+(?:_[A-Za-z0-9]+)+$/D', $locale);
    }

    /**
     * Lay the overrides over the base, field by field.
     *
     * An empty string overrides like any other value: it says that the conference's book prints no
     * citation where the base has one.
     *
     * @param array<mixed> $base
     * @param array<mixed> $overrides
     * @return array<mixed> An array with the keys of `$base`, and no others.
     */
    public static function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            if (false === array_key_exists($key, $base)) {
                continue;
            }
            if (is_array($value) && is_array($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } elseif (is_string($value) && is_string($base[$key])) {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
