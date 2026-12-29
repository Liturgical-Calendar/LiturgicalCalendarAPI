# US Sacramentary editions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Two national editions, `US_1974` and `US_1985`, give US calendars of 1974–2011 the US proper of the
Sacramentaries in force in those years.

**Architecture:** Each edition is a `RomanMissal` id with in-force days and its own sanctorale folder, as `IT_1983` is.
`US.json` lists all three US editions, and the in-force machinery of #1325 keeps each row to its edition's days. A
sanctorale row gains an optional `until_year`.

**Tech Stack:** PHP 8.4, PHPUnit, JSON Schema.

**Spec:** `docs/superpowers/specs/2026-12-28-us-sacramentary-editions-design.md`

## Global Constraints

- `US_1974`: in force from `1974-02-04` until `1985-03-01` (exclusive); `year_limits` `since_year` 1974, `until_year` 1986;
  name `1974 Sacramentary issued by the NCCB`.
- `US_1985`: in force from `1985-03-01` until `2011-11-27` (exclusive); `year_limits` `since_year` 1985, `until_year`
  2012; name `1985 Sacramentary issued by the NCCB`.
- `US.json` `metadata.missals`: `["US_1974", "US_1985", "US_2011"]`.
- Rows reuse the `US_2011` keys, with the same month/day (`SanctoraleKeyIdentity`); `calendar` is `US`.
- Names: API English style, with each edition's printed status ("Blessed" where the book has it).
- `until_year` is exclusive, as in every layer.
- No lectionary folder for either edition.
- Never skip git hooks; `composer analyse` (PHPStan level 10) and `composer lint` stay clean.

## Review Focus

1. A year with two editions in force (1985, 2011): each celebration appears once, from the edition in force on its own
   day — covered by Task 3's 1985 test and Task 4's 2011 test.
2. Our Lady of Guadalupe 1999–2011, when both the Americas region and `US_1985` could add her: one celebration, the
   region's Feast — Task 3's 2000 test.
3. A year before the first edition (1973): no US proper row at all — Task 3.
4. A diocesan calendar of the US in a pre-2011 year inherits the edition rows — Task 4 adds a Boston 1990 check.
5. `/missals` lists the two editions with `in_force_from`/`in_force_until` — Task 2.

---

### Task 1: Sanctorale rows may end (`until_year`)

**Files:**

- Modify: `src/Models/PropriumDeSanctisEvent.php` (`appliesTo()`, `fromArray()`, the property docblock)
- Modify: `jsondata/schemas/PropriumDeSanctis.json` (property `until_year` beside `since_year`)
- Test: `phpunit_tests/Models/PropriumEventFromArrayTest.php`

**Interfaces:**

- Produces: `PropriumDeSanctisEvent::appliesTo(int $year): bool` is true when `$year >= since_year` (if set) and
  `$year < until_year` (if set); the schema accepts an integer `until_year`, `minimum` 1971.

- [ ] **Step 1: Write the failing test** `testAppliesToEndsBeforeUntilYear`: a row from `fromArray()` with
      `until_year` 1999 applies to 1998 and not to 1999; one with `since_year` 1985 and `until_year` 1999 does not apply
      to 1984.
- [ ] **Step 2: Run it.** `vendor/bin/phpunit phpunit_tests/Models/PropriumEventFromArrayTest.php` — Expected: FAIL.
- [ ] **Step 3: Implement** the property (`public readonly ?int` or as `since_year` is declared), its reading in
      `fromArray()`, and `appliesTo()`. Schema description: "The year from which the celebration is no longer kept
      (exclusive), for a row a later edition or another layer replaces. Optional."
- [ ] **Step 4: Run it.** Expected: PASS. Also `php scripts/lint-jsondata.php` — Expected: no errors.
- [ ] **Step 5: Commit** `feat: a sanctorale row may give an until_year`.

### Task 2: The two editions

**Files:**

- Modify: `src/Enum/RomanMissal.php` (constants `USA_EDITION_1974 = 'US_1974'`, `USA_EDITION_1985 = 'US_1985'`, and
  every table: `$values`, `$names`, `$jsonFiles`, `$i18nPath`, `$lectionaryPath` (`false`), `$yearLimits`,
  `$inUseFrom`, `$inUseUntil`, with the docblock lines citing the copyright pages and #1331)
- Create: `jsondata/sourcedata/rite/roman/missals/propriumdesanctis_US_1974/propriumdesanctis_US_1974.json`,
  `…/propriumdesanctis_US_1974/i18n/en_US.json`, and the same two for `US_1985`
- Modify: `jsondata/schemas/CommonDef.json` (`MissalID`, `MissalName`, `MissalFileName`, and the enum of constant
  names above `MissalID`), `jsondata/schemas/openapi.json` (the same enums wherever it repeats them)
- Modify: the tests that list every edition, as the suite shows them (`RomanMissalTest`, `MissalCatalogTest`,
  `MissalMetadataMapOrderTest`, `CheckableInventoryTest` and any other the run in Step 6 names)
- Test: `phpunit_tests/Enum/RomanMissalTest.php`, `phpunit_tests/Handlers/MissalsHandlerTest.php`

**Interfaces:**

- Consumes: Task 1's `until_year`.
- Produces: `RomanMissal::USA_EDITION_1974`, `RomanMissal::USA_EDITION_1985`.

Rows (`grade`: 3 Memorial, 2 optional memorial; `common` and `color` from the edition's Proper of Saints page, which
the implementer reads from the saved page images in `../docs/sources/us-sacramentary/`):

| Key                  | Month/day | `US_1974` name                         | `US_1985` name                              | Grade |
| -------------------- | --------- | -------------------------------------- | ------------------------------------------- | ----- |
| `StElizabethSeton`   | 1/4       | `Blessed Elizabeth Ann Seton`          | `Saint Elizabeth Ann Seton, Religious`      | 3     |
| `StJohnNeumann`      | 1/5       | `Blessed John Neumann, Bishop`         | `Saint John Neumann, Bishop`                | 3     |
| `StAndreBessette`    | 1/6       | —                                      | `Blessed André Bessette, Religious`         | 2     |
| `StIsidoreFarmer`    | 5/15      | `Saint Isidore`                        | `Saint Isidore`                             | 2     |
| `IndependenceDay`    | 7/4       | `Independence Day`                     | `Independence Day`                          | 2     |
| `KateriTekakwitha`   | 7/14      | —                                      | `Blessed Kateri Tekakwitha, Virgin`         | 3     |
| `StPeterClaver`      | 9/9       | `Saint Peter Claver, Priest`           | `Saint Peter Claver, Priest`                | 3     |
| `MarieDurocher`      | 10/6      | —                                      | `Blessed Marie Rose Durocher, Virgin`       | 2     |
| `StFrancesXCabrini`  | 11/13     | `Saint Frances Xavier Cabrini, Virgin` | `Saint Frances Xavier Cabrini, Virgin`      | 3     |
| `OurLadyOfGuadalupe` | 12/12     | `Our Lady of Guadalupe`                | `Our Lady of Guadalupe` (`until_year` 1999) | 3     |

Where a printed page contradicts a name's title (religious, bishop, virgin, priest) or its status, the page wins:
ledger a ruling.

- [ ] **Step 1: Write the failing tests.** In `RomanMissalTest`: `getInUseFrom('US_1974')` is 1974-02-04,
      `getInUseUntil('US_1974')` is 1985-03-01, `getInUseFrom('US_1985')` is 1985-03-01, `getInUseUntil('US_1985')` is
      2011-11-27; `isInForceOn('US_1974', 1985-02-28)` true and on 1985-03-01 false. In `MissalsHandlerTest`
      `testTheUsSacramentariesAreListedWithTheirInForceDays`: `/missals` has `US_1974` and `US_1985` with those
      `in_force_from`/`in_force_until` and `locales` `["en_US"]`.
- [ ] **Step 2: Run them.** Expected: FAIL (unknown ids).
- [ ] **Step 3: Implement** the constants, the tables and the four data files.
- [ ] **Step 4: Run them.** Expected: PASS.
- [ ] **Step 5: Lint the data.** `php scripts/lint-missals.php && php scripts/lint-jsondata.php` — Expected: clean.
- [ ] **Step 6: Run the quick suite** to a file in the workspace; update each test that lists every edition. Expected:
      only the `Tests\Routes\*` failures that need the port-8001 server.
- [ ] **Step 7: Commit** `feat: the 1974 and 1985 US Sacramentaries as editions (#1331)`.

### Task 3: US calendars use them

**Files:**

- Modify: `jsondata/sourcedata/rite/roman/calendars/nations/US/US.json` (`metadata.missals`)
- Test: `phpunit_tests/Handlers/CalendarUsSacramentaryTest.php` (new, in-process like
  `CalendarMissalInForceTest`, `year_type=CIVIL`, `Accept-Language: en-US`, path `['nation', 'US', '<year>']`)

**Interfaces:**

- Consumes: Task 2's editions.

- [ ] **Step 1: Write the failing tests** (names carry the `[ US ]` prefix, and its trailing space, that the national layer adds):
  - `testNoUsProperBeforeThe1974Edition`: 1973 has none of `StIsidoreFarmer`, `StPeterClaver`, `StFrancesXCabrini`.
  - `testThe1974EditionStartsOnFourthFebruary1974`: 1974 has no `StElizabethSeton`, and `StIsidoreFarmer` named
    `[ US ] Saint Isidore`; 1975 has `StElizabethSeton` named `[ US ] Blessed Elizabeth Ann Seton`.
  - `testThe1985EditionTakesOverOnFirstMarch1985`: in 1985 `StElizabethSeton` is `[ US ] Blessed Elizabeth Ann Seton`
    (4 January, the 1974 edition); 1984 has no `KateriTekakwitha`; 1986 has `KateriTekakwitha` on 1986-07-14
    (14 July 1985 is a Sunday) and names Seton `[ US ] Saint Elizabeth Ann Seton, Religious`.
  - `testOurLadyOfGuadalupeIsAUsMemorialUntilTheAmericasFeast`: 1998 has one `OurLadyOfGuadalupe`, on 1998-12-12,
    below grade 4 (a national memorial in Advent may be reduced); 2000 has one, grade 4.
  - `testIndependenceDaySharesFourthJulyWithStElizabethOfPortugal`: 1990 has `IndependenceDay` and
    `StElizabethPortugal`, both on 1990-07-04.
- [ ] **Step 2: Run it.** `vendor/bin/phpunit phpunit_tests/Handlers/CalendarUsSacramentaryTest.php` — Expected: FAIL
      (no US rows before 2011).
- [ ] **Step 3: Implement:** `metadata.missals` becomes `["US_1974", "US_1985", "US_2011"]`.
- [ ] **Step 4: Run it.** Expected: PASS.
- [ ] **Step 5: Commit** `feat: US calendars of 1974–2011 take the Sacramentaries' proper (#1331)`.

### Task 4: The 2011 moves start in 2012

**Files:**

- Modify: `jsondata/sourcedata/rite/roman/calendars/nations/US/US.json` (`moveEvent` rows `StPaulCross` and
  `StCamillusDeLellis`: `since_year` 1970 → 2012)
- Test: `phpunit_tests/Handlers/CalendarUsSacramentaryTest.php`

- [ ] **Step 1: Write the failing tests:**
  - `testStPaulOfTheCrossMovesToTwentiethOctoberFrom2012`: 2010 has `StPaulCross` on 2010-10-19; 2012 on
    2012-10-20.
  - `testStCamillusMovesToEighteenthJulyFrom2012`: 1980 has `StCamillusDeLellis` on 1980-07-14; 2012 on 2012-07-18.
  - `testABostonCalendarOf1990HasTheUsProper`: `['diocese', 'boston_us', '1990']` has `StFrancesXCabrini` on
    1990-11-13.
- [ ] **Step 2: Run them.** Expected: FAIL on the 2010 and 1980 dates.
- [ ] **Step 3: Implement** the two `since_year` changes.
- [ ] **Step 4: Run them.** Expected: PASS. Then `php scripts/lint-diocesan-duplicates.php` — Expected: OK.
- [ ] **Step 5: Commit** `fix: the US moves of St Paul of the Cross and St Camillus start in 2012`.

### Task 5: Golden masters, docs, changelog

**Files:**

- Modify: `phpunit_tests/fixtures/golden-master/*` (regenerated), `docs/missal-editions.md`, `CHANGELOG.md`

- [ ] **Step 1: Regenerate** with `vendor/bin/phpunit --group golden-master-generate`; read every diff. Expected: none,
      or only US years before 2012.
- [ ] **Step 2: Docs.** `docs/missal-editions.md` gets the two editions (in-force days, sources, the Guadalupe
      `until_year`); `CHANGELOG.md` an entry naming #1331, the editions, the row `until_year` and the two moves.
- [ ] **Step 3: Checks.** `composer analyse`, `composer lint`, `composer lint:md`, the quick suite. Expected: clean,
      and only the `Tests\Routes\*` failures.
- [ ] **Step 4: Commit** `docs: the US Sacramentary editions`.
