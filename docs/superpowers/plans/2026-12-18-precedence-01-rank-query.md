# Precedence, PR 1: one rank query instead of bag checks — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the Roman engine one question, "how high does the highest celebration on this day rank?", move every
equivalent bag check onto it, and prove with a widened golden master that no calendar output changes.

**Architecture:** `LiturgicalEventCollection` keeps its bags (solemnities, feastsLord, feasts, memorials), which are
also output lists. A new rank query derives a day's rank from bag membership, so it is exactly equivalent to the
composite checks it replaces. PR 2 (separate plan) then changes the call sites whose *behaviour* must change.

**Tech Stack:** PHP 8.4, PHPUnit 12, PHPStan level 10, phpcs.

**Spec:** `docs/superpowers/specs/2026-12-18-precedence-and-diocesan-groups-design.md` (section "PR 1 — the bag refactor").

## Global Constraints

- PR 1 must leave every golden master fixture byte-identical once the widened fixtures are committed (spec anti-goal).
- Ambrosian rite code paths are not touched.
- Never mutate `jsondata/` in a test. Never run PHPUnit with a CLI `--exclude-group` (it un-fences
  `golden-master-generate`); use `composer test:quick`, or name a test file.
- Handler tests skip without `.env.local` (JWT_SECRET): before running them, create the worktree's `.env.local` by
  absolute path, only if it does not exist, with `APP_ENV=test`, `API_PROTOCOL=http`, `API_HOST=localhost`,
  `API_PORT=8000`, `API_BASE_PATH=` and a random 64-hex `JWT_SECRET`. It is untracked; never commit it.
- Every git command that signs, fetches or pushes starts with `export SSH_AUTH_SOCK=/tmp/ssh-Y7E0jqkSQp1p/agent.739583`.
  Never `--no-verify`.
- Commit messages end with the two lines
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` and
  `Claude-Session: https://claude.ai/code/session_01MsFmrEgx7tnM5Ra7ZiGBRa`.
- Worktree: `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-precedence`, branch `refactor/feasts-lord-bag`.
  Work only there; never in the main checkout.

## Review Focus

1. A day holding entries in two bags (a solemnity added beside a Sunday, a feast beside a memorial): the rank is the
   highest of them, never the first bag found — pinned in Task 2.
2. A Sunday of Advent, Lent or Easter (HIGHER_SOLEMNITY, in the solemnities bag) must rank above an ordinary
   solemnity — pinned in Task 2.
3. A day with only an optional memorial or a weekday has no rank (`null`), so "at least MEMORIAL" is false — pinned in
   Task 2.
4. An event whose grade was changed after it was added (setProperty grade) ranks by the bag `recategorizeByGrade` moves
   it to, exactly as the old checks saw it. For `FEAST` to `MEMORIAL` that is its new grade (pinned in Task 2); a grade
   of `FEAST_LORD` or above goes to `solemnities`, so it ranks `SOLEMNITY` (a bag inconsistency left for PR 2).
5. A call site whose old check cannot be written as "rank at least X" (single-bag checks used for equal-rank
   coincidence) is left untouched, not approximated — enforced by the zero-diff golden master in Task 3.

---

### Task 1: Widen the golden master (from unchanged code)

**Files:**

- Modify: `phpunit_tests/Support/GoldenMaster.php` (the `MATRIX` constant)
- Create: `phpunit_tests/fixtures/golden-master/*.json` (generated)

**Interfaces:**

- Produces: the fixture set every later task, and PR 2, diff against.

- [ ] **Step 1: Add matrix rows**, same shape as the existing ones (`label`, `method`, `uri`, `headers` JSON,
  `pathParams`):
  - nations, year 2025: `nation-CA-2025`, `nation-FR-2025`, `nation-HR-2025`, `nation-IT-2025`, `nation-NL-2025`,
    `nation-PL-2025`, `nation-US-2025`, `nation-VA-2025`;
  - nations, year 2023, not yet covered: `nation-CA-2023`, `nation-FR-2023`, `nation-HR-2023`, `nation-NL-2023`,
    `nation-PL-2023`;
  - one liturgical-year case: `nation-FR-2026-litur` (`/calendar/nation/FR/2026?year_type=LITURGICAL`);
  - dioceses, year 2025: `diocese-agrige-2025` (`agrige_it`), `diocese-roermo-2025` (`roermo_nl`),
    `diocese-bredad-2025` (`bredad_nl`), `diocese-boston-2025` (`boston_us`), `diocese-charlo-2025` (`charlo_ca`).
- [ ] **Step 2: Create `.env.local`** as in Global Constraints (guarded, absolute path).
- [ ] **Step 3: Generate.** Run
  `vendor/bin/phpunit --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`.
  Expected: 1 test, OK; `git status` shows only new fixture files (the 9 existing ones unchanged — if any existing
  fixture changed, stop: `development` has drifted from its fixtures, report it, do not commit).
- [ ] **Step 4: Verify.** Run `vendor/bin/phpunit phpunit_tests/Handlers/CalendarGoldenMasterTest.php`.
  Expected: 28 tests (9 existing + 19 new), all pass (none skipped).
- [ ] **Step 5: Commit** `test(golden-master): cover every national calendar and five dioceses`.

### Task 2: The rank query

**Files:**

- Modify: `src/Models/Calendar/LiturgicalEventCollection.php`
- Test: `phpunit_tests/Models/Calendar/LiturgicalEventCollectionRankTest.php` (build collections the way
  `LiturgicalEventCollectionSetPropertyDerivationTest` does; `#[CoversClass(LiturgicalEventCollection::class)]`)

**Interfaces:**

- Produces:
  - `public function highestRankOn(DateTime $date): ?LitGrade` — the highest rank among the bags holding an entry on
    `$date`: `memorials` → `MEMORIAL`, `feasts` → `FEAST`, `feastsLord` → `FEAST_LORD`, `solemnities` →
    `HIGHER_SOLEMNITY` if that entry's grade is `HIGHER_SOLEMNITY`, else `SOLEMNITY`. `null` when no bag holds the date.
    Docblock: rank comes from bag membership, so it matches the composite `in…()` checks exactly; Sundays of Ordinary
    Time and Christmas Time rank as `FEAST_LORD`, Sundays of Advent, Lent and Easter as `HIGHER_SOLEMNITY`.
  - `public function hasRankAtLeast(DateTime $date, LitGrade $grade): bool` — `highestRankOn($date)` is not null and
    its value is `>=` `$grade->value`.

- [ ] **Step 1: Write the failing tests** (each adds events with `addLiturgicalEvent` and asserts):
  - `testEmptyDayHasNoRank`: nothing on the date → `highestRankOn` null; `hasRankAtLeast(…, MEMORIAL)` false.
  - `testOptionalMemorialHasNoRank`: a `MEMORIAL_OPT` only → null.
  - `testMemorialFeastAndFeastLordRanks`: one date each → `MEMORIAL`, `FEAST`, `FEAST_LORD`.
  - `testOrdinarySundayRanksAsFeastLord`: key `OrdSunday5`, grade `FEAST_LORD` → `FEAST_LORD`;
    `hasRankAtLeast(…, FEAST)` true, `(…, SOLEMNITY)` false.
  - `testSundayOfAdventOutranksSolemnity`: key `Advent2`, grade `HIGHER_SOLEMNITY` → `HIGHER_SOLEMNITY`; a
    `SOLEMNITY` on another date → `SOLEMNITY`.
  - `testTwoBagsOnOneDayGiveTheHighest`: a `MEMORIAL` and a `SOLEMNITY` on the same date → `SOLEMNITY`, whatever the
    order they were added in (assert both orders).
  - `testRegradedEventTakesItsNewRank`: add a `FEAST`, then `setProperty($key, 'grade', LitGrade::MEMORIAL)` →
    `MEMORIAL` (the collection moves a regraded event to its new grade's bag).
  - `testEquivalentToCompositeChecks`: on a fixture of the five kinds above, for every date assert
    `hasRankAtLeast(d, SOLEMNITY) === inSolemnities(d)`, `(d, FEAST) === inSolemnitiesOrFeasts(d)`,
    `(d, MEMORIAL) === inSolemnitiesFeastsOrMemorials(d)`,
    `(d, FEAST_LORD) === (inSolemnities(d) || inFeastsLord(d))`.
- [ ] **Step 2: Run** `vendor/bin/phpunit phpunit_tests/Models/Calendar/LiturgicalEventCollectionRankTest.php`.
  Expected: FAIL, undefined method `highestRankOn`.
- [ ] **Step 3: Implement** the two methods (the bag maps already expose `hasDate`/`getEventByDate`).
- [ ] **Step 4: Run** the test again. Expected: all pass.
- [ ] **Step 5: Commit** `feat(calendar): ask a day's rank instead of its bags`.

### Task 3: Move equivalent call sites onto the rank query

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (Roman paths only), `src/Models/Calendar/LiturgicalEventCollection.php`

**Interfaces:**

- Consumes: `hasRankAtLeast()` from Task 2.

- [ ] **Step 1: Replace, and only these equivalences:**

  - `inSolemnities(d)` → `hasRankAtLeast(d, SOLEMNITY)`; `notInSolemnities(d)` → its negation;
  - `inSolemnities(d) || inFeastsLord(d)` → `hasRankAtLeast(d, FEAST_LORD)`; `!inSolemnities(d) && !inFeastsLord(d)` →
    its negation;
  - `inSolemnitiesOrFeasts(d)` → `hasRankAtLeast(d, FEAST)`; `notInSolemnitiesOrFeasts(d)` → its negation;
  - `inSolemnitiesFeastsOrMemorials(d)` → `hasRankAtLeast(d, MEMORIAL)`; `notInSolemnitiesFeastsOrMemorials(d)` → its
    negation.

  Leave every single-bag check (`inFeastsLord`, `inFeasts`, `inMemorials`, `notInFeasts`, `notInFeastsLord`,
  `notInMemorials`, `inFeastsOrMemorials`) where it is: these ask about equal rank, which the rank query does not.
  Inside the collection, rewrite `inSolemnitiesOrFeasts`, `inSolemnitiesFeastsOrMemorials` and their negations as
  one-line delegations to `hasRankAtLeast`, and mark the four, plus `inSolemnities`/`notInSolemnities`,
  `@deprecated Use hasRankAtLeast()`. Keep them: the Ambrosian code and tests may call them.
- [ ] **Step 2: Golden master.** Run `vendor/bin/phpunit phpunit_tests/Handlers/CalendarGoldenMasterTest.php`.
  Expected: 28 pass. Any drift means a replacement was not equivalent: revert that call site.
- [ ] **Step 3: Full checks.** `composer test:quick`, `composer analyse`, `composer lint`. Expected: all green (record
  the test counts in the report).
- [ ] **Step 4: Commit** `refactor(calendar): use the rank query where it is equivalent`.

### Task 4: `removeLiturgicalEvent` forgets the Feast of the Lord too

**Files:**

- Modify: `src/Models/Calendar/LiturgicalEventCollection.php` (`removeLiturgicalEvent`)
- Test: `phpunit_tests/Models/Calendar/LiturgicalEventCollectionRankTest.php`

- [ ] **Step 1: Failing test** `testRemovedFeastLordLeavesNoRank`: add `OrdSunday5` (`FEAST_LORD`), remove it →
  `highestRankOn` null and `getFeastsLordKeys()` does not contain it.
- [ ] **Step 2: Run** it. Expected: FAIL.
- [ ] **Step 3: Implement**: also remove the key from `feastsLord` (and `solemnitiesLordBVM`) in
  `removeLiturgicalEvent`.
- [ ] **Step 4: Run** the new test, then the golden master. If any fixture drifts, revert this task's source change, drop
  the test, and record the drifting fixture labels for the PR body: the fix then moves to PR 2. Otherwise all pass.
- [ ] **Step 5: Commit** `fix(calendar): a removed celebration leaves the feasts of the Lord too` (or
  `test(calendar): …` if deferred).

### Task 5: Pull request

- [ ] **Step 1:** Push `refactor/feasts-lord-bag` and open a PR against `development`, title
  `Ask a day's rank instead of its bags (#1155 groundwork)`. Body: what changed, the equivalence table, the list of
  call sites deliberately left on single-bag checks (with line numbers) for PR 2, the golden master cases added, and
  "No calendar output changes: every fixture is byte-identical." End the body with
  `🤖 Generated with [Claude Code](https://claude.com/claude-code)`, a blank line, then
  `https://claude.ai/code/session_01MsFmrEgx7tnM5Ra7ZiGBRa`.
