#!/usr/bin/env php
<?php

declare(strict_types=1);

// Refuse any entry that is not the CLI. These scripts ship to the server — they are run there per
// the RBAC runbook — and they sit under a path whose `.php` files are handed to php-fpm, so an HTTP
// request can reach them.
//
// Every script here currently also carries a `#!` line, which a web SAPI treats as output and which
// therefore invalidates the `declare(strict_types=1)` beneath it: they fail to COMPILE rather than
// run, and answer 500. That is an accident of formatting rather than a decision, and it is not a
// guarantee — a script added or edited without that exact pairing compiles and runs. This guard is
// what holds in that case, and `mint-official-key.php` is why it matters: it mints an `is_system`
// key exempt from the per-IP rate limit.
//
// Inlined per script rather than factored into a shared require: a guard that depends on resolving
// another path has a failure mode that a single constant comparison does not.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;
use LiturgicalCalendar\Api\Database\Connection;
use LiturgicalCalendar\Api\Http\Exception\ConflictException;
use LiturgicalCalendar\Api\Repositories\ApiKeyRepository;
use LiturgicalCalendar\Api\Repositories\ConcurrentKeyChangeException;

/**
 * Mint a first-party "official UI" API key.
 *
 * First-party keys belong to a single system application (name "LitCal Official UIs",
 * is_system=true). They are read-scoped with a very high rate limit so the official project UIs
 * (the test runner, frontend, components, …) are exempt from the unauthenticated per-IP rate
 * limit. Because is_system is set ONLY here — never by the user-facing application or
 * access-request flows — users can never mint an ungated key.
 *
 * Usage:
 *   php scripts/mint-official-key.php --name=<label> [--rate-limit=<int>] [--owner=<zitadel_user_id>]
 *   php scripts/mint-official-key.php --name=<label> --key=litcal_(live|test)_<32 hex> [--if-absent] [--rate-limit=<int>] [--owner=<id>]
 *
 *   --name        Required. Human-readable label for the key (e.g. "test-runner").
 *   --rate-limit  Optional. Requests/hour for the key. Default 1000000 (effectively unlimited;
 *                 the rate limiter has no "unlimited" sentinel, and 0/null falls back to default).
 *   --owner       Zitadel user id that will own the official application. Required only the first
 *                 time, when the official application does not yet exist; ignored afterward.
 *
 * The plaintext key is printed ONCE and never stored — copy it immediately into the consuming
 * UI's environment (e.g. WS_API_KEY in the WebSocket server's .env) and restart that service.
 */

const OFFICIAL_APP_NAME  = 'LitCal Official UIs';
const DEFAULT_RATE_LIMIT = 1000000;

$projectRoot = dirname(__DIR__);
Dotenv::createImmutable(
    $projectRoot,
    ['.env', '.env.local', '.env.development', '.env.test', '.env.staging', '.env.production'],
    false
)->safeLoad();

$usage = "Usage: php scripts/mint-official-key.php --name=LABEL [--key=KEY [--if-absent]] [--rate-limit=N] [--owner=ID]\n";

// Strict parsing, before anything else runs: an ignored `--key VALUE` would silently mint a new key. Only the option
// name is ever echoed, never its argument (which might be the key).
$valueOptions = ['name', 'rate-limit', 'owner', 'key'];
$flagOptions  = ['if-absent'];
$args         = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)=(.*)$/s', $arg, $m) && in_array($m[1], $valueOptions, true)) {
        $args[$m[1]] = $m[2];
    } elseif (preg_match('/^--([a-z-]+)$/', $arg, $m) && in_array($m[1], $valueOptions, true)) {
        fwrite(STDERR, "Error: --{$m[1]} needs a value, written --{$m[1]}=VALUE.\n" . $usage);
        exit(1);
    } elseif (in_array(substr($arg, 2), $flagOptions, true) && str_starts_with($arg, '--')) {
        $args[substr($arg, 2)] = '1';
    } else {
        $optionName = preg_match('/^(--[a-z-]+)/', $arg, $m) === 1 ? $m[1] : null;
        fwrite(STDERR, 'Error: unknown or malformed argument' . ( $optionName !== null ? " (option {$optionName})" : '' ) . ".\n" . $usage);
        exit(1);
    }
}

$name  = $args['name'] ?? null;
$owner = $args['owner'] ?? null;

if (!is_string($name) || $name === '') {
    fwrite(STDERR, "Error: --name=<label> is required (e.g. --name=test-runner).\n");
    exit(1);
}

$givenKey = $args['key'] ?? null;
if (isset($args['if-absent']) && $givenKey === null) {
    fwrite(STDERR, "Error: --if-absent needs --key; a minted key is always new.\n" . $usage);
    exit(1);
}
if ($givenKey !== null && !ApiKeyRepository::isWellFormed($givenKey)) {
    fwrite(STDERR, "Error: --key is not a well-formed API key (litcal_live_ or litcal_test_ plus 32 lowercase hex characters).\n");
    exit(1);
}

$rateLimitPerHour = DEFAULT_RATE_LIMIT;
if (isset($args['rate-limit'])) {
    if (!ctype_digit($args['rate-limit']) || (int) $args['rate-limit'] < 1) {
        fwrite(STDERR, "Error: --rate-limit must be a positive integer.\n");
        exit(1);
    }
    $rateLimitPerHour = (int) $args['rate-limit'];
}

if (!Connection::isConfigured()) {
    fwrite(STDERR, "Error: database is not configured (set DB_HOST, DB_NAME, DB_USER, DB_PASSWORD).\n");
    exit(1);
}

try {
    $pdo = Connection::getInstance();
} catch (\Throwable $e) {
    fwrite(STDERR, 'Could not connect to the database: ' . get_class($e) . "\n");
    exit(1);
}

/**
 * The single first-party "official" application, or false when it does not exist yet (it is created below).
 *
 * @return array{id: string, zitadel_user_id: string, status: string, is_active: bool|string}|false
 */
$findOfficialApp = static function () use ($pdo): array|false {
    $stmt = $pdo->prepare(
        'SELECT id, zitadel_user_id, status, is_active FROM applications
         WHERE name = :name AND is_system = TRUE
         LIMIT 1'
    );
    $stmt->execute(['name' => OFFICIAL_APP_NAME]);
    /** @var array{id: string, zitadel_user_id: string, status: string, is_active: bool|string}|false $app */
    $app = $stmt->fetch();

    return $app;
};

/**
 * {@see $findOfficialApp}, with no trace out: the script promises none.
 *
 * @return array{id: string, zitadel_user_id: string, status: string, is_active: bool|string}|false
 */
$lookUpOfficialApp = static function () use ($findOfficialApp): array|false {
    try {
        return $findOfficialApp();
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Could not look the official application up: ' . get_class($e) . "\n");
        exit(1);
    }
};

$app = $lookUpOfficialApp();

/**
 * Whether the official application can authenticate keys: approved and active. validate() refuses every key under an
 * application that is not, so a key must neither be registered under it nor reported as registered. An administrator's
 * revocation is never undone here.
 *
 * @param array{id: string, zitadel_user_id: string, status: string, is_active: bool|string}|false $app
 */
$officialAppIsUsable = static fn (array|false $app): bool => $app !== false
    && $app['status'] === 'approved'
    && ( $app['is_active'] === true || $app['is_active'] === 't' );

$appProblem = 'Error: the official application "' . OFFICIAL_APP_NAME . "\" is not approved and active, so none of its keys is accepted; it was not reactivated and no key was registered.\n";

/**
 * What to do about a key that is already stored. Without --if-absent that is an error, as ever. With it, it is success only
 * for the key the caller meant: usable (active, not expired), registered under the official application itself, which must
 * itself be approved and active. Never prints the key.
 *
 * @param array{id: string, zitadel_user_id: string, status: string, is_active: bool|string}|false $app
 */
$reportExistingKey = static function (ApiKeyRepository $repo, string $key, bool $ifAbsent, array|false $app) use ($officialAppIsUsable, $appProblem): never {
    $prefix = substr($key, 0, 20);
    if (!$ifAbsent) {
        fwrite(STDERR, "Error: API key with prefix {$prefix} is already registered in this database; no key was registered.\n");
        exit(1);
    }

    try {
        $existing = $repo->findByKey($key);
    } catch (\Throwable $e) {
        // Never let an exception message or trace out: they could carry the key.
        fwrite(STDERR, 'Could not look the key up: ' . get_class($e) . "\n");
        exit(1);
    }
    if ($existing === null || !$existing['live']) {
        fwrite(STDERR, "Error: API key with prefix {$prefix} is registered but revoked or expired; no key was registered.\n");
        exit(1);
    }
    if ($app === false || !$existing['is_system'] || $existing['application_id'] !== $app['id']) {
        fwrite(STDERR, "Error: API key with prefix {$prefix} is registered under another application, not the official one; no key was registered.\n");
        exit(1);
    }
    if (!$officialAppIsUsable($app)) {
        fwrite(STDERR, $appProblem);
        exit(1);
    }
    echo "API key with prefix {$prefix} is already registered under the official application; no key was registered.\n";
    exit(0);
};

if ($givenKey !== null) {
    $keyPrefix = substr($givenKey, 0, 20);
    try {
        $present = new ApiKeyRepository($pdo)->findByKey($givenKey) !== null;
    } catch (\Throwable $e) {
        // Never let an exception message or trace out: they could carry the key.
        fwrite(STDERR, 'Could not look the key up: ' . get_class($e) . "\n");
        exit(1);
    }
    // Read the application again, after the key look-up: a run that created it, or an administrator who disabled it, in
    // between would otherwise be judged on the earlier snapshot.
    $app = $lookUpOfficialApp();
    if ($present) {
        $reportExistingKey(new ApiKeyRepository($pdo), $givenKey, isset($args['if-absent']), $app);
    }
}

if ($app !== false) {
    if (!$officialAppIsUsable($app)) {
        fwrite(STDERR, $appProblem);
        exit(1);
    }
    $appId = $app['id'];
    echo 'Reusing official application "' . OFFICIAL_APP_NAME . "\" ({$appId}).\n";
} else {
    if (!is_string($owner) || $owner === '') {
        fwrite(
            STDERR,
            "Error: the official application does not exist yet; pass --owner=<zitadel_user_id> to create it.\n"
        );
        exit(1);
    }

    // Atomic create-or-reuse: the partial unique index uq_applications_system_name guarantees a
    // single first-party system application per name, so concurrent runs converge on one row.
    try {
        $insert = $pdo->prepare(
            "INSERT INTO applications (zitadel_user_id, name, description, status, requested_scope, is_active, is_system)
             VALUES (:owner, :name, :description, 'approved', 'read', TRUE, TRUE)
             ON CONFLICT (name) WHERE is_system DO NOTHING
             RETURNING id"
        );
        $insert->execute([
            'owner'       => $owner,
            'name'        => OFFICIAL_APP_NAME,
            'description' => 'First-party application for official LitCal project UIs (read-only, rate-limit-exempt). Managed via scripts/mint-official-key.php.',
        ]);
        $appId = $insert->fetchColumn();
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Could not create the official application: ' . get_class($e) . "\n");
        exit(1);
    }
    $created = is_string($appId);

    if (!$created) {
        // A concurrent run inserted it first (ON CONFLICT DO NOTHING returned no row) — re-select.
        try {
            $reselect = $pdo->prepare('SELECT id FROM applications WHERE name = :name AND is_system = TRUE LIMIT 1');
            $reselect->execute(['name' => OFFICIAL_APP_NAME]);
            $appId = $reselect->fetchColumn();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'Could not look the official application up: ' . get_class($e) . "\n");
            exit(1);
        }
    }

    if (!is_string($appId)) {
        fwrite(STDERR, "Error: failed to create or locate the official application.\n");
        exit(1);
    }

    echo $created
        ? 'Created official application "' . OFFICIAL_APP_NAME . "\" ({$appId}) owned by {$owner}.\n"
        : 'Reusing official application "' . OFFICIAL_APP_NAME . "\" ({$appId}) (created concurrently).\n";
}

$repo = new ApiKeyRepository($pdo);

if ($givenKey !== null) {
    // Never let an exception message or trace out: they could carry the key.
    try {
        $record = $repo->register($givenKey, $appId, $name, 'read', $rateLimitPerHour);
    } catch (ConflictException) {
        // Registered by a concurrent run between the look-up above and now.
        $reportExistingKey($repo, $givenKey, isset($args['if-absent']), $lookUpOfficialApp());
    } catch (ConcurrentKeyChangeException) {
        fwrite(STDERR, "Error: the key changed while it was being registered; no key was registered; run the script again.\n");
        exit(1);
    } catch (\DomainException) {
        // The application was disabled or unapproved after it was read: the insert refused it.
        fwrite(STDERR, $appProblem);
        exit(1);
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Could not register the key: ' . get_class($e) . "\n");
        exit(1);
    }

    $registeredPrefix = is_string($record['key_prefix'] ?? null) ? $record['key_prefix'] : '(unknown)';
    echo PHP_EOL;
    echo "Registered existing official API key:\n";
    echo "  name:        {$name}\n";
    echo "  scope:       read\n";
    echo "  rate_limit:  {$rateLimitPerHour}/hour\n";
    echo "  key_prefix:  {$registeredPrefix}\n";
    exit(0);
}

try {
    $result = $repo->generate($appId, $name, 'read', $rateLimitPerHour);
} catch (\Throwable $e) {
    fwrite(STDERR, 'Could not mint the key: ' . get_class($e) . "\n");
    exit(1);
}

$record    = $result['record'];
$keyPrefix = is_array($record) && isset($record['key_prefix']) && is_string($record['key_prefix'])
    ? $record['key_prefix']
    : '(unknown)';

echo PHP_EOL;
echo "Minted official API key:\n";
echo "  name:        {$name}\n";
echo "  scope:       read\n";
echo "  rate_limit:  {$rateLimitPerHour}/hour\n";
echo "  key_prefix:  {$keyPrefix}\n";
echo PHP_EOL;
echo "  KEY (shown once — copy it now):\n";
echo "  {$result['key']}\n";
echo PHP_EOL;
echo "Set it in the consuming UI's environment (e.g. WS_API_KEY=<key> in the WebSocket server's .env),\n";
echo "then restart that service.\n";
exit(0);
