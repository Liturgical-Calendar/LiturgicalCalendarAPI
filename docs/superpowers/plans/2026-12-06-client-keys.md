# Public client keys and websites recorded by Origin: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this
> plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Browser components send a public `client_key` query parameter; the API records each public website (by host
name) that uses it, limits and counts per website, and lets an administrator revoke keys and block websites.

**Architecture:** A new `ClientKeyMiddleware`, piped right after `ApiKeyMiddleware`, parses `Origin`, refuses blocked
websites, validates the key and finds or registers the website. `ApiKeyRateLimitMiddleware` gains a per-visitor
client-key bucket and a Redis per-site ceiling. Usage counts go to Redis and a job flushes them to Postgres. Admin
routes live in two new admin handlers.

**Tech Stack:** PHP 8.4, PSR-7/15, PostgreSQL (Doctrine migrations, raw SQL), ext-redis via `RedisConnection`,
PHPUnit 12, PHPStan level 10, phpcs.

**Spec:** `docs/superpowers/specs/2026-12-06-client-keys-design.md`

## Global Constraints

- Key format `litclient_{live|test}_` + 64 lowercase hex; stored as SHA-256 hex hash + first 20 characters.
- Query parameter name `client_key`. `api_key` and `X-Api-Key` keep their current meaning; a secret key wins over a
  client key.
- Env defaults: `CLIENT_KEY_REGISTRATION_CAP=200` (new websites an hour per key), `CLIENT_KEY_PER_IP_LIMIT=300` (an
  hour), `CLIENT_KEY_PER_SITE_LIMIT=20000` (an hour). Add all three, commented, to `.env.example`.
- `test` keys are ignored when `APP_ENV=production`.
- A website is the `Origin` host, lowercased, IDN to punycode, trailing dot removed, one leading `www.` removed; scheme
  and port ignored.
- The key counts on `GET`, `HEAD`, `POST` (every `POST` on the key-checked routes is a read); `PUT`, `PATCH`, `DELETE`
  ignore it. Key-checked routes are all but `auth`, `admin`, `applications`, `_ops`, `health`.
- A request without a key gets one new error only: `403` for a blocked website. A keyed request can also get `429`
  when its website exceeds `CLIENT_KEY_PER_SITE_LIMIT` or its visitor exceeds `CLIENT_KEY_PER_IP_LIMIT`.
  `OPTIONS` is never blocked and never counted.
- Without Redis: no per-site ceiling, no usage counts (each logged once per process); everything else works.
- Last-seen updates are throttled to once a minute: `… WHERE last_seen_at < now() - interval '1 minute'`.
- Repositories are not `final` (middleware tests stub them). Every new class passes `composer analyse` and
  `composer lint`. Never `--no-verify`; never amend.
- Commit trailer on every commit:

  ```text
  Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
  Claude-Session: https://claude.ai/code/session_01MsFmrGoAVhSxqfoP7HWopu
  ```

## Review Focus

1. `Origin` values that differ only in case, `www.`, scheme, port, trailing dot or IDN form must map to one website
   (Task 1 tests `testVariantsOfOneSiteShareTheWebsite`, `testIdnHostIsPunycoded`).
2. A blocked website's `OPTIONS` preflight must pass untouched, and its real request must get a `403` the page can read,
   with CORS headers (Task 5 `testPreflightFromBlockedWebsitePasses`, Task 8 `testBlockedWebsite403CarriesCorsHeaders`).
3. Redis failing mid-request (`\RedisException` from `incr`/`hIncrBy`/`hGetAll`) must never turn a request into a 500
   (Task 4 `testRedisErrorsDegradeToNull`, Task 6 `testSiteCeilingSkippedWhenCountersUnavailable`).
4. A request with both a secret key and `client_key` behaves exactly as with the secret key alone: no installation, no
   client buckets (Task 5 `testSecretKeyWinsOverClientKey`).
5. `client_key` must not change the response, engine cache key, or canonical `Link`, and must not be rejected as an
   unknown parameter (Task 8 `testClientKeyIsStrippedFromCanonicalLink`, route test `testCalendarWithClientKeyMatchesWithout`).

---

## File map

| File                                                           | Responsibility                                               |
|----------------------------------------------------------------|--------------------------------------------------------------|
| `src/Services/ClientKeys/SiteOrigin.php`                       | Parse and normalise `Origin`; public vs internal host        |
| `src/Migrations/Version20261206120000.php`                     | Four new tables                                              |
| `src/Repositories/ClientKeyRepository.php`                     | Mint, look up, list, revoke client keys                      |
| `src/Repositories/InstallationRepository.php`                  | Websites, origins, blocking, usage rows                      |
| `src/Services/ClientKeys/ClientKeyCounters.php` (+2 impls)     | Per-site hourly counter and usage hash, Redis or null        |
| `src/Services/ClientKeys/BlockedHostCache.php`                 | Cached blocked-website lookup                                |
| `src/Services/ClientKeys/ClientUsageFlusher.php`               | Redis usage hashes → `installation_usage_daily`              |
| `src/Services/Jobs/Catalog/ClientUsageFlushJob.php`            | Job runner wrapper, every 300 s                              |
| `src/Http/Middleware/ClientKeyMiddleware.php`                  | Request flow and blocking                                    |
| `src/Http/Middleware/ApiKeyRateLimitMiddleware.php`            | Client buckets, per-site ceiling, `OPTIONS` exemption        |
| `src/Handlers/Admin/ClientKeyAdminHandler.php`                 | `/admin/client-keys…`                                        |
| `src/Handlers/Admin/InstallationAdminHandler.php`              | `/admin/installations…`                                      |
| `src/Router.php`                                               | Wiring, expose headers, strip `client_key` from canonical    |
| `scripts/mint-client-key.php`                                  | CLI minting                                                  |
| `jsondata/schemas/openapi.json`, `README.md`, `.env.example`   | Docs and config                                              |

---

### Task 1: `SiteOrigin`

**Files:**

- Create: `src/Services/ClientKeys/SiteOrigin.php`
- Test: `phpunit_tests/Services/ClientKeys/SiteOriginTest.php`

**Interfaces:**

- Produces: `final readonly class SiteOrigin { public string $origin; public string $website; public bool $isPublic;
  public static function fromHeader(string $header): ?self; public static function isInternal(string $host): bool }`.
  `origin` is `scheme://host[:port]` with default ports (80/443) dropped; `website` per Global Constraints.
  `fromHeader` returns null for empty, `null`, non-http(s) schemes, a path/query/userinfo present, or over 255 chars.

Port the internal-host rules (`INTERNAL_TLDS`, single-label names, `home.arpa`, non-global IP literals via
`FILTER_FLAG_GLOBAL_RANGE`) from BibleGet `src/Services/SiteUrl.php` (`isInternal`, `isPublicIp`), and the matching
cases of its `tests/Unit/Services/SiteUrlTest.php`. Unlike BibleGet, `http` is accepted and nothing throws.

- [ ] **Step 1: Write the failing tests.** Data-provider cases, at minimum:
  - `testVariantsOfOneSiteShareTheWebsite`: `https://Parish.ORG`, `http://parish.org`, `https://www.parish.org:443`,
    `https://parish.org.`, `http://www.parish.org:8080` → `website === 'parish.org'`; the last has
    `origin === 'http://www.parish.org:8080'`.
  - `testSubdomainsStaySeparate`: `https://parish.diocese.org` → `parish.diocese.org`; `https://www2.parish.org` →
    `www2.parish.org`.
  - `testIdnHostIsPunycoded`: `https://pàrrocchia.it` → `xn--prrocchia-...` (assert equals `idn_to_ascii` result).
  - `testInternalHostsAreNotPublic`: `http://localhost:5173`, `http://wiki`, `https://site.local`, `https://x.test`,
    `https://router.home.arpa`, `http://192.168.1.4`, `http://[::1]:3000`, `http://10.0.0.1` → `isPublic === false`;
    `https://8.8.8.8` → true.
  - `testRejectsMalformed`: `''`, `'null'`, `'file://x'`, `'https://a.org/path'`, `'https://u@a.org'`,
    `'chrome-extension://abc'`, 256-char host → `null`.
- [ ] **Step 2:** `vendor/bin/phpunit phpunit_tests/Services/ClientKeys/SiteOriginTest.php` → FAIL (class not found).
- [ ] **Step 3:** Implement `SiteOrigin`.
- [ ] **Step 4:** Same command → PASS; `composer analyse` clean.
- [ ] **Step 5:** Commit `feat(client-keys): normalise browser origins into websites (#1090)`.

### Task 2: Migration

**Files:**

- Create: `src/Migrations/Version20261206120000.php`
- Modify: `phpunit_tests/Repositories/RepositoryTestCase.php` (`TABLES` gains the four new tables)
- Test: `phpunit_tests/Repositories/ClientKeySchemaTest.php` (extends `RepositoryTestCase`)

**Interfaces:**

- Produces tables (PostgreSQL only; `abortIf` non-PG as `Version20260930120000` does; `down()` drops in FK order):
  - `client_keys`: `id UUID PK DEFAULT gen_random_uuid()`, `key_hash VARCHAR(64) UNIQUE NOT NULL`,
    `key_prefix VARCHAR(20) NOT NULL`, `environment VARCHAR(4) NOT NULL CHECK IN ('live','test')`,
    `component VARCHAR(100) NOT NULL`, `component_version VARCHAR(50) NOT NULL`, `notes TEXT`,
    `is_active BOOLEAN NOT NULL DEFAULT TRUE`, `registration_cap_per_hour INTEGER`, `created_at TIMESTAMPTZ NOT NULL
    DEFAULT now()`, `created_by VARCHAR(255) NOT NULL`, `revoked_at TIMESTAMPTZ`, `revoked_by VARCHAR(255)`,
    `revoked_reason TEXT`.
  - `installations`: `id UUID PK`, `host VARCHAR(255) UNIQUE NOT NULL`, `first_client_key_id UUID NOT NULL REFERENCES
    client_keys(id)`, `last_client_key_id UUID NOT NULL REFERENCES client_keys(id)`, `first_seen_at`, `last_seen_at`
    (`TIMESTAMPTZ NOT NULL DEFAULT now()`), `is_blocked BOOLEAN NOT NULL DEFAULT FALSE`, `blocked_at TIMESTAMPTZ`,
    `blocked_by VARCHAR(255)`, `blocked_reason TEXT`. Index `(first_client_key_id, first_seen_at)`; partial index on
    `host WHERE is_blocked`.
  - `installation_origins`: `installation_id UUID NOT NULL REFERENCES installations(id) ON DELETE CASCADE`,
    `origin VARCHAR(300) PRIMARY KEY`, `first_seen_at`, `last_seen_at`. Index on `installation_id`.
  - `installation_usage_daily`: `installation_id UUID REFERENCES installations(id) ON DELETE CASCADE`,
    `client_key_id UUID REFERENCES client_keys(id)`, `day DATE`, `request_count BIGINT NOT NULL DEFAULT 0`,
    `PRIMARY KEY (installation_id, client_key_id, day)`. Index on `(client_key_id, day)`.

- [ ] **Step 1:** Test `testTablesAndConstraintsExist`: insert a client key and an installation; assert a second
  installation with the same `host` throws `PDOException` (unique), and `environment = 'prod'` throws (check).
- [ ] **Step 2:** `vendor/bin/phpunit phpunit_tests/Repositories/ClientKeySchemaTest.php` → FAIL (relation missing).
  Needs the docker-compose Postgres (`docker compose up -d --build`); if the local DB cannot be reached, ledger it and
  rely on CI, but still run `composer db:migrate` against whatever DB is available.
- [ ] **Step 3:** Write the migration; `composer db:migrate`.
- [ ] **Step 4:** Test → PASS.
- [ ] **Step 5:** Commit `feat(client-keys): add client key and installation tables (#1090)`.

### Task 3: Repositories and mint script

**Files:**

- Create: `src/Repositories/ClientKeyRepository.php`, `src/Repositories/InstallationRepository.php`,
  `scripts/mint-client-key.php`
- Test: `phpunit_tests/Repositories/ClientKeyRepositoryTest.php`, `phpunit_tests/Repositories/InstallationRepositoryTest.php`

**Interfaces (both take `?PDO $db = null`, default `Connection::getInstance()`, like `ApiKeyRepository`):**

- `ClientKeyRepository`:
  - `const PATTERN = '/^litclient_(live|test)_[0-9a-f]{64}$/'`; `static isWellFormed(string $key): bool`.
  - `generate(string $component, string $componentVersion, string $environment, ?string $notes, string $createdBy):
    array{key: string, record: array<string, mixed>}` (64 hex from `random_bytes(32)`).
  - `findActive(string $plainKey): ?array{id: string, environment: string, component: string, component_version:
    string, registration_cap_per_hour: ?int}`; null when malformed, unknown, inactive or revoked.
  - `getById(string $id): ?array<string, mixed>`; `list(): list<array<string, mixed>>` (no hashes, with
    `website_count`); `revoke(string $id, string $revokedBy, string $reason): bool` (false if already revoked).
- `InstallationRepository`:
  - `findOrRegister(SiteOrigin $origin, string $clientKeyId, int $capPerHour): ?array{id: string, is_blocked: bool,
    created: bool}`: existing host → its row; new host → insert only if fewer than `$capPerHour` installations have
    `first_client_key_id = $clientKeyId AND first_seen_at > now() - interval '1 hour'`, else null.
    `INSERT … ON CONFLICT (host) DO NOTHING RETURNING`, then re-select on conflict.
  - `touch(string $installationId, SiteOrigin $origin, string $clientKeyId): void`: throttled update of
    `last_seen_at`/`last_client_key_id`, and upsert of the origin row with its own throttle.
  - `blockReason(string $website): ?string` (null if not blocked; `''` coalesced to `'blocked'`);
    `blockedHosts(): array<string, string>` (website → reason).
  - `block(string $id, string $by, string $reason): bool`; `unblock(string $id, string $by): bool`;
    `bulkBlock(string $clientKeyId, \DateTimeImmutable $from, \DateTimeImmutable $until, string $by, string $reason):
    int` (count newly blocked).
  - `list(array{client_key_id?: string, component?: string, blocked?: bool, first_seen_since?: string,
    first_seen_until?: string} $filters, int $limit = 100, int $offset = 0): list<array<string, mixed>>`, each row
    with `origins: list<string>`; `getById(string $id): ?array<string, mixed>`.
  - `addUsage(string $day, string $installationId, string $clientKeyId, int $count): void` (upsert adding to
    `request_count`); `usageForInstallation(string $id, int $days = 30)` and `usageForClientKey(string $id, int $days
    = 30)`: `list<array{day: string, client_key_id?: string, request_count: int}>`.
- `scripts/mint-client-key.php --component=NAME --version=VER [--test] [--notes=TEXT]`: CLI-only guard copied from
  `mint-official-key.php`, prints the key once, `created_by = 'cli'`; exit 1 with usage on missing options.

- [ ] **Step 1:** Repository tests, at minimum: `testGeneratedKeyIsWellFormedAndFound`,
  `testRevokedKeyIsNotFound`, `testMalformedKeyIsNotLookedUp`, `testRegistrationCapRefusesNewHostsOnly` (cap 2: two
  hosts register, third → null, an existing host still → row), `testTouchIsThrottled` (two touches in a row change
  `last_seen_at` once), `testTwoOriginsOfOneWebsiteShareTheRow`, `testBulkBlockOnlyHitsTheWindow`,
  `testAddUsageAccumulates`.
- [ ] **Step 2:** Run both files → FAIL.
- [ ] **Step 3:** Implement; then the script, run `php scripts/mint-client-key.php` (no args) → usage, exit 1.
- [ ] **Step 4:** Tests → PASS; `composer analyse`.
- [ ] **Step 5:** Commit `feat(client-keys): client key and installation repositories, mint script (#1090)`.

### Task 4: Counters and blocked-host cache

**Files:**

- Create: `src/Services/ClientKeys/ClientKeyCounters.php` (interface), `RedisClientKeyCounters.php`,
  `NullClientKeyCounters.php`, `BlockedHostCache.php`
- Test: `phpunit_tests/Services/ClientKeys/RedisClientKeyCountersTest.php`, `BlockedHostCacheTest.php`

**Interfaces:**

- `interface ClientKeyCounters { public function incrementSite(string $installationId, \DateTimeImmutable $now): ?int;
  public function addUsage(string $installationId, string $clientKeyId, \DateTimeImmutable $now): void; }`.
  `RedisClientKeyCounters::fromEnvOrNull(?LoggerInterface $logger = null): ClientKeyCounters` returns
  `NullClientKeyCounters` when `RedisConnection::bestEffort()` gives null.
- Redis keys: site counter `litcal:client-site:{installationId}:{YmdH}` (`INCR`, `EXPIRE 7200` when the result is 1);
  usage hash `litcal:client-usage:{Y-m-d}` field `{installationId}:{clientKeyId}` (`HINCRBY 1`, `EXPIRE 259200`).
  Any `\RedisException` → `incrementSite` returns null, `addUsage` does nothing; log once per process.
- `BlockedHostCache(InstallationRepository $repo, ?\Redis $redis)`: `reasonFor(string $website): ?string`;
  `invalidate(): void`. With Redis: hash `litcal:client-blocked-hosts` (website → reason, plus field `__loaded`), TTL
  300 s, rebuilt from `blockedHosts()` when missing. Without Redis or on `\RedisException`: `repo->blockReason()`.

Tests use a real Redis when `RedisConnection::bestEffort()` returns one, else `markTestSkipped`; error paths use a
`\Redis` mock whose methods throw `\RedisException`.

- [ ] **Step 1:** Tests: `testSiteCounterIncrementsWithinTheHour`, `testUsageFieldsAccumulate`,
  `testRedisErrorsDegradeToNull`, `testBlockedHostCacheRebuildsWhenMissing`, `testInvalidateDropsTheHash`,
  `testFallsBackToRepositoryWithoutRedis`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run → PASS, `composer analyse`.
- [ ] **Step 5:** Commit `feat(client-keys): Redis counters and blocked-website cache (#1090)`.

### Task 5: `ClientKeyMiddleware`

**Files:**

- Create: `src/Http/Middleware/ClientKeyMiddleware.php`
- Test: `phpunit_tests/Http/ClientKeyMiddlewareTest.php` (repositories and cache stubbed with `createStub`, counters
  with an in-memory fake implementing `ClientKeyCounters`)

**Interfaces:**

- Consumes: Tasks 1, 3, 4.
- Constructor: `(ClientKeyRepository $keys, InstallationRepository $installations, BlockedHostCache $blocked,
  ClientKeyCounters $counters, string $appEnv, int $registrationCap = 200, ?LoggerInterface $logger = null)`;
  `static fromEnv(): self`.
- Request attributes produced: `client_key` = `array{id: string, component: string, component_version: string}`;
  `installation` = `array{id: string, host: string, origin: string}` (`host` is `SiteOrigin::$website`) (absent for non-public origins).

Flow in `process()`:

1. Parse `Origin` with `SiteOrigin::fromHeader`. If public and the method is not `OPTIONS` and
   `blocked->reasonFor(website)` is non-null → throw `ForbiddenException("This website ({website}) is blocked from the
   Liturgical Calendar API: {reason}")`.
2. If the method is not `GET`/`HEAD`/`POST`, or the request has an `api_key` attribute, or no `client_key` param →
   `$handler->handle()`.
3. `keys->findActive()`; null, or `test` while `$appEnv === 'production'` → log info (key prefix only), handle.
4. No parsed origin → handle anonymously. Non-public origin → attach `client_key` only, handle.
5. Public → `installations->findOrRegister(origin, keyId, cap ?? $registrationCap)`; null → log warning with key
   prefix, handle anonymously. Otherwise `touch()`, attach both attributes, `$response = $handler->handle()`, then
   `counters->addUsage()` and return. (A `429` thrown downstream skips the count.)

- [ ] **Step 1:** Tests: `testNoClientKeyPassesThrough`, `testValidKeyFromPublicOriginAttachesInstallation`,
  `testUnknownKeyContinuesAnonymously`, `testTestKeyIgnoredInProduction`, `testLocalhostGetsClientKeyButNoInstallation`,
  `testMissingOrNullOriginContinuesAnonymously`, `testRegistrationCapContinuesAnonymously`,
  `testBlockedWebsiteGets403WithOrWithoutKey`, `testPreflightFromBlockedWebsitePasses`,
  `testSecretKeyWinsOverClientKey`, `testPutIgnoresClientKey`, `testUsageCountedOnlyAfterHandlerReturns` (handler
  throws `TooManyRequestsException` → no `addUsage`).
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement. **Step 4:** Run → PASS, `composer analyse`.
- [ ] **Step 5:** Commit `feat(client-keys): client key middleware with website blocking (#1090)`.

### Task 6: Rate limits

**Files:**

- Modify: `src/Http/Middleware/ApiKeyRateLimitMiddleware.php`, `.env.example`
- Test: `phpunit_tests/Http/ApiKeyRateLimitMiddlewareTest.php` (extend)

**Interfaces:**

- Constructor becomes `(int $defaultLimit = 10, ?string $storagePath = null, bool $trustProxyHeaders = false,
  int $clientKeyPerIpLimit = 300, int $perSiteLimit = 20000, ?ClientKeyCounters $counters = null)`; `fromEnv()` reads
  `CLIENT_KEY_PER_IP_LIMIT`, `CLIENT_KEY_PER_SITE_LIMIT` and uses `RedisClientKeyCounters::fromEnvOrNull()`.

Behaviour: `OPTIONS` → pass through, no headers. Secret key → unchanged. No secret key but `client_key` attribute →
identifier `clientip_{ip}`, limit `$clientKeyPerIpLimit` (loopback exemption unchanged). Then, if `installation` is
set and counters are present, `incrementSite()`; a result above `$perSiteLimit` → `TooManyRequestsException("This
website has exceeded {limit} requests per hour.", secondsToNextHour)`; null → skip. Headers still describe the
per-visitor bucket.

- [ ] **Step 1:** Tests: `testOptionsIsNotCounted`, `testClientKeyRequestsUseTheirOwnIpBucket` (anonymous limit 1,
  client limit 3: three client requests pass), `testSiteCeilingReturns429`, `testSiteCeilingSkippedWhenCountersUnavailable`,
  `testKeylessRequestFromBusyWebsiteIsNotSiteLimited`.
- [ ] **Step 2:** Run → FAIL. **Step 3:** Implement; add the three env vars to `.env.example`. **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(client-keys): per-visitor and per-website limits, free preflights (#1090)`.

### Task 7: Usage flush job

**Files:**

- Create: `src/Services/ClientKeys/ClientUsageFlusher.php`, `src/Services/Jobs/Catalog/ClientUsageFlushJob.php`
- Modify: `src/Services/Jobs/Catalog/JobCatalog.php` (register `client-usage-flush`, `JobKind::INTERVAL`, interval
  300, same last argument as `outbox-backstop`)
- Test: `phpunit_tests/Services/ClientKeys/ClientUsageFlusherTest.php`

**Interfaces:**

- `ClientUsageFlusher(\Redis $redis, InstallationRepository $repo)`: `flush(): int` (rows upserted). Algorithm:
  first re-flush any `litcal:client-usage:flushing:*` keys left by a failed run; then for each
  `litcal:client-usage:YYYY-MM-DD` key (`SCAN`), `RENAME` it to `litcal:client-usage:flushing:{date}:{uniqid}`,
  `HGETALL`, `addUsage()` per field inside one transaction, then `DEL`. On a DB error, leave the flushing key.
- `ClientUsageFlushJob(ClientUsageFlusher|null)`: no Redis → `$context->say('client-usage-flush: Redis unavailable,
  nothing flushed')`.

- [ ] **Step 1:** Tests (real Redis + PG, skip otherwise): `testFlushMovesCountsToPostgres`,
  `testFailedFlushIsRetried` (repo stub throws once), `testCountsAddedDuringFlushAreKept`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement and register. **Step 4:** PASS; `php bin/litcal-jobs list` shows the
  job (or the CLI's equivalent listing command).
- [ ] **Step 5:** Commit `feat(client-keys): flush usage counts to Postgres every five minutes (#1090)`.

### Task 8: Router wiring

**Files:**

- Modify: `src/Router.php` (pipeline ~line 904; expose headers ~line 997; canonical URL ~line 976)
- Test: `phpunit_tests/RouterClientKeyTest.php`, `phpunit_tests/Routes/Readonly/ClientKeyTest.php` (`ApiTestCase`)

Changes: pipe `ClientKeyMiddleware::fromEnv()` between `ApiKeyMiddleware` and the rate limiter, only in the
`Connection::isConfigured()` branch. Add `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` to
`Access-Control-Expose-Headers` when present. Remove the `client_key` pair from the query string passed to
`canonicalRiteUrl()` (extract a static `Router::withoutClientKey(string $query): string`).

- [ ] **Step 1:** Tests: `testClientKeyIsStrippedFromCanonicalLink` (`withoutClientKey('year=2026&client_key=x&locale=en')
  === 'year=2026&locale=en'`, and `'client_key=x' → ''`); route tests: `testCalendarWithClientKeyMatchesWithout`
  (same body, 200), `testRateLimitHeadersAreExposed`, `testBlockedWebsite403CarriesCorsHeaders` (block via repository,
  request with that `Origin`, assert 403, `Access-Control-Allow-Origin` present, JSON body has the reason).
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS (route tests need `composer start`; if the local
  server or DB is unavailable, ledger it and rely on CI).
- [ ] **Step 5:** Commit `feat(client-keys): wire client keys into the request pipeline (#1090)`.

### Task 9: Admin routes

**Files:**

- Create: `src/Handlers/Admin/ClientKeyAdminHandler.php`, `src/Handlers/Admin/InstallationAdminHandler.php`
- Modify: `src/Router.php` admin block (`client-keys`, `installations`, next to `applications`)
- Test: `phpunit_tests/Handlers/Admin/ClientKeyAdminHandlerTest.php`, `InstallationAdminHandlerTest.php` (follow
  `ApplicationAdminHandlerTest`)

Routes exactly as the spec's admin table. Admin check as `ApplicationAdminHandler` (`OidcAuthMiddleware::isAdmin`).
Mutations require a non-empty `reason` (except unblock) → else `422`; each writes `AuditLogRepository::log()` with
actions `client_key.mint`, `client_key.revoke`, `installation.block`, `installation.unblock`,
`installation.bulk_block`, resource types `client_key` / `installation`. Every block, unblock and bulk-block calls
`BlockedHostCache::invalidate()`. Mint body: `{component, component_version, environment, notes?}`; bulk-block body:
`{client_key_id, from, until, reason}` (RFC 3339). List query params mirror `InstallationRepository::list()` filters,
plus `limit` (max 500) and `offset`.

- [ ] **Step 1:** Tests: `testNonAdminGets403`, `testMintReturnsPlaintextOnce` (list afterwards has no key or hash),
  `testRevokeRequiresReason`, `testBlockInvalidatesCacheAndAudits`, `testBulkBlockValidatesTimes`,
  `testListFiltersByBlocked`, `testUsageEndpoints`.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS, `composer analyse`.
- [ ] **Step 5:** Commit `feat(client-keys): admin routes for client keys and websites (#1090)`.

### Task 10: OpenAPI and README

**Files:** Modify `jsondata/schemas/openapi.json`, `README.md`

Add `components.parameters.ClientKey` (query, `client_key`, pattern from Global Constraints, description: public key
for browser components; the browser's `Origin` identifies the website) and reference it on every key-checked path
operation; add a `403` "website blocked" response to those operations; document the nine admin operations under the
existing admin tag. README: a "Client keys for browser components" section (what to send, websites recorded by host,
limits, blocking, the mint script).

- [ ] **Step 1:** `composer lint:openapi` and `composer lint:md` → clean after the edits; `composer lint:jsondata`
  (openapi.json canonical encoding).
- [ ] **Step 2:** Commit `docs(client-keys): OpenAPI and README (#1090)`.

### Task 11: Related fixes (separate commits)

**Files:** Modify `src/Http/Middleware/ApiKeyMiddleware.php`, `src/Repositories/ApiKeyRepository.php`; tests in
`phpunit_tests/Http/ApiKeyMiddlewareTest.php`, `phpunit_tests/Repositories/ApiKeyRepositoryTest.php`

- [ ] **Step 1:** Test `testUsageIsAuditedForUuidIds` (stub `validate()` returning UUID string ids; assert
  `AuditLogRepository::log` called once). Run → FAIL. Fix the guard to `is_string` for `id`/`application_id` and the
  `logUsage` phpdoc. PASS. Commit `fix(api-keys): audit-log usage of keys with UUID ids`.
- [ ] **Step 2:** Test `testLastUsedIsThrottled` (two `validate()` calls; `last_used_at` unchanged by the second).
  Run → FAIL. Add `AND (last_used_at IS NULL OR last_used_at < now() - interval '1 minute')`. PASS. Commit
  `fix(api-keys): write last_used_at at most once a minute`.

### Finish

- [ ] `composer test:quick`, `composer analyse`, `composer lint`, `composer lint:openapi`, `composer lint:md` all
  clean (record any test that cannot run locally and why).
- [ ] Push `feat/client-keys`, open a PR against `development` that closes #1090.
