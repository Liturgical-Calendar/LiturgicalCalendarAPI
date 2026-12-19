#!/usr/bin/env php
<?php

/**
 * Guard against a Roman rite diocese repeating, under a key of its own, a celebration that the General Roman Calendar
 * or its nation already has on the same day.
 *
 * The same celebration is not a conflict: a diocese whose patron is St Lawrence names the existing `StLawrenceDeacon`
 * with a `makePatron` row (giving it its own name and, if it ranks it differently, its own grade). A `createNew` row for
 * the same saint on the same day makes a second celebration instead: a single diocese then shows the saint twice, or
 * has its own row refused as coinciding with the general one, and a group of dioceses cannot tell them apart.
 *
 * For every `createNew` row of a Roman diocesan calendar with a fixed date, the celebrations of the same month and day
 * are gathered from the sanctorale missals of the General Roman Calendar (1970, 2002, 2008), the nation's own missal
 * (if its folder exists), the nation's wider regions and the nation itself. Then:
 *
 *  - FAIL if the row's key, without a `_N` suffix, is the key of one of them; or if its name, in a locale of the diocese,
 *    is the name of one of them in that language after normalisation (case, accents and punctuation ignored, the
 *    titles after the first comma, any parenthesis and a leading honorific such as "St", "San", "H." dropped). Convert the row to
 *    `makePatron` of that key.
 *  - WARNING if the normalised names are merely similar (one contains the other, or they are at least 70% alike): a
 *    person should judge whether it is the same saint. Warnings do not change the exit code.
 *
 * Usage:
 *   php scripts/lint-diocesan-duplicates.php      (composer lint:diocesan-duplicates)
 *
 * Exit codes:
 *   0  no diocesan createNew row repeats a celebration of its day (warnings may be printed).
 *   1  at least one does; every offending row is named on stderr.
 */

declare(strict_types=1);

// Refuse any entry that is not the CLI: see the same block in lint-missals.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Router;

Router::$apiFilePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

/**
 * @return array<mixed>
 */
$readJson = static function (string $file): array {
    if (false === is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : [];
};

/**
 * The rows of a source file: a missal is a bare list, a calendar has them under `litcal`.
 *
 * @param array<mixed> $data
 * @return list<array{event_key:string,month:int,day:int,action:string}>
 */
$fixedRows = static function (array $data): array {
    $rows = array_is_list($data) ? $data : ( $data['litcal'] ?? [] );
    $out  = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        if (false === is_array($row)) {
            continue;
        }
        $event = $row['liturgical_event'] ?? $row;
        if (!is_array($event) || !is_string($event['event_key'] ?? null) || !is_int($event['month'] ?? null) || !is_int($event['day'] ?? null)) {
            continue;
        }
        $metadata = is_array($row['metadata'] ?? null) ? $row['metadata'] : [];
        $action   = is_string($metadata['action'] ?? null) ? $metadata['action'] : 'createNew';
        $out[]    = ['event_key' => $event['event_key'], 'month' => $event['month'], 'day' => $event['day'], 'action' => $action];
    }
    return $out;
};

/**
 * The name of a person or mystery, without titles, case, accents or punctuation.
 */
$normaliseName = static function (string $name): string {
    $name = explode(',', preg_replace('/\([^)]*\)/u', '', $name) ?? $name)[0];
    $name = \Normalizer::normalize($name, \Normalizer::FORM_D);
    $name = preg_replace('/\p{Mn}+/u', '', (string) $name) ?? '';
    $name = mb_strtolower($name);
    $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? '';
    $name = trim($name);
    $name = preg_replace('/^(?:(?:h|hh|z|zz|st|sts|s|ss|saint|saints|sainte|san|santo|santa|sant|santi|sante|beato|beata|beati|bl|blessed|heilige|o)\s+)+/u', '', $name) ?? '';
    return trim($name);
};

$missalsFolder = JsonData::MISSALS_FOLDER->path();
$generalMissal = static fn (string $folder): string => strtr(JsonData::MISSAL_FILE->path(), ['{missal_folder}' => $folder]);

/** @var array<string,array<string,string>> $general the sanctorale folder of each general celebration, by "month-day" and key */
$general = [];
foreach (['propriumdesanctis_1970', 'propriumdesanctis_2002', 'propriumdesanctis_2008'] as $folder) {
    foreach ($fixedRows($readJson($generalMissal($folder))) as $row) {
        $general["{$row['month']}-{$row['day']}"][$row['event_key']] = $folder;
    }
}

/** The name of a general celebration in a language, from the latest edition that has it. */
$generalName = static function (string $key, string $language) use ($missalsFolder, $readJson): ?string {
    foreach (['propriumdesanctis_2008', 'propriumdesanctis_2002', 'propriumdesanctis_1970'] as $folder) {
        $names = $readJson("{$missalsFolder}/{$folder}/i18n/{$language}.json");
        if (is_string($names[$key] ?? null)) {
            return $names[$key];
        }
    }
    return null;
};

$failures = [];
$warnings = [];
$checked  = 0;

$diocesanFiles = glob(JsonData::DIOCESAN_CALENDARS_FOLDER->path() . '/*/*/*.json') ?: [];
foreach ($diocesanFiles as $dioceseFile) {
    $diocese  = $readJson($dioceseFile);
    $metadata = is_array($diocese['metadata'] ?? null) ? $diocese['metadata'] : [];
    $nation   = is_string($metadata['nation'] ?? null) ? $metadata['nation'] : null;
    $id       = is_string($metadata['diocese_id'] ?? null) ? $metadata['diocese_id'] : basename(dirname($dioceseFile));
    $locales  = is_array($metadata['locales'] ?? null) ? array_filter($metadata['locales'], 'is_string') : [];
    if (null === $nation) {
        continue;
    }

    // The celebrations of the nation's layers, by day, with their names by locale
    /** @var array<string,array<string,array{source:string,i18n:callable}>> $layered by "month-day" and key */
    $layered     = [];
    $nationalSrc = $readJson(strtr(JsonData::NATIONAL_CALENDAR_FILE->path(), ['{nation}' => $nation]));
    $nationMeta  = is_array($nationalSrc['metadata'] ?? null) ? $nationalSrc['metadata'] : [];
    $addLayer    = static function (array $rows, string $source, callable $i18n) use (&$layered): void {
        foreach ($rows as $row) {
            if (in_array($row['action'], ['createNew', 'makePatron'], true) || 'propriumdesanctis' === substr($source, 0, 17)) {
                $layered["{$row['month']}-{$row['day']}"][$row['event_key']] = ['source' => $source, 'i18n' => $i18n];
            }
        }
    };
    foreach (is_array($nationMeta['missals'] ?? null) ? $nationMeta['missals'] : [] as $missal) {
        if (!is_string($missal) || !is_dir("{$missalsFolder}/propriumdesanctis_{$missal}")) {
            continue;
        }
        $folder = "propriumdesanctis_{$missal}";
        $addLayer(
            $fixedRows($readJson($generalMissal($folder))),
            $folder,
            static fn (string $locale): array => $readJson("{$missalsFolder}/{$folder}/i18n/{$locale}.json")
        );
    }
    foreach (is_array($nationMeta['wider_regions'] ?? null) ? $nationMeta['wider_regions'] : [] as $region) {
        if (!is_string($region)) {
            continue;
        }
        $addLayer(
            $fixedRows($readJson(strtr(JsonData::WIDER_REGION_FILE->path(), ['{wider_region}' => $region]))),
            "wider region {$region}",
            static fn (string $locale): array => $readJson(strtr(JsonData::WIDER_REGION_I18N_FILE->path(), ['{wider_region}' => $region, '{locale}' => $locale]))
        );
    }
    $addLayer(
        $fixedRows($nationalSrc),
        "national calendar {$nation}",
        static fn (string $locale): array => $readJson(strtr(JsonData::NATIONAL_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{locale}' => $locale]))
    );

    $diocesanNames = [];
    foreach ($locales as $locale) {
        $diocesanNames[$locale] = $readJson(strtr(JsonData::DIOCESAN_CALENDAR_I18N_FILE->path(), ['{nation}' => $nation, '{diocese}' => $id, '{locale}' => $locale]));
    }

    foreach ($fixedRows($diocese) as $row) {
        if ('createNew' !== $row['action']) {
            continue;
        }
        ++$checked;
        $day        = "{$row['month']}-{$row['day']}";
        $ownKey     = preg_replace('/_\d+$/', '', $row['event_key']) ?? $row['event_key'];
        $candidates = [];
        foreach ($general[$day] ?? [] as $key => $folder) {
            $candidates[$key] = ['source' => "General Roman Calendar ({$folder})", 'name' => static fn (string $locale): ?string => $generalName($key, explode('_', $locale)[0])];
        }
        foreach ($layered[$day] ?? [] as $key => $layer) {
            $i18n             = $layer['i18n'];
            $candidates[$key] = [
                'source' => $layer['source'],
                'name'   => static function (string $locale) use ($i18n, $key): ?string {
                    $names = $i18n($locale);
                    return is_string($names[$key] ?? null) ? $names[$key] : null;
                }
            ];
        }

        $where = "{$id}: createNew row `{$row['event_key']}` ({$row['day']}/{$row['month']})";
        foreach ($candidates as $key => $candidate) {
            if ($ownKey === $key) {
                $failures[] = "{$where} has the key of `{$key}` of the {$candidate['source']}: make it a `makePatron` row of `{$key}`.";
                continue;
            }
            foreach ($diocesanNames as $locale => $names) {
                $ownName   = is_string($names[$row['event_key']] ?? null) ? $names[$row['event_key']] : null;
                $otherName = $candidate['name']($locale);
                if (null === $ownName || null === $otherName) {
                    continue;
                }
                $own   = $normaliseName($ownName);
                $other = $normaliseName($otherName);
                if ('' === $own || '' === $other) {
                    continue;
                }
                if ($own === $other) {
                    $failures[] = "{$where} is named '{$ownName}' ({$locale}), as `{$key}` of the {$candidate['source']} is named '{$otherName}' on the same day: make it a `makePatron` row of `{$key}`.";
                    break;
                }
                similar_text($own, $other, $percent);
                if (str_contains($own, $other) || str_contains($other, $own) || $percent >= 70.0) {
                    $warnings[] = "{$where} '{$ownName}' ({$locale}) resembles `{$key}` '{$otherName}' of the {$candidate['source']} on the same day: if it is the same celebration, make it a `makePatron` row of `{$key}`.";
                    break;
                }
            }
        }
    }
}

foreach ($warnings as $warning) {
    fwrite(STDOUT, "WARNING: {$warning}" . PHP_EOL);
}
if ([] !== $failures) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}" . PHP_EOL);
    }
    fwrite(STDERR, count($failures) . ' diocesan row(s) repeat a celebration of their day.' . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "OK: {$checked} diocesan createNew rows checked, none repeats a celebration of its day." . PHP_EOL);
exit(0);
