#!/usr/bin/env php
<?php

declare(strict_types=1);

// Refuse any entry that is not the CLI (see mint-official-key.php for the reasoning). Inlined on purpose.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;

/**
 * Mint a public client key (litclient_{live|test}_...), identifying a component and version rather than a person.
 *
 * Usage:
 *   php scripts/mint-client-key.php --component=NAME --version=VER [--test] [--notes=TEXT]
 *
 *   --component  Required. The component the key is built into (e.g. liturgy-components-js).
 *   --version    Required. The component version that carries the key.
 *   --test       Optional flag. Mint a test key (ignored by the API when APP_ENV=production). Default: live.
 *   --notes      Optional free text.
 *
 * The plaintext key is printed ONCE and never stored.
 */

$usage = "Usage: php scripts/mint-client-key.php --component=NAME --version=VER [--test] [--notes=TEXT]\n";

$projectRoot = dirname(__DIR__);
Dotenv::createImmutable(
    $projectRoot,
    ['.env', '.env.local', '.env.development', '.env.test', '.env.staging', '.env.production'],
    false
)->safeLoad();

$args = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $m)) {
        $args[$m[1]] = $m[2];
    } elseif ($arg === '--test') {
        $args['test'] = '1';
    }
}

$component = $args['component'] ?? '';
$version   = $args['version'] ?? '';
if ($component === '' || $version === '') {
    fwrite(STDERR, "Error: --component and --version are required.\n" . $usage);
    exit(1);
}

if (!Connection::isConfigured()) {
    fwrite(STDERR, "Error: database is not configured (set DB_HOST, DB_NAME, DB_USER, DB_PASSWORD).\n");
    exit(1);
}

$environment = isset($args['test']) ? 'test' : 'live';
$notes       = isset($args['notes']) && $args['notes'] !== '' ? $args['notes'] : null;

$repo   = new ClientKeyRepository(Connection::getInstance());
$result = $repo->generate($component, $version, $environment, $notes, 'cli');

$keyPrefix = is_string($result['record']['key_prefix'] ?? null) ? $result['record']['key_prefix'] : '(unknown)';

echo "Minted client key:\n";
echo "  component:   {$component}\n";
echo "  version:     {$version}\n";
echo "  environment: {$environment}\n";
echo "  key_prefix:  {$keyPrefix}\n";
echo PHP_EOL;
echo "  KEY (shown once - copy it now):\n";
echo "  {$result['key']}\n";
exit(0);
