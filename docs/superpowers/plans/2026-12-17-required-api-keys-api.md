# Required API keys: API part — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan
> task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Count every answered request by who made it, publish the totals, and let a deployment require a key on data requests, switched off by default.

**Architecture:** The two existing key middlewares keep identifying the caller and now also record the outcome in a `key_status` request attribute. A new
`RequireKeyMiddleware` decides on that attribute alone, and a new `UsageCountingMiddleware` counts answered requests in a Redis hash per day, flushed to Postgres by the
existing interval job. Pipeline order: ApiKey → ClientKey → RequireKey → RateLimit → UsageCounting → sign-in and authorization → handler.

**Tech Stack:** PHP 8.4, PSR-7/15, PostgreSQL (Doctrine Migrations), Redis, PHPUnit, PHPStan level 10, OpenAPI 3.

**Spec:** `docs/superpowers/specs/2026-12-17-required-api-keys-design.md`

## Global Constraints

- `REQUIRE_API_KEY` defaults to `false`. Off: today's behaviour, except that the `api_key` query parameter is ignored and the `audit_log` usage rows are gone.
- Limits an hour: `API_KEY_DEFAULT_RATE_LIMIT` 1000, `SUBSCRIPTION_RATE_LIMIT` 300 per IP in its own bucket, client key 300 per IP and 20000 per website, system keys as today.
- No IP address, query parameter or full path is ever stored for statistics. Days are UTC.
- A subscription is a `GET` on the calendar routes whose response format resolves to ICS.
- Refusals are `application/problem+json` with the usual CORS headers (throw an `ApiException` subclass; `ErrorHandlingMiddleware` does the rest).
- Every new admin route is administrators only, through `ClientKeysAdminSupport::requireAdmin()`.
- The repository is public: no server paths or addresses in code, docs or commits.
- Never `--no-verify`. Before every commit: `composer lint && composer analyse`, plus `composer lint:md` or `composer lint:openapi` when those files changed.
- Parallel test runs share one Postgres and truncate each other's data: run database tests one at a time.

## Review Focus

1. A page on a browser that sends neither `Origin` nor `Sec-Fetch-*`: it works through `Referer` (Task 1).
2. `Accept: text/calendar` with `return_type=JSON`, or a malformed `return_type`: not a subscription, so it needs a key (Task 2).
3. Postgres stops answering between two requests: keyed reads are still served, never `500` (Task 1).
4. A key deleted after it was used: its requests still appear in the totals (Task 4).
5. `REQUIRE_API_KEY=1`, `yes` or `on` instead of `true`: the switch is on; an unreadable value is off and reported by `/health` (Task 5).

## Pull requests

| PR | Tasks   | Delivers                                                          |
|----|---------|-------------------------------------------------------------------|
| A  | 0       | #1094 finished (its own branch)                                   |
| B  | 1, 2, 3 | Callers identified and counted. Deploy early: history starts here |
| C  | 4       | Statistics routes                                                 |
| D  | 5, 6, 7 | The requirement, off; limits; importing a client key              |

Each PR branches from `development` after the one before is merged.

## File Structure

| File                                                    | Responsibility                                                           |
|---------------------------------------------------------|--------------------------------------------------------------------------|
| `src/Http/Enum/KeyStatus.php` (new)                     | Outcome of looking at a request's key                                    |
| `src/Services/ClientKeys/BrowserSource.php` (new)       | Where a browser request comes from, with or without `Origin`             |
| `src/Services/Usage/` (new)                             | `UsageCounters`, `RedisUsageCounters`, `DailyHashFlusher`, `UsageSource` |
| `src/Http/Middleware/UsageCountingMiddleware.php` (new) | Counts answered requests                                                 |
| `src/Http/Middleware/RequireKeyMiddleware.php` (new)    | Refuses requests without a key                                           |
| `src/Repositories/UsageRepository.php` (new)            | Reads and writes `usage_daily`                                           |
| `src/Handlers/StatisticsHandler.php` (new)              | `GET /statistics`                                                        |
| `src/Handlers/Admin/StatisticsAdminHandler.php` (new)   | `GET /admin/statistics`                                                  |
| `src/Handlers/Admin/ApiKeyAdminHandler.php` (new)       | `PATCH /admin/api-keys/{id}`                                             |

---

### Task 0: Finish #1094

Work in the existing worktree of branch `feat/installations-summary`.

**Files:** Modify `src/Repositories/InstallationRepository.php`, `docs/superpowers/plans/2026-12-06-admin-statistics.md`; Test
`phpunit_tests/Repositories/InstallationRepositoryTest.php`

- [ ] **Step 1:** Merge `origin/development` into the branch and run `composer test:quick`. Expected: pass.
- [ ] **Step 2:** Write `testTouchRecordsAKeyChangeWithinTheSameMinute`: register a website with key A, call `touch($id, $origin, $keyB)` ten seconds later, assert
  `last_client_key_id` is B; and `testTouchWithTheSameKeyStaysThrottled`: `last_seen_at` is unchanged by a second call with the same key. Run: the first fails unless the
  outdated review thread was already fixed; if it passes, keep the test and skip step 3.
- [ ] **Step 3:** In `touch()`, update when `last_seen_at` is over a minute old **or** `last_client_key_id` differs. Check `ClientKeyMiddleware::firstSightingThisMinute()`:
  add the client key's id to its marker key, or Redis hides the change.
- [ ] **Step 4:** Run the summary's reads in one `REPEATABLE READ, READ ONLY` transaction, joining an open one if the caller has it, so totals and components agree. Run
  the repository tests: pass.
- [ ] **Step 5:** In the plan document use `mktemp` for the log file and keep Composer's exit status. Commit, push, answer and resolve the four threads, merge when clean.

### Task 1: Identify the caller, and say so on the request

**Files:**

- Create: `src/Http/Enum/KeyStatus.php`, `src/Services/ClientKeys/BrowserSource.php`
- Modify: `src/Http/Middleware/ApiKeyMiddleware.php`, `src/Http/Middleware/ClientKeyMiddleware.php`, `src/Router.php:937-960`, `README.md` (client keys section),
  `jsondata/schemas/openapi.json`
- Test: `phpunit_tests/Http/ApiKeyMiddlewareTest.php`, `phpunit_tests/Http/ClientKeyMiddlewareTest.php`, `phpunit_tests/Services/ClientKeys/BrowserSourceTest.php`,
  `phpunit_tests/Http/RouterPipelineTest.php`

**Interfaces:**

- Produces: `enum KeyStatus: string { case NONE = 'none'; case VALID = 'valid'; case INVALID = 'invalid'; case UNVERIFIABLE = 'unverifiable'; public const ATTRIBUTE =
  'key_status';
  public static function of(ServerRequestInterface $request): self; }` (`NONE` when the attribute is absent).
- Produces: `final readonly class BrowserSource { public ?SiteOrigin $site; public bool $isBrowser; public static function of(ServerRequestInterface $request, ?SiteOrigin
  $ownSite): self; }`
- Unchanged: the `api_key`, `client_key` and `installation` attributes.

- [ ] **Step 1: Write `BrowserSourceTest`**, one data provider. Own site is `https://litcal.example.org`.

| `Origin`                 | `Sec-Fetch-Site` | `Sec-Fetch-Mode` | `Referer`                      | `isBrowser` | `site->website`      |
|--------------------------|------------------|------------------|--------------------------------|-------------|----------------------|
| `https://www.parish.org` | any              | any              | any                            | true        | `parish.org`         |
| `null`                   | `same-origin`    | `cors`           | —                              | false       | null                 |
| —                        | `same-origin`    | `cors`           | —                              | true        | `litcal.example.org` |
| —                        | `cross-site`     | `navigate`       | —                              | true        | null                 |
| —                        | `cross-site`     | `no-cors`        | —                              | false       | null                 |
| —                        | —                | —                | `https://litcal.example.org/x` | true        | `litcal.example.org` |
| —                        | —                | —                | `https://other.org/x`          | false       | null                 |
| —                        | `cross-site`     | `cors`           | `https://litcal.example.org/x` | false       | null                 |
| —                        | —                | —                | —                              | false       | null                 |

- [ ] **Step 2:** Run `vendor/bin/phpunit phpunit_tests/Services/ClientKeys/BrowserSourceTest.php`: fails, class missing. Implement; run: passes. `SiteOrigin::fromHeader()`
  refuses a path, so reduce `Referer` to scheme, host and port first.
- [ ] **Step 3: Write the `ApiKeyMiddleware` tests:**
  - `testNoKeyIsNone`, `testValidKeyIsValid`, `testUnknownKeyIsInvalid`: assert `KeyStatus::of($captured)`.
  - `testDatabaseFailureIsUnverifiable`: `validate()` throws `PDOException`; the handler is still called, the status is `UNVERIFIABLE`, `api_key` is null, the failure is logged.
  - `testQueryParameterIsIgnored`: `?api_key=…` gives `NONE`, and `validate()` is never called.
  - Delete the tests of the query parameter's deprecation warning and of the `api_request` audit row.
- [ ] **Step 4:** Run: fail. Implement, removing `extractApiKey()`'s second half, `logUsage()`, the `AuditLogRepository` dependency and `resetLoggedState()` with their
  callers. Run: pass.
- [ ] **Step 5: Write the `ClientKeyMiddleware` tests** (the constructor gains `?SiteOrigin $ownSite = null`, last):
  - `testSameOriginRequestWithoutOriginRecordsTheOwnSite`: `installation['host'] === 'litcal.example.org'`, status `VALID`.
  - `testNavigationIsValidWithoutAnInstallation`: `client_key` set, `installation` null, status `VALID`.
  - `testNonBrowserRequestIsInvalid`: valid key, no browser headers: `client_key` null, status `INVALID`.
  - `testUnknownRevokedAndTestKeyInProductionAreInvalid`; `testLookupFailureIsUnverifiable`.
  - `testRegistrationCapServesUnderTheKey` and `testRegistrationFailureServesUnderTheKey`: `client_key` set, `installation` null, status `VALID`. These replace the existing
    expectations that both are anonymous.
  - `testSecretKeyStatusIsKept`: with `api_key` present the status stays `VALID`; with an `INVALID` secret key and a valid client key it stays `INVALID`,
    while `client_key` is still attached, so nothing changes when the switch is off.
- [ ] **Step 6:** Run: fail. Implement. `fromEnv()` builds the own site from `API_PROTOCOL`, `API_HOST` and `API_PORT` (null when `API_HOST` is unset). Run: pass.
- [ ] **Step 7: Database down while the pipeline is built.** The repositories connect in their constructors, outside `ErrorHandlingMiddleware`. Write
  `testUnreachableDatabaseStillServesReads` in `RouterPipelineTest`, then in `Router` catch the connection failure, log it once, skip both key middlewares, and set the status to
  `UNVERIFIABLE` if the request has `X-Api-Key` or `client_key`, otherwise `NONE`. Expected: `200`, under the anonymous limit.
- [ ] **Step 8:** Update the README section (requests without `Origin`, the cap, the removed `api_key` parameter) and remove `api_key` from OpenAPI if present. Add a
  `CHANGELOG.md` entry for the removal. Commit: `feat(keys)!: say whether a request's key is valid; accept client keys from same-origin pages`.

### Task 2: Recognise calendar subscriptions and give them their own limit

**Files:**

- Modify: `src/Handlers/CalendarHandler.php:6180-6260`, `src/Router.php`, `src/Http/Middleware/ApiKeyRateLimitMiddleware.php`, `.env.example`, `README.md` (limits table)
- Test: `phpunit_tests/Handlers/CalendarHandlerReturnTypeTest.php` (new), `phpunit_tests/Http/ApiKeyRateLimitMiddlewareTest.php`

**Interfaces:**

- Consumes: `KeyStatus` (Task 1).
- Produces: `CalendarHandler::requestedReturnType(ServerRequestInterface $request): ?ReturnTypeParam` (public; null when the request would be refused for its format), which
  `handle()` uses for the header's default; and the boolean request attribute `subscription`, set by `Router` before the pipeline.

- [ ] **Step 1: Write `testRequestedReturnType`** over this table, with the accepted types the router sets. A second test, `testSubscriptionMatchesTheAnswer`, requests each
  row from the live API and asserts that the answer is `text/calendar` exactly when the method returns `ICS`.

| Query                  | `Accept`           | Result |
|------------------------|--------------------|--------|
| `return_type=ICS`      | —                  | `ICS`  |
| `return_type=ICS`      | `application/json` | `ICS`  |
| —                      | `text/calendar`    | `ICS`  |
| `return_type=JSON`     | `text/calendar`    | `JSON` |
| —                      | `text/html`        | `JSON` |
| —                      | —                  | `JSON` |
| `return_type=ics`      | —                  | null   |
| `return_type[]=ICS`    | —                  | `JSON` |
| `return_type=nonsense` | `text/calendar`    | null   |

- [ ] **Step 2:** Run: fail. Implement; run both: pass. If the live answer disagrees with a row, the answer is right: correct the table and the method.
- [ ] **Step 3: Write the limiter tests** (the constructor gains `int $subscriptionLimit = 300`, last; `SUBSCRIPTION_RATE_LIMIT`, below 1 means the default):
  - `testSubscriptionsHaveTheirOwnBucket`: anonymous limit 1, subscription limit 3: three subscriptions pass, the fourth throws `TooManyRequestsException`, and an ordinary
    anonymous request from the same IP still passes.
  - `testSubscriptionWithAProjectKeyUsesTheKeysLimit`: a request with both attributes is limited under `apikey_…`.
- [ ] **Step 4:** Run: fail. Implement with bucket `ics_` + IP, below secret and client keys. `Router` sets the attribute for `GET` only. Run: pass.
- [ ] **Step 5:** Document the variable in `.env.example` and the README. Commit: `feat(limits): separate hourly limit for calendar subscriptions`.

### Task 3: Count answered requests

**Files:**

- Create: `src/Services/Usage/{UsageSource,UsageCounters,NullUsageCounters,RedisUsageCounters,DailyHashFlusher}.php`, `src/Http/Middleware/UsageCountingMiddleware.php`,
  `src/Repositories/UsageRepository.php`, `src/Migrations/Version20261217120000.php`
- Modify: `src/Services/ClientKeys/ClientUsageFlusher.php`, `src/Services/Jobs/Catalog/{JobCatalog,ClientUsageFlushJob}.php`, `src/Router.php`,
  `src/Handlers/Ops/HealthHandler.php`,
  `jsondata/schemas/openapi.json` (health), `DATA_RETENTION.md`
- Test: `phpunit_tests/Http/UsageCountingMiddlewareTest.php`, `phpunit_tests/Services/Usage/RedisUsageCountersTest.php`, `phpunit_tests/Services/Usage/DailyHashFlusherTest.php`,
  `phpunit_tests/Repositories/UsageRepositoryTest.php`

**Interfaces:**

- Consumes: the `api_key` (`id`, `is_system`), `client_key` (`id`) and `subscription` attributes.
- Produces: `enum UsageSource: string` with `PROJECT = 'project'`, `SYSTEM = 'system'`, `CLIENT = 'client'`, `SUBSCRIPTION = 'subscription'`, `ANONYMOUS = 'anonymous'`.
- Produces: `UsageCounters::add(UsageSource $source, string $credentialId, string $route, \DateTimeImmutable $now): void` (never throws).
- Produces: `UsageRepository::add(string $day, UsageSource $source, string $credentialId, string $route, int $count): void` and `transactional(callable $work): void`.
- Produces: `new DailyHashFlusher(KeyValueStore $store, string $prefix, \Closure $transactional, \Closure $write)`, with `$write(string $day, string $field, int $count): bool`
  (false means skipped), `flush(): int`, `skipped(): int`.

- [ ] **Step 1: Migration.** Table `usage_daily`: `day DATE`, `source VARCHAR(16)` with a `CHECK` on the five values, `credential_id VARCHAR(36) NOT NULL DEFAULT ''`,
  `route VARCHAR(40)`, `requests BIGINT NOT NULL DEFAULT 0`, primary key `(day, source, credential_id, route)`. No foreign key, so deleting a key keeps its totals. `up()` also
  runs `DELETE FROM audit_log WHERE action = 'api_request'`. `down()` drops the table; the deleted rows do not come back, and its comment says so.
- [ ] **Step 2: Write `UsageRepositoryTest`:** `testAddAccumulates` (2 then 3 on the same key gives 5) and `testDifferentRoutesAreSeparateRows`. Run: fail. Implement with
  `INSERT … ON CONFLICT … DO UPDATE`. Run: pass.
- [ ] **Step 3: Extract `DailyHashFlusher`** from `ClientUsageFlusher`, which keeps its public methods and delegates. `ClientUsageFlusherTest` must pass unchanged. Add
  `testTwoPrefixesDoNotTouchEachOther`.
- [ ] **Step 4: Write `RedisUsageCountersTest`:** after one `add()` the hash `litcal:usage:2026-12-17` holds field `project:{id}:calendar` = 1 and has a 259200-second
  expiry; a 23:30 time at UTC-5 is counted on the next UTC day; a store error does not propagate. Run: fail. Implement. Run: pass.
- [ ] **Step 5: Write `UsageCountingMiddlewareTest`** (constructor `(UsageCounters $counters, string $route)`):

| Request attributes                | Answer                                   | Counted as               |
|-----------------------------------|------------------------------------------|--------------------------|
| `api_key`, `is_system` false      | 200                                      | `project`, key id        |
| `api_key`, `is_system` true       | 304                                      | `system`, key id         |
| `client_key`                      | 200                                      | `client`, key id         |
| `subscription` true               | 200                                      | `subscription`, empty id |
| `subscription` true and `api_key` | 200                                      | `project`, key id        |
| none                              | 200                                      | `anonymous`, empty id    |
| any                               | 400, 403, 404, 429, 500, or an exception | not counted              |
| any, method `OPTIONS`             | 200                                      | not counted              |

  Only answers below 400 count as answered.

- [ ] **Step 6:** Run: fail. Implement. In `Router`, pipe it right after the rate limiter on the key-checked routes. The route name is the first path segment, with `''` as
  `calendar` and `metadata` as `calendars`. Run: pass.
- [ ] **Step 7: Flush.** `ClientUsageFlushJob` takes a second flusher and flushes both, even if the first fails (rethrow the first failure). Its line becomes
  `client-usage-flush rows=%d skipped=%d usage_rows=%d usage_skipped=%d`. Fields whose source is unknown are skipped. Extend its test.
- [ ] **Step 8: Health.** Add `api_keys: {"counting": "ok"|"unavailable"}`, `unavailable` when Redis is not configured or not reachable. It never changes the top-level status.
  Update the OpenAPI schema and the handler's test.
- [ ] **Step 9: Check the whole path** against the local stack: 5 requests with a key and 2 subscriptions, run the flush job, and `usage_daily` holds 5 and 2.
- [ ] **Step 10:** Update `DATA_RETENTION.md`: usage totals carry no IP address; the `api_request` rows are deleted. Commit: `feat(usage): count answered requests per day,
  key and route (#630)`.

### Task 4: Statistics routes

**Files:**

- Create: `src/Handlers/StatisticsHandler.php`, `src/Handlers/Admin/StatisticsAdminHandler.php`
- Modify: `src/Repositories/UsageRepository.php`, `src/Router.php`, `jsondata/schemas/openapi.json`, `README.md`
- Test: `phpunit_tests/Repositories/UsageRepositoryTest.php`, `phpunit_tests/Handlers/StatisticsHandlerTest.php`, `phpunit_tests/Handlers/Admin/StatisticsAdminHandlerTest.php`,
  `phpunit_tests/Routes/Readonly/StatisticsTest.php`

**Interfaces:**

- Consumes: `usage_daily` (Task 3); `ClientKeysAdminSupport::requireAdmin()` and `parseDays()`.
- Produces: `UsageRepository::publicSummary(\DateTimeImmutable $now): array` and `UsageRepository::adminSummary(int $days, \DateTimeImmutable $now): array`, with these shapes:

```json
{
    "since": "2026-12-20",
    "applications": 3,
    "websites": { "total": 12, "active_30_days": 9 },
    "requests": { "monthly": [{ "month": "2026-12", "external": 5210, "own": 880, "subscriptions": 2300 }] }
}
```

```json
{
    "days": 30,
    "applications": [{ "id": "uuid", "name": "Parish app", "owner_id": "123", "is_system": false, "requests": 900, "last_used_at": "2026-12-19T10:00:00+00:00" }],
    "components": [{ "component": "liturgy-components-js", "requests": 400 }],
    "routes": [{ "route": "calendar", "requests": 1200 }],
    "subscriptions": 2300,
    "anonymous": 40,
    "deleted_keys": 12
}
```

- [ ] **Step 1: Write the repository tests** on seeded rows:
  - `testMonthlySplit`: `project`, `anonymous` and other client keys are `external`; `system` and client keys with component `frontend` are `own`; `subscription` is
    `subscriptions`.
    The three sum to all seeded requests.
  - `testMonthsWithoutRequestsAreZero`: months between the first and the current one are all present, in order.
  - `testNoDataYet`: `since` is null and `monthly` is empty.
  - `testApplicationsCountsApprovedActiveNonSystem`.
  - `testWebsitesLeavesOutBlockedAndOurOwn`: a website that has used a `frontend` key (first, last, or in `installation_usage_daily`) is ours.
  - `testDeletedKeysStayInTheTotals`: a `project` row whose key is gone is in `external`, and in `deleted_keys` for administrators.
  - `testAdminSummaryOrdersHeaviestFirst`, and rows outside the window are left out.
- [ ] **Step 2:** Run: fail. Implement both, each in one read-only `REPEATABLE READ` transaction. Run: pass.
- [ ] **Step 3: Write the handler tests:** `/statistics` answers `200` JSON with `Cache-Control: private, max-age=3600`, allows `GET` only (`405` otherwise), and gives `503`
  without a database. No seeded application name, website or owner id appears in its body. `/admin/statistics` gives `401` signed out, `403` without the admin role, `422` for
  `days=0` and `days=366`, and defaults to 30.
- [ ] **Step 4:** Run: fail. Implement; route `statistics` in `Router` as a public read, so the key middlewares apply to it, and `admin/statistics` with the other admin
  routes. Run: pass.
- [ ] **Step 5:** Document both in OpenAPI and the README. Commit: `feat(statistics): public totals and per-application figures for administrators (#630)`.

### Task 5: The requirement

**Files:**

- Create: `src/Http/Middleware/RequireKeyMiddleware.php`
- Modify: `src/Router.php`, `src/Handlers/Ops/HealthHandler.php`, `.env.example`, `jsondata/schemas/openapi.json`, `README.md`, `.github/workflows/deploy.yaml:446`
- Test: `phpunit_tests/Http/RequireKeyMiddlewareTest.php`, `phpunit_tests/Http/RouterPipelineTest.php`

**Interfaces:**

- Consumes: `KeyStatus::of()` (Task 1), the `subscription` attribute (Task 2).
- Produces: `new RequireKeyMiddleware(bool $required, bool $databaseConfigured, ?\DateTimeImmutable $requiredFrom, string $route)` and `fromEnv(string $route): self`, reading
  `REQUIRE_API_KEY`, `API_KEY_REQUIRED_FROM` (`YYYY-MM-DD`, midnight UTC) and `DEVELOPER_DASHBOARD_URL`.

- [ ] **Step 1: Write `RequireKeyMiddlewareTest`** with the switch on:

| Request                                   | `key_status`      | Result                             |
|-------------------------------------------|-------------------|------------------------------------|
| `GET calendar`                            | `NONE`            | `401`, "no key" text               |
| `GET calendar`                            | `INVALID`         | `401`, "not accepted" text         |
| `GET calendar`                            | `VALID`           | passes                             |
| `GET calendar`                            | `UNVERIFIABLE`    | passes                             |
| `GET calendar`, subscription              | `NONE`, `INVALID` | passes                             |
| `GET schemas`                             | `NONE`            | passes                             |
| `GET schemas`                             | `INVALID`         | `401`                              |
| `POST calendar`                           | `NONE`            | `401`                              |
| `PUT`, `PATCH`, `DELETE data`             | `NONE`            | passes (the sign-in check follows) |
| `PUT data`                                | `INVALID`         | `401`                              |
| `OPTIONS calendar`                        | `NONE`            | passes                             |
| any but `OPTIONS`, no database configured | any               | `503` naming `DB_HOST`             |

  With the switch off every row passes. With it off and a date set, `NONE` and `INVALID` answers on rows that would be refused carry `Deprecation: @<unix time>` and
  `Sunset: <HTTP date>`, and no other answer does.

- [ ] **Step 2:** Run: fail. Implement with this exact text, the last sentence only when `DEVELOPER_DASHBOARD_URL` is set. Run: pass.

```text
This request needs an API key. Send a project key in the X-Api-Key header, or a client key in the client_key parameter from a web page. Calendar subscriptions (return_type=ICS) need no key. Get a key at {url}

This API key was not accepted: it is unknown, revoked or expired, or it is a client key used outside a web page. Get a key at {url}
```

- [ ] **Step 3: Write the pipeline tests:** a `401` carries `Access-Control-Allow-Origin: *`; a refused request does not use up the IP's limit and is not counted; a blocked
  website still gets `403` on a subscription; a request claiming `X-Forwarded-For: 127.0.0.1` without a key gets `401`. Run: fail. Pipe the middleware between
  `ClientKeyMiddleware` and
  the limiter, and also in the branch without a database. Add `Deprecation` and `Sunset` to the exposed headers. Run: pass.
- [ ] **Step 4: Parsing.** `testSwitchValues`: `true`, `1`, `yes`, `on` are on; unset, `false`, `0`, empty are off; `maybe` is off, and `/health` reports
  `"required": "misconfigured"`. Otherwise `api_keys.required` is `true` or `false`. A malformed date is ignored and reported as `"required_from": "misconfigured"`.
- [ ] **Step 5:** Point the deploy workflow's check at `/health`, keeping its retries.
- [ ] **Step 6: Run it for real:** start the local API with the switch on, and confirm with `curl` each "Done when" line of the spec that concerns the API.
- [ ] **Step 7:** Document the variables, add both key types to OpenAPI `securitySchemes` and to the data operations, add their `401`. Commit:
  `feat(keys): REQUIRE_API_KEY requires a key on data requests (#707)`.

### Task 6: Key limits only administrators can raise

**Files:**

- Create: `src/Handlers/Admin/ApiKeyAdminHandler.php`
- Modify: `src/Handlers/ApplicationsHandler.php:443-449`, `src/Repositories/ApiKeyRepository.php`, `src/Router.php`, `.env.example`, `jsondata/schemas/openapi.json`
- Test: the matching test files under `phpunit_tests/Handlers` and `phpunit_tests/Repositories`

**Interfaces:**

- Produces: `ApiKeyRepository::setRateLimit(string $keyId, int $perHour): bool`; `PATCH /admin/api-keys/{id}` with body `{"rate_limit": 5000}`, answering the key without
  its hash.

- [ ] **Step 1: Write the tests:** creating a key without `rate_limit` gives 1000; `rate_limit: 1000` is accepted; `1001` is refused by `ValidationException` with
  "rate_limit may be at most 1000; ask an administrator for more"; rotating a key an administrator raised to 5000 keeps 5000. `PATCH` gives `200` and the new value, `404` for an
  unknown id, `422` below 1 or for a non-integer, `403` for a non-administrator, and writes one `audit_log` row with the old and new limits.
- [ ] **Step 2:** Run: fail. Implement; the maximum is `API_KEY_DEFAULT_RATE_LIMIT`, whose default becomes 1000 in code and `.env.example`. The update and its audit row share a
  transaction, as in `ClientKeyAdminHandler`. Run: pass.
- [ ] **Step 3:** Add each application's keys (`id`, `key_prefix`, `name`, `rate_limit_per_hour`) to `GET /admin/applications/{uuid}`, with a test, so an administrator can find
  the id. Update OpenAPI. Commit: `feat(keys): cap the limit developers can choose`.

### Task 7: Register one client key in several databases

**Files:** Modify `src/Repositories/ClientKeyRepository.php`, `scripts/mint-client-key.php`; Test `phpunit_tests/Repositories/ClientKeyRepositoryTest.php`

**Interfaces:** Produces `ClientKeyRepository::register(string $plainKey, string $component, string $componentVersion, ?string $notes, string $createdBy): array` (the record);
`generate()` uses it.

- [ ] **Step 1: Write the tests:** a registered key is found by `findActive()`; the environment is read from the key (`litclient_test_…` gives `test`); a malformed key throws
  `InvalidArgumentException`; a key already present throws `ConflictException` and leaves the stored row as it was, even if revoked.
- [ ] **Step 2:** Run: fail. Implement, and add `--key=litclient_…` to the script: it refuses `--test` alongside it, prints the prefix and not the key, and exits 1 with the
  message on a malformed or existing key. Run: pass.
- [ ] **Step 3:** Document in the README. Commit: `feat(scripts): register an existing client key`.

---

## After each merge

- Staging deploys and migrates by itself. Check `/health`, then that a request with a key and one without still answer as before.
- After PR B: confirm `usage_daily` fills after the next flush (within five minutes).
- After PR D: staging's `API_KEY_DEFAULT_RATE_LIMIT=100` must be raised to 1000, or it stays the maximum. `REQUIRE_API_KEY` stays off on `dev`.
