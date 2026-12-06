# Admin Statistics Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task.
> Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let an admin see how many websites (installations) use the API, and with which browser component, on a new Frontend page backed by one new API summary route.

**Architecture:** The API gains `GET /admin/installations/summary`, answered by one SQL query in `InstallationRepository::summary()`; the existing `InstallationAdminHandler`
routes it. The Frontend gains `admin-statistics.php`, whose page module fetches that route with credentials and renders totals cards plus a per-component table, with
the pure rendering split into its own module so Vitest can test it.

**Tech Stack:** PHP 8.4, PostgreSQL 17, PHPUnit 12, PHPStan level 10 (API); PHP 8.1+, Bootstrap 5, ES modules, Vitest + jsdom (Frontend).

**Spec:** the short design approved in conversation on 2026-12-06, reproduced verbatim under "Design" below.

## Design (approved)

- **API `GET /admin/installations/summary`**, admin only like the other admin routes. Optional `days` window, 1 to 365, default 30. Returns `totals` (all
  websites, blocked, new in the window, active in the window, requests in the window) and `components` (one row per component: active keys, versions seen, all
  websites, active and new websites, requests), sorted by website count.
- **"Every component seen":** a website counts under a component if any of that component's keys is the website's first key, its latest key, or appears in its
  daily request counts. Counting first and latest keys keeps the numbers right without Redis; only the request counts need it. One website can count under several
  components, so component rows can add up to more than the totals, and the page says so.
- OpenAPI entry, a database test for the counting (including a website that uses two components), and a handler test for `days` validation.
- **Frontend `admin-statistics.php`**, admins only, linked from the admin navigation: totals as cards, a per-component table, a 7 / 30 / 90 / 365-day selector.
  Built like the existing admin pages (gettext strings, a module under `assets/js/` calling the API with credentials), with a unit test for the rendering.
- **Delivery:** two PRs, API first, then Frontend; both target `development`.

## Global Constraints

- API worktree: `worktrees/api-installations-summary` (branch `feat/installations-summary`); Frontend worktree: `worktrees/frontend-admin-statistics` (branch
  `feat/admin-statistics`). Both from `origin/development`; PRs target `development`.
- The window is `day >= CURRENT_DATE - days` for usage rows and `>= (CURRENT_DATE - days)` for timestamps — the same bound `usageForInstallation()` already uses.
  Response echoes it as `since` (`YYYY-MM-DD`).
- `days` validation reuses `ClientKeysAdminSupport::parseDays()` unchanged (message: `"days" must be an integer from 1 to 365`).
- Every count in the response is a JSON integer, never `null` (empty sums are `0`).
- Keys of every `environment` (`live`, `test`) count; `active_keys` counts `is_active = TRUE AND revoked_at IS NULL`.
- No `return_type` handling on admin routes (API CLAUDE.md).
- Never `--no-verify`, never amend; commit messages end with the two attribution lines from the session.
- API tests that touch Postgres need the compose DB (`DB_PORT=55433`, postgres:17 Debian); start it with `docker compose up -d db` in the API checkout.

## Review Focus

1. A website whose first and last keys are the same component, or that used two keys of one component, counts **once** under it — pinned in Task 1.
2. An empty database returns zeros and `components: []`, not `null` sums — pinned in Task 1.
3. A revoked key's websites still count under its component, while `active_keys` drops it — pinned in Task 1.
4. `POST /admin/installations/summary` is 405, and `summary` is never parsed as a website id — pinned in Task 2.
5. A failed load (401, 500, network) shows the error text on the page instead of an empty table, and component names are HTML-escaped — pinned in Task 3.

---

### Task 1: `InstallationRepository::summary()`

**Files:**

- Modify: `src/Repositories/InstallationRepository.php` (new public method after `usageForClientKey()`)
- Test: `phpunit_tests/Repositories/InstallationRepositoryTest.php`

**Interfaces:**

- Produces:
  `summary(int $days = 30): array{days: int, since: string, totals: array{websites: int, blocked_websites: int, new_websites: int, active_websites: int, requests: int},
  components: list<array{component: string, active_keys: int, versions: list<string>, websites: int, active_websites: int, new_websites: int, requests: int}>}`

- [ ] **Step 1: Write the failing tests** in `InstallationRepositoryTest`. Mint keys with `ClientKeyRepository::generate($component, $version, 'test', null, 'cli')`;
  move timestamps with `UPDATE installations SET first_seen_at/last_seen_at = now() - interval '…'`, as `testTouchIsThrottled` does.

```php
public function testSummaryOfAnEmptyDatabaseIsAllZeros(): void
{
    self::$pdo->exec('TRUNCATE installation_usage_daily, installation_origins, installations, client_keys CASCADE');
    $s = $this->repo->summary(30);
    self::assertSame(30, $s['days']);
    self::assertSame(self::$pdo->query('SELECT (CURRENT_DATE - 30)::text')->fetchColumn(), $s['since']);
    self::assertSame(['websites' => 0, 'blocked_websites' => 0, 'new_websites' => 0, 'active_websites' => 0, 'requests' => 0], $s['totals']);
    self::assertSame([], $s['components']);
}

public function testAWebsiteCountsUnderEveryComponentItUsed(): void
{
    // react1 = setUp's $this->keyId re-minted as component 'react'; react2 a second react key; jq a 'jquery' key; idle a 'idle' key with no websites
    // a.example.org: first react1, then touch() with jq           → react 1, jquery 1 (first/last keys, no usage)
    // b.example.org: first react1, usage 4 today via react2       → react counts it ONCE
    // c.example.org: first jq, usage 5 today via jq, blocked       → blocked_websites 1
    $s = $this->repo->summary(30);
    self::assertSame(3, $s['totals']['websites']);
    self::assertSame(1, $s['totals']['blocked_websites']);
    $by = array_column($s['components'], null, 'component');
    self::assertSame(2, $by['react']['websites']);
    self::assertSame(2, $by['jquery']['websites']);
    self::assertSame(0, $by['idle']['websites']);
    self::assertSame(['jquery', 'react', 'idle'], array_column($s['components'], 'component')); // websites desc, then name asc
    self::assertSame(4, $by['react']['requests']);
    self::assertSame(5, $by['jquery']['requests']);
    self::assertSame(9, $s['totals']['requests']);
}

public function testWindowSeparatesNewActiveAndOldWebsites(): void
{
    // old.example.org first_seen 100 days ago, last_seen 100 days ago, usage 3 on CURRENT_DATE - 50 → in no 30-day bucket
    // new.example.org first_seen now                                                           → new 1, active 1
    $s = $this->repo->summary(30);
    self::assertSame(2, $s['totals']['websites']);
    self::assertSame(1, $s['totals']['new_websites']);
    self::assertSame(1, $s['totals']['active_websites']);
    self::assertSame(0, $s['totals']['requests']);
    self::assertSame(3, $this->repo->summary(60)['totals']['requests']);
}

public function testRevokedKeysStillCountTheirWebsites(): void
{
    // one website on key K of component 'c'; revoke K via ClientKeyRepository
    $row = array_column($this->repo->summary(30)['components'], null, 'component')['c'];
    self::assertSame(0, $row['active_keys']);
    self::assertSame(1, $row['websites']);
    self::assertSame(['1'], $row['versions']);
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `vendor/bin/phpunit phpunit_tests/Repositories/InstallationRepositoryTest.php --filter Summary\|EveryComponent\|Window\|Revoked`
Expected: 4 errors, `Call to undefined method …InstallationRepository::summary()`.

- [ ] **Step 3: Implement `summary(int $days = 30): array`.** Two prepared statements, both binding `days` as `PDO::PARAM_INT` with
  `max(1, min(365, $days))`. Totals come from `installations` plus one `SUM` over `installation_usage_daily` (`COALESCE(…, 0)`). Components use this query
  (the one algorithm the signature leaves open):

```sql
WITH win AS (SELECT CURRENT_DATE - CAST(:days AS INTEGER) AS since),
seen AS (                                   -- (installation, component) pairs, each at most once
    SELECT i.id AS installation_id, k.component
    FROM installations i JOIN client_keys k ON k.id IN (i.first_client_key_id, i.last_client_key_id)
    UNION
    SELECT u.installation_id, k.component
    FROM installation_usage_daily u JOIN client_keys k ON k.id = u.client_key_id
),
active AS (
    SELECT u.installation_id, k.component
    FROM installation_usage_daily u JOIN client_keys k ON k.id = u.client_key_id, win
    WHERE u.day >= win.since
    UNION
    SELECT i.id, k.component
    FROM installations i JOIN client_keys k ON k.id = i.last_client_key_id, win
    WHERE i.last_seen_at >= win.since
)
SELECT k.component,
       COUNT(DISTINCT k.id) FILTER (WHERE k.is_active AND k.revoked_at IS NULL) AS active_keys,
       ARRAY_TO_JSON(ARRAY_AGG(DISTINCT k.component_version ORDER BY k.component_version)) AS versions,
       (SELECT COUNT(*) FROM seen s WHERE s.component = k.component) AS websites,
       (SELECT COUNT(*) FROM active a WHERE a.component = k.component) AS active_websites,
       (SELECT COUNT(*) FROM seen s JOIN installations i ON i.id = s.installation_id, win
         WHERE s.component = k.component AND i.first_seen_at >= win.since) AS new_websites,
       (SELECT COALESCE(SUM(u.request_count), 0) FROM installation_usage_daily u JOIN client_keys k2 ON k2.id = u.client_key_id, win
         WHERE k2.component = k.component AND u.day >= win.since) AS requests
FROM client_keys k
GROUP BY k.component
ORDER BY websites DESC, k.component ASC
```

Cast every count with `(int)`, decode `versions` with `json_decode(..., true)`, and return `since` as `(CURRENT_DATE - days)::text` from the totals query. The
`active_websites` total is `last_seen_at >= since`; `new_websites` is `first_seen_at >= since`.

- [ ] **Step 4: Run them and watch them pass**

Run: `vendor/bin/phpunit phpunit_tests/Repositories/InstallationRepositoryTest.php`
Expected: all tests pass, including the 4 new ones.

- [ ] **Step 5: Static analysis and style**

Run: `composer analyse && composer lint`
Expected: `[OK] No errors` and no phpcs violations.

- [ ] **Step 6: Commit**

```bash
git add src/Repositories/InstallationRepository.php phpunit_tests/Repositories/InstallationRepositoryTest.php
git commit -m "feat(installations): summary counts per component, every component seen"
```

---

### Task 2: `GET /admin/installations/summary` route and OpenAPI

**Files:**

- Modify: `src/Handlers/Admin/InstallationAdminHandler.php:105-134` (GET dispatch and the 405 fallback)
- Modify: `src/Router.php:712-719` (route comment block)
- Modify: `jsondata/schemas/openapi.json` (new path after `/admin/installations/{id}/usage`; new schema `InstallationsSummaryResponse` next to `ClientKeyUsageResponse`)
- Test: `phpunit_tests/Handlers/Admin/InstallationAdminHandlerTest.php`, `phpunit_tests/Repositories/InstallationRepositoryTest.php`

**Interfaces:**

- Consumes: `InstallationRepository::summary(int $days = 30)` from Task 1; `parseDays(ServerRequestInterface): int` from `ClientKeysAdminSupport`.
- Produces: `GET /admin/installations/summary?days=N` → `200` with exactly `summary()`'s array as the JSON body; OpenAPI `operationId` `adminWebsitesSummary`,
  tag `Admin - Client Keys`, security `BearerAuth` / `CookieAuth`, parameter `days` (integer, 1–365, default 30).

- [ ] **Step 1: Write the failing tests** in `InstallationAdminHandlerTest`:

```php
public function testSummaryPassesDaysAndReturnsTheRepositoryResult(): void
{
    $this->installations->expects(self::once())->method('summary')->with(90)
        ->willReturn(['days' => 90, 'since' => '2026-09-07', 'totals' => ['websites' => 4], 'components' => []]);
    $this->installations->expects(self::never())->method('getById');
    $body = $this->decodeJsonBody($this->handler()->handle($this->withOidcUser($this->requestFor('GET', '/admin/installations/summary', ['days' => '90']))));
    self::assertSame(4, $body['totals']['websites']);
}

public function testSummaryRejectsBadDays(): void          // data provider: '0', '366', 'abc', '-1' → UnprocessableContentException
public function testSummaryDefaultsToThirtyDays(): void      // no query → summary() called with 30
public function testPostToSummaryIs405(): void               // POST /admin/installations/summary → MethodNotAllowedException
public function testSummaryNeedsAdmin(): void                // viewer role → ForbiddenException
```

And in `InstallationRepositoryTest`, mirroring `testListedOriginsMatchTheOpenApiWebsiteSchema`:
`testSummaryMatchesTheOpenApiSchema()` — validate `summary(30)` (with one website, so `components` is non-empty) against
`#/components/schemas/InstallationsSummaryResponse`.

- [ ] **Step 2: Run them and watch them fail**

Run:

```bash
vendor/bin/phpunit phpunit_tests/Handlers/Admin/InstallationAdminHandlerTest.php --filter Summary
vendor/bin/phpunit phpunit_tests/Repositories/InstallationRepositoryTest.php --filter OpenApi
```

Expected: the handler tests fail with `NotFoundException` (POST one with `NotFoundException` instead of 405); the schema test fails on the missing schema.

- [ ] **Step 3: Implement.** In `handle()`, GET: `if ($sub === ['summary']) return $this->encodeResponseBody($response, $this->installations()->summary($this->parseDays($request)));`
  placed before the two-segment checks. Add `$sub === ['summary']` to the 405 fallback condition. Add
  `// GET  /admin/installations/summary        - Totals and per-component counts` to the Router comment. Write the OpenAPI path and the
  `InstallationsSummaryResponse` schema: `required` on every key in Task 1's return type, integers with `minimum: 0`, `since` `format: date`,
  `versions` an array of strings, `additionalProperties: false` on `totals` and on each component row. The description states that a website using several
  components counts under each, so component rows can sum to more than `totals.websites`, and that `requests` needs Redis.

- [ ] **Step 4: Run them and watch them pass**

Run: `vendor/bin/phpunit phpunit_tests/Handlers/Admin/InstallationAdminHandlerTest.php phpunit_tests/Repositories/InstallationRepositoryTest.php`
Expected: all pass.

- [ ] **Step 5: Full gate**

Run:

```bash
composer analyse && composer lint && composer lint:openapi && composer lint:jsondata
LOG=/tmp/claude-1000/s/692085466917/scratchpad/api-quick.log
composer test:quick > "$LOG" 2>&1; tail -5 "$LOG"
```

Expected: no errors; Redocly reports the file valid; PHPUnit `OK` (skips allowed where the live API is not running).

- [ ] **Step 6: Commit**

```bash
git add src/Handlers/Admin/InstallationAdminHandler.php src/Router.php jsondata/schemas/openapi.json phpunit_tests/
git commit -m "feat(admin): GET /admin/installations/summary"
```

---

### Task 3: Frontend statistics page

Run in `worktrees/frontend-admin-statistics`.

**Files:**

- Create: `admin-statistics.php` (copy `admin-locales.php`'s guards, head, layout includes and config-block pattern)
- Create: `assets/js/admin-statistics-render.js` (pure, exported, no DOM lookups at import time)
- Create: `assets/js/admin-statistics.js` (page module; auto-loaded as `type="module"` by `layout/footer.php` because the name matches the page)
- Modify: `layout/header.php` (sidebar link after the Dashboard link, inside an `if ($authHelper->hasRole('admin'))`, `$currentPage === 'admin-statistics'`,
  icon `fas fa-fw fa-chart-bar`, label `_('Statistics')`)
- Modify: `admin-dashboard.php` (a card after the Supported Locales card, same markup, icon `fa-chart-bar`, title `_('Statistics')`, text
  `_('See how many websites use the API, and with which component')`, button `_('View')` → `admin-statistics.php`)
- Test: `assets/js/__tests__/adminStatistics.test.js`

**Interfaces:**

- Consumes: Task 2's route and response shape.
- Produces (in `admin-statistics-render.js`):
  - `renderTotals(totals: object, i18n: object): string` — five Bootstrap cards (`websites`, `active_websites`, `new_websites`, `blocked_websites`, `requests`), numbers
    through `Intl.NumberFormat(locale)`.
  - `renderComponentRows(components: array, i18n: object): string` — one `<tr>` per component: name, versions joined by a comma and a space, websites, active, new, requests,
    active keys; a single `<td colspan="7">` row with `i18n.noComponents` when empty.
  - `escapeHtml(s: string): string`.
- Page config: `window.AdminStatisticsConfig = { apiUrl, locale, i18n }`; element ids `daysSelect` (options 7/30/90/365, 30 selected), `refreshBtn`, `totalsRow`,
  `componentsTableBody`, `loadError` (alert, hidden by default), `sinceNote`.

- [ ] **Step 1: Write the failing test** `assets/js/__tests__/adminStatistics.test.js`:

```js
import { renderTotals, renderComponentRows, escapeHtml } from '../admin-statistics-render.js';
const i18n = { locale: 'en', websites: 'Websites', activeWebsites: 'Active', newWebsites: 'New', blockedWebsites: 'Blocked', requests: 'Requests', noComponents: 'No components yet' };

it('formats every total', () => {
    const html = renderTotals({ websites: 1234, active_websites: 9, new_websites: 3, blocked_websites: 1, requests: 45210 }, i18n);
    expect(html).toContain('1,234'); expect(html).toContain('45,210'); expect(html).toContain('Blocked');
});
it('renders one row per component with its versions', () => {
    const html = renderComponentRows([{ component: 'liturgy-of-the-day-react', active_keys: 1, versions: ['1.0.0', '1.1.0'], websites: 10, active_websites: 8, new_websites: 2, requests: 4000 }], i18n);
    expect(html.match(/<tr/g)).toHaveLength(1); expect(html).toContain('1.0.0, 1.1.0'); expect(html).toContain('4,000');
});
it('says so when there are no components', () => {
    expect(renderComponentRows([], i18n)).toContain('colspan="7"');
    expect(renderComponentRows([], i18n)).toContain('No components yet');
});
it('escapes component names', () => {
    expect(renderComponentRows([{ component: '<img src=x onerror=alert(1)>', active_keys: 0, versions: [], websites: 0, active_websites: 0, new_websites: 0, requests: 0 }], i18n))
        .not.toContain('<img');
    expect(escapeHtml(`"&'<>`)).toBe('&quot;&amp;&#39;&lt;&gt;');
});
```

- [ ] **Step 2: Run it and watch it fail**

Run: `yarn test:unit assets/js/__tests__/adminStatistics.test.js`
Expected: FAIL, cannot resolve `../admin-statistics-render.js`.

- [ ] **Step 3: Implement the render module**, then the page and page module. `admin-statistics.js` loads on `DOMContentLoaded`, on `daysSelect` change and on
  `refreshBtn` click, it fetches the summary:

  ```js
  fetch(`${apiUrl}/admin/installations/summary?days=${days}`, { credentials: 'include', headers: { Accept: 'application/json' } })
  ```

  - On `!response.ok` or a thrown error: show `loadError` with `i18n.loadFailed` ("Could not load statistics: %s", where %s is the problem document's `detail`,
    else the status text or error message), and clear both containers.
  - On success: hide `loadError`, fill `totalsRow` and `componentsTableBody`, and set `sinceNote` from `i18n.since` ("Since %s", the date formatted with
    `Intl.DateTimeFormat(locale, { dateStyle: 'long', timeZone: 'UTC' })`).
  - Under the table, a muted small paragraph with two gettext strings: "A website that uses several components is counted under each of them, so the rows can
    add up to more than the total." and "Request counts are collected only when the API has Redis."
  - Every string goes through `_()` in the PHP config block, with `// translators:` comments on the two strings that contain %s.

- [ ] **Step 4: Run the tests and watch them pass**

Run: `yarn test:unit`
Expected: every test file passes, including the 4 new tests.

- [ ] **Step 5: PHP gate**

Run: `composer lint && composer analyse && composer test`
Expected: no phpcs violations, `[OK] No errors`, PHPUnit `OK`.

- [ ] **Step 6: Browser check** (API Task 2 checked out and running on 8001, Frontend on 3000, the Frontend's Zitadel up): sign in as the documented local admin,
  open `admin-statistics.php`, switch the window to 7 and 365, and confirm the numbers match `GET /admin/installations/summary` for the same `days`. Then stop the
  API and confirm the error alert appears. Close the browser and delete the workspace `.playwright-mcp/` folder afterwards.

- [ ] **Step 7: Commit**

```bash
git add admin-statistics.php assets/js/admin-statistics.js assets/js/admin-statistics-render.js assets/js/__tests__/adminStatistics.test.js layout/header.php admin-dashboard.php
git commit -m "feat(admin): statistics page for websites per component"
```
