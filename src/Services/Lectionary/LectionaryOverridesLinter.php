<?php

declare(strict_types=1);

namespace LiturgicalCalendar\Api\Services\Lectionary;

use LiturgicalCalendar\Api\Enum\LitLocale;
use LiturgicalCalendar\Api\Models\Lectionary\LectionaryOverrides;

/**
 * Checks the sparse per-locale lectionary files against the base files they are laid over (#1126).
 *
 * The calendar ignores an override that the base has no place for, so without this check a misspelled
 * event key or field would leave the base citation in use and nobody would know. What it enforces:
 *
 * - the file is named by a full locale that a calendar can be requested in, and the section has a base file for that locale's language;
 * - every path in it exists in the base, with the same kind of value: an override never changes an
 *   entry's shape;
 * - every value differs from the base. The file's only purpose is to say what differs, and a value
 *   that repeats the base would silently keep the old citation when the base is corrected.
 */
final class LectionaryOverridesLinter
{
    /** @var list<string> */
    private array $failures = [];

    private int $files = 0;

    private int $citations = 0;

    /**
     * @param list<string> $sectionFolders The folders that hold one `{language}.json` per language.
     */
    public function lint(array $sectionFolders): void
    {
        foreach ($sectionFolders as $sectionFolder) {
            $folder = $sectionFolder . DIRECTORY_SEPARATOR . LectionaryOverrides::FOLDER;
            foreach (glob($folder . DIRECTORY_SEPARATOR . '*.json') ?: [] as $file) {
                ++$this->files;
                $this->lintFile($sectionFolder, $file);
            }
        }
    }

    /** @return list<string> */
    public function failures(): array
    {
        return $this->failures;
    }

    public function fileCount(): int
    {
        return $this->files;
    }

    public function citationCount(): int
    {
        return $this->citations;
    }

    private function lintFile(string $sectionFolder, string $file): void
    {
        $locale   = basename($file, '.json');
        $label    = basename($sectionFolder) . '/' . LectionaryOverrides::FOLDER . '/' . $locale . '.json';
        $language = \Locale::getPrimaryLanguage($locale);

        if (null === $language || false === LectionaryOverrides::isFullLocale($locale) || \Locale::canonicalize($locale) !== $locale) {
            $this->failures[] = "{$label}: the file must be named by a full locale in canonical form (e.g. it_IT), not '{$locale}'";
            return;
        }

        if (false === LitLocale::isValid($locale)) {
            $this->failures[] = "{$label}: '{$locale}' is not a locale a calendar can be requested in, so the file would never be used";
            return;
        }

        $baseFile = $sectionFolder . DIRECTORY_SEPARATOR . $language . '.json';
        if (false === is_file($baseFile)) {
            $this->failures[] = "{$label}: the section has no {$language}.json for it to override";
            return;
        }

        $overrides = $this->decode($file, $label);
        $base      = $this->decode($baseFile, basename($sectionFolder) . '/' . $language . '.json');
        if (null === $overrides || null === $base) {
            return;
        }

        $this->compare($base, $overrides, $label, []);
    }

    /** @return array<mixed>|null */
    private function decode(string $file, string $label): ?array
    {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (false === is_array($decoded)) {
            $this->failures[] = "{$label}: not a JSON object";
            return null;
        }
        return $decoded;
    }

    /**
     * @param array<mixed> $base
     * @param array<mixed> $overrides
     * @param list<string> $path
     */
    private function compare(array $base, array $overrides, string $label, array $path): void
    {
        foreach ($overrides as $key => $value) {
            $here  = [...$path, (string) $key];
            $where = $label . ': ' . implode('/', $here);

            if (false === array_key_exists($key, $base)) {
                $this->failures[] = "{$where} — the base file has nothing here, so the calendar ignores it";
                continue;
            }

            if (is_array($value) && is_array($base[$key])) {
                if ([] === $value) {
                    $this->failures[] = "{$where} — overrides nothing; remove it";
                    continue;
                }
                $this->compare($base[$key], $value, $label, $here);
                continue;
            }

            if (false === is_string($value) || false === is_string($base[$key])) {
                $this->failures[] = "{$where} — an override may not change the shape of an entry, so the calendar ignores it";
                continue;
            }

            ++$this->citations;
            if ($value === $base[$key]) {
                $this->failures[] = "{$where} — \"{$value}\" repeats the base; an override file records only what differs";
            }
        }
    }
}
