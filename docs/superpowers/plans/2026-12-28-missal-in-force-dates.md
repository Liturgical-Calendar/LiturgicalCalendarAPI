# Missal editions in force from their decree's day Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apply each dated Missal edition's sanctorale, and the Italian edition names, from the day its decree puts it
in force, checked per celebration, instead of from 1 January (#1325).

**Architecture:** `RomanMissal` gains the in-force days, an end day for IT_1983, and two predicates. `CalendarHandler`
replaces its year gates with "the period overlaps this civil year" and skips each celebration whose own date is not in
force. `MissalEditionData` (#1307) already reads `getInUseFrom()`, so the names follow by data alone. `/missals` reports
the two days.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan level 10, phpcs.

**Spec:** `docs/superpowers/specs/2026-12-28-missal-in-force-dates-design.md`

## Global Constraints

- In-force days: `EDITIO_TYPICA_1970` 1970-01-01; `EDITIO_TYPICA_TERTIA_2002` 2000-06-22;
  `EDITIO_TYPICA_TERTIA_EMENDATA_2008` 2008-11-01; `USA_EDITION_2011` 2011-11-27; `ITALY_EDITION_1983` 1983-11-27,
  until 2000-06-22 (exclusive); `ITALY_EDITION_2020` 2021-04-04. Every other edition: 1 January of its `since_year`
  (and 1 January of its `until_year` as end, where it has one).
- Each day's docblock cites its decree as in the spec's table.
- `$yearLimits`, `year_limits` and `year_published` keep their values.
- Ambrosian editions, `decrees.json` gates and national-calendar `since_year` rows are untouched.
- The quick suite (`composer test:quick`) passes except the tests that need a server on port 8001; `composer analyse` and
  `composer lint` are clean. Never `--no-verify`.
- Golden masters may change only where a new day falls inside the fixture's span; every change is read before
  regenerating (`vendor/bin/phpunit --group golden-master-generate`).

## Review Focus

1. A celebration of a new edition whose date coincides with the in-force day itself (22 June 2000 has none, but the
   check must be `from <= date`): pinned by the `isInForceOn` boundary tests in Task 1.
2. A liturgical year whose Advent half lies after an in-force day while its civil year is before it (liturgical year
   2009 with the 2008 edition: Juan Diego 9 December 2008 must be present): Task 2.
3. A celebration both IT_1983 and the Latin 2002 edition carry (St Adalbert, 23 April; St Andrew Dũng-Lạc, 24 November)
   in the Italian year 2000: exactly one copy, from IT_1983 before 22 June and from 2002 from it: Task 3.
4. A transferred celebration (St Jane Frances to 12 August) in the year the 2002 edition starts: Task 2.
5. A diocese of Italy follows the nation's dates, not 1 January: Task 4 (`testDioceseOfItalyFollowsTheNation`, moved
   to 2021).

---

### Task 1: In-force days on `RomanMissal`

**Files:**

- Modify: `src/Enum/RomanMissal.php` (`$inUseFrom` near line 195, `getInUseFrom()` near line 344)
- Test: `phpunit_tests/Enum/RomanMissalTest.php`

**Interfaces:**

- Produces:
  - `RomanMissal::getInUseFrom(string $missal_id): \DateTimeImmutable` (unchanged signature, new data)
  - `RomanMissal::getInUseUntil(string $missal_id): ?\DateTimeImmutable` — exclusive end, midnight UTC
  - `RomanMissal::isInForceOn(string $missal_id, \DateTimeInterface $date): bool` — `from <= date && (until === null || date < until)`, comparing calendar days in UTC
  - `RomanMissal::isInForceDuringYear(string $missal_id, int $year): bool` — the period has at least one day in that civil year

- [ ] **Step 1: Write the failing tests** in `RomanMissalTest`:
  - `testInUseFromGivesEachDecreeDay`: data provider over the six editions and days of the Global Constraints, asserting
    `getInUseFrom($id)->format('Y-m-d')`.
  - `testInUseFromFallsBackToJanuaryFirst`: `NETHERLANDS_EDITION_1978` → `1979-01-01`.
  - `testInUseUntil`: `ITALY_EDITION_1983` → `2000-06-22`; `EDITIO_TYPICA_TERTIA_2002` → null.
  - `testIsInForceOnBoundaries`: `USA_EDITION_2011` false on 2011-11-26, true on 2011-11-27; `ITALY_EDITION_1983` true
    on 2000-06-21, false on 2000-06-22; `EDITIO_TYPICA_TERTIA_2002` false on 2000-06-21, true on 2000-06-22.
  - `testIsInForceDuringYear`: `EDITIO_TYPICA_TERTIA_2002` false for 1999, true for 2000; `ITALY_EDITION_1983` true for
    1983 and 2000, false for 1982 and 2001; `EDITIO_TYPICA_TERTIA_EMENDATA_2008` false 2007, true 2008.
- [ ] **Step 2: Run** `vendor/bin/phpunit phpunit_tests/Enum/RomanMissalTest.php` — Expected: FAIL (unknown methods,
      wrong days).
- [ ] **Step 3: Implement** the data and the three methods in `RomanMissal.php`. Rewrite the `$inUseFrom` docblock as the
      list of decrees (one line per edition), and add `$inUseUntil` for `ITALY_EDITION_1983` with the reason (the Latin 2002
      edition took its celebrations into the General Calendar). Fallback for an end: 1 January of `until_year`.
- [ ] **Step 4: Run** the test file, then `composer analyse` — Expected: PASS, no errors.
- [ ] **Step 5: Commit** `feat: in-force days for the Missal editions (#1325)`.

### Task 2: The Latin editions in force by day

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (the four `Year >= 2002|2008` gates near lines 6657-6690;
  `calculateMemorials()` near 3333; `addMissalMemorialMessage()` near 3301; `handleSaintJaneFrancesDeChantal()` near 4250)
- Test: `phpunit_tests/Handlers/CalendarMissalInForceTest.php` (new, `extends AbstractHandlerTestCase`, helpers as in
  `CalendarMissalEditionNamesTest`: `events()`, `nameIn()`, `dateOf()`, plus `has(array $events, string $key, int $year): bool`)

**Interfaces:**

- Consumes: `RomanMissal::isInForceOn()`, `isInForceDuringYear()`, `getInUseFrom()` (Task 1).

- [ ] **Step 1: Write the failing tests** (General Roman Calendar, `/calendar/{year}`, civil year unless stated):
  - `testThe2002AdditionsStartOnCorpusChristi2000`: in 2000, `StAdalbert` (23 April) absent, `StMaximilianKolbe`
    (14 August) present; in 1999 both absent; in 2001 `StAdalbert` present.
  - `testStJaneFrancesMovesInTheYearThe2002EditionStarts`: in 2000 `StJaneFrancesDeChantal` is on 2000-08-12; in 1999
    it is not on `1999-08-12` (12 December 1999 is a Sunday, so it is absent).
  - `testThe2008ReprintStartsOnTheFirstOfNovember2008`: in 2008 `StPioPietrelcina` (23 September) absent, `JuanDiego`
    (9 December) present.
  - `testLiturgicalYear2009HasTheAdventAdditionsOf2008`: `/calendar/2009?year_type=LITURGICAL` has `JuanDiego` on
    2008-12-09.
  - `testTheAddedMessageGivesTheDay`: in 2000, the message whose `event_keys` contain `StMaximilianKolbe` mentions the
    localized in-force day (English: `June 22, 2000`) and not `since the year 2002`.
- [ ] **Step 2: Run** `vendor/bin/phpunit phpunit_tests/Handlers/CalendarMissalInForceTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement.**
  - The four gates: `RomanMissal::isInForceDuringYear($missal, $this->CalendarParams->Year)`.
  - `calculateMemorials()`: after setting the date, `continue` when the missal is not `EDITIO_TYPICA_1970` and
    `!RomanMissal::isInForceOn($missal, $date)`; no message for a skipped row.
  - `setSinceYear()`: the year of `getInUseFrom($missal)`.
  - `handleSaintJaneFrancesDeChantal()`: return without moving or messaging when 12 August of the year is not in force
    for `EDITIO_TYPICA_TERTIA_2002`.
  - Messages, new msgids (exact English):
    - `addMissalMemorialMessage()`: `The %1$s '%2$s' has been added on %3$s since %4$s (%5$s), applicable to the year %6$d.`
      with `%4$s` = `localeDateFormatter->formatLocalizedDate(getInUseFrom($missal))`; give the method the missal.
    - St Jane Frances (three messages): replace `since the year 2002` with `since %4$s` in the first two and
      `since %6$s` in the third, the same localized day; keep the other placeholders as they are.
- [ ] **Step 4: Run** the new test file, then `composer test:quick > <workspace>/quick.log 2>&1; tail -30` — Expected:
      new tests PASS; failures only in the golden masters (Task 6), `CalendarMissalEditionNamesTest` and
      `MissalEditionDataTest` (Task 4) and the server-dependent tests.
- [ ] **Step 5: Commit** `feat: the Latin 2002 and 2008 editions apply from their decree's day (#1325)`.

### Task 3: National editions in force by day

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (`applyNationalMissals()` near 5974, `applyNationalMissalSanctorale()`)
- Test: `phpunit_tests/Handlers/CalendarMissalInForceTest.php`

**Interfaces:**

- Consumes: Task 1's predicates.

- [ ] **Step 1: Write the failing tests:**
  - `testUs2011EntersUseOnTheFirstSundayOfAdvent2011`: `/calendar/nation/US/2011` has no `StElizabethSeton`, no
    `MiguelPro`; `/calendar/nation/US/2012` has both.
  - `testItaly1983EntersUseOnTheFirstSundayOfAdvent1983`: `/calendar/nation/IT/1983` has no `StAndrewDungLac`;
    `/calendar/nation/IT/1984` has it, named with the "[ IT ] " prefix.
  - `testItalyIn2000TakesEachCelebrationFromOneEdition`: `/calendar/nation/IT/2000`: `StAdalbert` name starts with
    the "[ IT ] " prefix; `StAndrewDungLac` present and its name does not start with the "[ IT ] " prefix; each key appears once.
- [ ] **Step 2: Run** the test file — Expected: the three new tests FAIL.
- [ ] **Step 3: Implement:** `applyNationalMissals()` skips an edition when `!isInForceDuringYear()`;
      `applyNationalMissalSanctorale()` `continue`s, before the rank check and without a message, when the celebration's
      date is not `isInForceOn()`. Remove the `until_year` comment block it no longer needs.
- [ ] **Step 4: Run** the test file and `composer analyse` — Expected: PASS.
- [ ] **Step 5: Commit** `feat: national Missal editions apply from their decree's day (#1325)`.

### Task 4: Italian 2020 names from 4 April 2021

**Files:**

- Modify: `phpunit_tests/Handlers/CalendarMissalEditionNamesTest.php`, `phpunit_tests/Services/MissalEditions/MissalEditionDataTest.php`,
  docblocks of `src/Services/MissalEditions/MissalEditionData.php` and of `ITALY_EDITION_2020` in `RomanMissal.php`
- No production code change: the day comes from Task 1.

- [ ] **Step 1: Update the tests to the new day** (they fail on Task 1's data until updated):
  - `testItalyFromAdvent2020UsesTheCurrentName` → `testItalyFromEaster2021UsesTheCurrentName` on `/calendar/nation/IT/2022`.
  - Add `testItalyBeforeEaster2021KeepsThe1983Names`: IT 2021 `StsPaulMiki` (6 February) is the 1983 name.
  - `testThe2020CivilYearSwitchesOnTheFirstSundayOfAdvent` → `testThe2021CivilYearSwitchesAtEaster`: IT 2021,
    `StsPaulMiki` 1983 name, `StFrancisXavier` (3 December 2021) `San Francesco Saverio, presbitero`.
  - `testLiturgicalYear2021UsesTheCurrentNamesFromAdvent2020` → `testLiturgicalYear2021SwitchesAtEaster2021`:
    `StFrancisXavier` 2020 → `San Francesco Saverio, sacerdote`; `StsPaulMiki` 2021 → 1983 name.
  - `testLiturgicalYear2020…` unchanged; `testDioceseOfItalyFollowsTheNation` adds `/calendar/diocese/romamo_it/2021`
    → 1983 name for `StsPaulMiki`.
  - `MissalEditionDataTest`: every `2020-11-29` boundary becomes `2021-04-04`.
- [ ] **Step 2: Run** both test files — Expected: PASS (Task 1 already moved the day). If any still asserts the old day,
      fix the test, not the data.
- [ ] **Step 3: Update the docblocks** (`MissalEditionData` class docblock, `ITALY_EDITION_2020` in `$inUseFrom`).
- [ ] **Step 4: Commit** `test: the Italian 2020 names start at Easter 2021 (#1325)`.

### Task 5: `/missals` reports the in-force days

**Files:**

- Modify: `src/Models/MissalsPath/MissalMetadataMap.php` (near line 344), `jsondata/schemas/openapi.json` (the missal
  metadata schema), the JSON schema of the `/missals` response under `jsondata/schemas/` that defines `year_limits`
- Test: the existing `/missals` handler test file that asserts `year_limits` (find with
  `grep -rln year_limits phpunit_tests`)

**Interfaces:**

- Consumes: `getInUseFrom()`, `getInUseUntil()`. Roman editions only; Ambrosian entries do not get the fields.

- [ ] **Step 1: Write the failing test:** `/missals` entry `EDITIO_TYPICA_TERTIA_2002` has `in_force_from` `2000-06-22`
      and no `in_force_until`; `ITALY_EDITION_1983` has `in_force_from` `1983-11-27`, `in_force_until` `2000-06-22`;
      `year_limits` of both unchanged (`2002`; `1983`/`2002`).
- [ ] **Step 2: Run** it — Expected: FAIL.
- [ ] **Step 3: Implement** the two fields (`Y-m-d`), and describe them in both schemas (`format: date`, with the rule
      from the spec in the description). Run `composer lint:openapi`.
- [ ] **Step 4: Run** the test and the schema tests (`vendor/bin/phpunit --filter Schema`) — Expected: PASS.
- [ ] **Step 5: Commit** `feat: /missals gives each edition's in-force days (#1325)`.

### Task 6: Golden masters, changelog, PR

**Files:**

- Modify: `phpunit_tests/fixtures/golden-master/general-2001.json`, `nation-IT-2021-litur.json` (and any other the suite
  names), `CHANGELOG.md`

- [ ] **Step 1: Read the failing golden masters' diffs** before regenerating. Expected changes only:
  - `general-2001`: the 2002 additions appear (with their messages), St Jane Frances on 12 August.
  - `nation-IT-2021-litur`: 1983 names from Advent 2020 to Holy Saturday 2021.
    Any other change is a bug: go back to the task that caused it.
- [ ] **Step 2: Regenerate** with `vendor/bin/phpunit --group golden-master-generate`, then `composer test:quick`,
      `composer analyse`, `composer lint` — Expected: clean apart from the server-dependent tests.
- [ ] **Step 3: CHANGELOG** entry under the unreleased section: editions apply from their decree's day, with the days.
- [ ] **Step 4: Commit** `test: golden masters for the editions' in-force days (#1325)`, push, open the PR against
      `development` with `Closes #1325`, and file the Ambrosian follow-up issue.
