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
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Repositories\ClientKeyRepository;

/**
 * Mint a public client key (litclient_{live|test}_...), identifying a component and version rather than a person.
 *
 * Usage:
 *   php scripts/mint-client-key.php --component=NAME --version=VER [--test] [--notes=TEXT]
 *   php scripts/mint-client-key.php --component=NAME --version=VER --key=litclient_... [--if-absent] [--notes=TEXT]
 *
 *   --component  Required. The component the key is built into (e.g. liturgy-components-js).
 *   --version    Required. The component version that carries the key.
 *   --test       Optional flag. Mint a test key (ignored by the API when APP_ENV=production). Default: live.
 *   --notes      Optional free text.
 *   --key        Optional. Register this existing key instead of minting one (to use one key in several databases). The
 *                environment comes from the key, so --test is refused alongside it. The key is never printed back.
 *   --if-absent  Optional flag, only with --key. When the key is already registered, say so and exit 0 without changing
 *                anything, instead of failing: for a setup that runs on every start.
 *
 * The plaintext key is printed ONCE and never stored.
 */

$usage = "Usage: php scripts/mint-client-key.php --component=NAME --version=VER [--test | --key=KEY [--if-absent]] [--notes=TEXT]\n";

$projectRoot = dirname(__DIR__);
Dotenv::createImmutable(
    $projectRoot,
    ['.env', '.env.local', '.env.development', '.env.test', '.env.staging', '.env.production'],
    false
)->safeLoad();

// Strict parsing, before anything else runs: an ignored `--key VALUE` would silently mint a new key. Only the option
// name is ever echoed, never its argument (which might be the key).
$valueOptions = ['component', 'version', 'notes', 'key'];
$flagOptions  = ['test', 'if-absent'];
$args         = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)=(.*)$/s', $arg, $m) && in_array($m[1], $valueOptions, true)) {
        $args[$m[1]] = $m[2];
    } elseif (in_array($arg, $flagOptions, true) === false && preg_match('/^--([a-z-]+)$/', $arg, $m) && in_array($m[1], $valueOptions, true)) {
        fwrite(STDERR, "Error: --{$m[1]} needs a value, written --{$m[1]}=VALUE.\n" . $usage);
        exit(1);
    } elseif ($arg === '--test' || $arg === '--if-absent') {
        $args[substr($arg, 2)] = '1';
    } else {
        $name = preg_match('/^(--[a-z-]+)/', $arg, $m) === 1 ? $m[1] : null;
        fwrite(STDERR, 'Error: unknown or malformed argument' . ( $name !== null ? " (option {$name})" : '' ) . ".\n" . $usage);
        exit(1);
    }
}

$component = $args['component'] ?? '';
$version   = $args['version'] ?? '';
if ($component === '' || $version === '') {
    fwrite(STDERR, "Error: --component and --version are required.\n" . $usage);
    exit(1);
}

if (isset($args['if-absent']) && !isset($args['key'])) {
    fwrite(STDERR, "Error: --if-absent needs --key; a minted key is always new.\n" . $usage);
    exit(1);
}

if (isset($args['key'])) {
    if (isset($args['test'])) {
        fwrite(STDERR, "Error: --test cannot be combined with --key; the environment is read from the key.\n");
        exit(1);
    }
    if (!ClientKeyRepository::isWellFormed($args['key'])) {
        fwrite(STDERR, "Error: --key is not a well-formed client key (litclient_live_ or litclient_test_ plus 64 lowercase hex characters).\n");
        exit(1);
    }
}

if (!Connection::isConfigured()) {
    fwrite(STDERR, "Error: database is not configured (set DB_HOST, DB_NAME, DB_USER, DB_PASSWORD).\n");
    exit(1);
}

$environment = isset($args['test']) ? 'test' : 'live';
$notes       = isset($args['notes']) && $args['notes'] !== '' ? $args['notes'] : null;

if (isset($args['key'])) {
    // Never let an exception message or trace out: they could carry the key.
    try {
        $repo   = new ClientKeyRepository(Connection::getInstance());
        $record = $repo->register($args['key'], $component, $version, $notes, 'cli');
    } catch (ConflictException) {
        $prefix = substr($args['key'], 0, 20);
        $plain  = "a client key with prefix {$prefix} is already registered in this database; nothing was changed.\n";
        if (!isset($args['if-absent'])) {
            fwrite(STDERR, 'Error: ' . $plain);
            exit(1);
        }

        // --if-absent succeeds only for the key the caller meant: usable, and registered for this component.
        try {
            $existing = $repo->findByKey($args['key']);
        } catch (\Throwable $e) {
            fwrite(STDERR, 'Could not look the key up: ' . get_class($e) . "\n");
            exit(1);
        }
        if ($existing === null || !$existing['live']) {
            fwrite(STDERR, "Error: a client key with prefix {$prefix} is registered but revoked; nothing was changed.\n");
            exit(1);
        }
        if ($existing['component'] !== $component) {
            fwrite(STDERR, "Error: a client key with prefix {$prefix} is registered for component {$existing['component']}, not {$component}; nothing was changed.\n");
            exit(1);
        }
        $versionNote = $existing['component_version'] !== $version ? " (registered with version {$existing['component_version']}, not {$version})" : '';
        echo "Client key with prefix {$prefix} is already registered for {$component}{$versionNote}; nothing was changed.\n";
        exit(0);
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Could not register the key: ' . get_class($e) . "\n");
        exit(1);
    }

    $keyPrefix   = is_string($record['key_prefix'] ?? null) ? $record['key_prefix'] : '(unknown)';
    $environment = is_string($record['environment'] ?? null) ? $record['environment'] : '(unknown)';
    echo "Registered existing client key:\n";
    echo "  component:   {$component}\n";
    echo "  version:     {$version}\n";
    echo "  environment: {$environment}\n";
    echo "  key_prefix:  {$keyPrefix}\n";
    exit(0);
}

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
