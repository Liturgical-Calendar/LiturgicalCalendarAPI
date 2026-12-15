#!/usr/bin/env php
<?php

/**
 * Check the sparse per-locale lectionary files (`{section}/overrides/{locale}.json`) against the
 * base files they are laid over. See {@see LectionaryOverridesLinter} for the rules, and the
 * "Overrides" section of `jsondata/sourcedata/rite/roman/lectionary/README.md` for the convention.
 *
 * Usage:
 *   php scripts/lint-lectionary-overrides.php      (composer lint:lectionary-overrides)
 *
 * Exit codes:
 *   0  every override names a citation the base has, and changes it (or there are no override files).
 *   1  at least one override is misplaced or redundant, or the corpus could not be read.
 */

declare(strict_types=1);

// Refuse any entry that is not the CLI; see the same block in lint-jsondata.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use LiturgicalCalendar\Api\Enum\JsonData;
use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\Lectionary\LectionaryOverridesLinter;

// Initialize the file-path prefix that JsonData::path() requires.
Router::$apiFilePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

$sections = glob(JsonData::LECTIONARY_FOLDER->path() . '/*', GLOB_ONLYDIR) ?: [];
if ($sections === []) {
    fwrite(STDERR, 'lint:lectionary-overrides FAILED — no lectionary sections under ' . JsonData::LECTIONARY_FOLDER->value . "\n");
    exit(1);
}

$linter = new LectionaryOverridesLinter();
$linter->lint([...$sections, JsonData::LECTIONARY_DECREES_FOLDER->path()]);

if ($linter->failures() !== []) {
    fwrite(STDERR, 'lint:lectionary-overrides FAILED — ' . count($linter->failures()) . " problem(s):\n");
    foreach ($linter->failures() as $failure) {
        fwrite(STDERR, "  - {$failure}\n");
    }
    exit(1);
}

printf(
    "lint:lectionary-overrides OK — %d override file(s), %d citation(s), each changing one the base has.\n",
    $linter->fileCount(),
    $linter->citationCount()
);
