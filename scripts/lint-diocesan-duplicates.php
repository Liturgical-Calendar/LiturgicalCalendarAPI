#!/usr/bin/env php
<?php

/**
 * Guard against a Roman rite diocese repeating, under a key of its own, a celebration that the General Roman Calendar,
 * a decree or its nation already has on the same day: such a diocese names the existing celebration with a
 * `makePatron` row instead. The rules are those of {@see \LiturgicalCalendar\Api\Services\SourceData\DiocesanDuplicateCheck}.
 *
 * Usage:
 *   php scripts/lint-diocesan-duplicates.php      (composer lint:diocesan-duplicates)
 *
 * Exit codes:
 *   0  no diocesan createNew row repeats a celebration of its day (warnings and skipped rows may be printed).
 *   1  at least one does; every offending row is named on stderr.
 */

declare(strict_types=1);

// Refuse any entry that is not the CLI: see the same block in lint-missals.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use LiturgicalCalendar\Api\Router;
use LiturgicalCalendar\Api\Services\SourceData\DiocesanDuplicateCheck;

Router::$apiFilePath = dirname(__DIR__) . DIRECTORY_SEPARATOR;

$report = ( new DiocesanDuplicateCheck() )->run();

foreach ($report['skipped'] as $skipped) {
    fwrite(STDOUT, "SKIPPED: {$skipped}" . PHP_EOL);
}
foreach ($report['warnings'] as $warning) {
    fwrite(STDOUT, "WARNING: {$warning}" . PHP_EOL);
}
if ([] !== $report['failures']) {
    foreach ($report['failures'] as $failure) {
        fwrite(STDERR, "FAIL: {$failure}" . PHP_EOL);
    }
    fwrite(STDERR, count($report['failures']) . ' diocesan row(s) repeat a celebration of their day.' . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "OK: {$report['checked']} diocesan createNew rows checked, none repeats a celebration of its day." . PHP_EOL);
exit(0);
