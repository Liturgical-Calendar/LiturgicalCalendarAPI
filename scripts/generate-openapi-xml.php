<?php

/**
 * Regenerates the `LitCalXML` component of openapi.json from LiturgicalCalendar.xsd (#1200).
 *
 *   php scripts/generate-openapi-xml.php           # exit 1 if the component differs from the XSD
 *   php scripts/generate-openapi-xml.php --write   # rewrite the component in place
 *
 * Only the component's own lines are rewritten, two-space indented with non-ASCII written literally, which is what
 * `composer lint:jsondata` requires of the file; nothing else in openapi.json changes.
 */

declare(strict_types=1);

use LiturgicalCalendar\Api\Services\Schema\LitCalXmlSchema;

require dirname(__DIR__) . '/vendor/autoload.php';

$schemas = dirname(__DIR__) . '/jsondata/schemas';
$openApi = $schemas . '/openapi.json';
$write   = in_array('--write', $argv, true);

$component = LitCalXmlSchema::fromFiles($schemas . '/LiturgicalCalendar.xsd', $schemas . '/LitCal.json');
$raw       = file_get_contents($openApi);
if (false === $raw) {
    fwrite(STDERR, "Cannot read {$openApi}\n");
    exit(2);
}

$lines = explode("\n", $raw);
$start = null;
$end   = null;
foreach ($lines as $i => $line) {
    if (null === $start && 1 === preg_match('/^(\s*)"LitCalXML": \{$/', $line, $m)) {
        $start  = $i;
        $indent = $m[1];
    } elseif (null !== $start && 1 === preg_match('/^' . preg_quote($indent, '/') . '\},?$/', $line)) {
        $end = $i;
        break;
    }
}
if (null === $start || null === $end) {
    fwrite(STDERR, "No LitCalXML component found in {$openApi}\n");
    exit(2);
}

$encoded = json_encode($component, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
// PHP indents by four spaces; openapi.json by two.
$encoded = (string) preg_replace_callback('/^( +)/m', static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 2)), $encoded);
$block   = explode("\n", $indent . '"LitCalXML": ' . str_replace("\n", "\n" . $indent, $encoded) . ( str_ends_with($lines[$end], ',') ? ',' : '' ));

if (array_slice($lines, $start, $end - $start + 1) === $block) {
    echo "LitCalXML matches LiturgicalCalendar.xsd.\n";
    exit(0);
}
if (!$write) {
    fwrite(STDERR, "LitCalXML in openapi.json is not what LiturgicalCalendar.xsd and LitCal.json generate: run php scripts/generate-openapi-xml.php --write\n");
    exit(1);
}
array_splice($lines, $start, $end - $start + 1, $block);
$output = implode("\n", $lines);
if (file_put_contents($openApi, $output) !== strlen($output)) {
    fwrite(STDERR, "Could not write {$openApi}: LitCalXML is still stale.\n");
    exit(1);
}
echo "LitCalXML rewritten from LiturgicalCalendar.xsd.\n";
