# US Calendar Before 2011 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the US calendar for 1970–2011 from the General Roman Calendar plus the decrees in force, with names that
follow history, and inscribe St Pio of Pietrelcina in the General Roman Calendar from 2002.

**Architecture:** Every US decree becomes rows of `US.json`, with `since_year`/`until_year` windows and a `decree`
object. A row may name its celebration under a key of its own (`name_key`), now on `createNew` and `setProperty` name
rows as well as on `makePatron`. St Pio is one `createNew` item in `decrees.json`.

**Tech Stack:** PHP 8.4, PHPUnit, JSON Schema (`jsondata/schemas`), JSON source data.

**Spec:** `docs/superpowers/specs/2026-12-29-us-calendar-decrees-design.md`

## Global Constraints

- Work in `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-us-decrees`, on branch `feat/us-calendar-decrees`.
  The PR targets `development`.
- Handler tests need `JWT_SECRET`: run them as `set -a; . ./.env.local; set +a; vendor/bin/phpunit …`.
- The `composer test:quick` baseline is 143 failures, all in `Tests\Routes\*`, which need a server on port 8001. Any
  failure outside that set is new.
- `since_year` is inclusive and `until_year` exclusive: "1989–2011" means `since_year` 1989, `until_year` 2012.
- New US names go in `jsondata/sourcedata/rite/roman/calendars/nations/US/i18n/en_US.json` with the prefix `[ USA ]` and
  a space, like the file's existing names. This file is edited in the repo; never edit `.po` or `.mo` files.
- A `name_key` matches the `EventKey` pattern,
  `^([a-z]+_[a-z]+_)?[A-Z][a-zA-Z0-9]+(?:[A-Z][a-zA-Z0-9]+)*(?:_\d+)?(?:_vigil)?$`. Use `<event_key>_<first year>`, as
  in `StCatherineSiena_1970` in `IT.json`.
- A row's `decree` object takes `authority` ("dicastery" for all of these), `protocol` without "Prot." or "Prot. N.",
  `date` (YYYY-MM-DD), `url` (https, the register entry's `source.url` unless stated otherwise) and `register_id` when
  the act is in `docs/decrees/notitiae-register.json`.
- Each register id a row cites needs a decision in `docs/decrees/notitiae-review.json`:

  ```json
  {"act": "<first words of the register entry's excerpt>", "calendar": "US", "status": "applied", "applied_in": "jsondata/sourcedata/rite/roman/calendars/nations/US/US.json", "note": "from <year>"}
  ```

  This is checked by `phpunit_tests/Docs/RowCitationsTest.php`. St Pio's decision has `"calendar": "general"` and
  `applied_in` `jsondata/sourcedata/rite/roman/decrees/decrees.json`.

- Every `reason` is one sentence that cites the decree, or says why no decree is cited.
- Commits end with the session trailer, and `--no-verify` is never used:

  ```text
  Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>
  Claude-Session: https://claude.ai/code/session_01MsFmrFCuw1MPipD5D8xVKU
  ```

## Review Focus

1. **The same `event_key` in two `createNew` rows of one file:** PrayerUnborn in 2003–2011 and from 2012, and
   JuniperoSerra in 1989 and 1990–2011. The rows' windows don't overlap, so the calendar must show the celebration once
   and no lint may refuse the file. This is pinned in Task 4 and Task 6.
2. **A national rename row over an edition's row:** the Seton, Neumann and Bessette renames override names the editions
   give. The edition's name must come back once the rename ends (Seton in 1986). This is pinned in Task 3.
3. **The year an edition takes effect:** in 1974, 1985 and 2011 a decree row and an edition row exist for the same
   celebration. The celebration must appear once, with the right name. This is pinned in Task 7.
4. **A decree celebration in Lent or on a Sunday:** Damien on 15 April 2000 falls on a Lenten Saturday, and Seton on 4
   January 1972 falls on a weekday of Christmas time. The engine's usual reduction applies and nothing crashes. This is
   pinned in Task 5.
5. **`GET /data/nation/US` and the write path:** a `name_key` on `createNew` and `setProperty` must come back on read,
   be named by its own key, and survive a write. This is pinned in Task 1.

---

### Task 1: `name_key` on national `createNew` and `setProperty` name rows

**Files:**

- Modify: `src/Models/RegionalData/NationalData/LitCalItemCreateNewFixed.php`, `LitCalItemCreateNewMobile.php`,
  `LitCalItemSetPropertyName.php` (same folder)
- Modify: `src/Models/RegionalData/NationalData/NationalData.php` (`nameKeyOf()`, ~line 156)
- Modify: `jsondata/schemas/NationalCalendar.json` (`LitCalCreateNewFixed`, `LitCalCreateNewMobile`,
  `LitCalSetPropertyName`: add `name_key` exactly as `LitCalMakePatron` has it, ~line 426)
- Test: `phpunit_tests/Models/RegionalData/NationalDataNameKeyTest.php` (new),
  `phpunit_tests/Handlers/RegionalDataHandlerTest.php`

**Interfaces:**

- Produces: `public readonly ?string $name_key` and `public function nameKey(): string` (returns
  `name_key ?? event_key`) on the three classes, the same as `LitCalItemMakePatron`. `fromArray`/`fromObject` accept an
  optional string `name_key` and throw `\ValueError` with the message "`name_key` must be a string" on any other type.
  `NationalData::nameKeyOf()` returns `nameKey()` for all four classes.

- [ ] **Step 1: Write the failing tests** in `NationalDataNameKeyTest`, modelled on
      `phpunit_tests/Models/RegionalData/LitCalItemMakePatronTest.php`. Each one builds a `NationalData` from an array
      with one US-style row and calls `setNames()`:
  - `testCreateNewFixedTakesItsNameFromItsNameKey`: a fixed `createNew` row
    `{event_key: "PrayerUnborn", name_key: "PrayerUnborn_2003", day: 22, month: 1, grade: 2, color: ["purple"], common: []}`,
    names `['PrayerUnborn' => 'A', 'PrayerUnborn_2003' => 'B']`, so the row's name is `'B'`.
  - `testCreateNewMobileTakesItsNameFromItsNameKey`: the same check for a `strtotime` row.
  - `testSetPropertyNameTakesItsNameFromItsNameKey`:
    `{event_key: "StKatharineDrexel", name_key: "StKatharineDrexel_2001", name: "x"}` with property `name`, so the row's
    name comes from `StKatharineDrexel_2001`.
  - `testWithoutNameKeyTheEventKeyNamesTheRow`: today's behaviour.
  - `testAMissingNameKeyEntryFails`: `setNames()` throws `\ValueError` with a message containing
    `StKatharineDrexel_2001`.
  - `testANonStringNameKeyIsRefused`: `name_key: 5` throws `\ValueError`.
  - `testTheI18nCheckLooksForTheNameKey`: building `NationalData` with `i18n` that lacks the `name_key` entry throws
    "translation for event key StKatharineDrexel_2001 not found in locale en_US".
- [ ] **Step 2: Add `testGetNationalDataNamesACreateNewRowByItsNameKey` to `RegionalDataHandlerTest`**, alongside its
      existing makePatron `name_key` test: `GET /data/nation/{fixture}` returns the row's `name` from its `name_key` and
      keeps `name_key` in the body. The read path is already generic (`RegionalDataHandler.php:300`), so this test
      passes now and guards it.
- [ ] **Step 3: Run the tests and watch them fail**

  Run:
  `set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Models/RegionalData/NationalDataNameKeyTest.php`
  Expected: FAIL. The rows are named by `event_key`, and the type checks do not exist.

- [ ] **Step 4: Implement** the `name_key` property, the `nameKey()` method and the type checks in the three classes,
      make `nameKeyOf()` call `nameKey()` for all four classes, and add `name_key` to the three schema definitions.
      Check whether the class's JSON serialisation (used by the `/data` write path) emits `name_key` when it is set. If
      it doesn't, make it, as `LitCalItemMakePatron` does.
- [ ] **Step 5: Add the write round trip** to `RegionalDataHandlerTest`: a `PUT` or `PATCH` of a national calendar whose
      `createNew` row has a `name_key` stores the key. Use the test file's existing write fixture.
- [ ] **Step 6: Run the tests and the static checks**

  Run:
  `set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Models/RegionalData phpunit_tests/Handlers/RegionalDataHandlerTest.php && composer analyse && composer lint:openapi`
  Expected: PASS, and PHPStan reports no errors.

- [ ] **Step 7: Commit** with the message
      `feat(data): a national createNew or setProperty name row may take a name_key (#1331)`.

### Task 2: St Pio inscribed in the General Roman Calendar from 2002

**Files:**

- Modify: `jsondata/sourcedata/rite/roman/decrees/decrees.json`, `decrees/i18n/*.json` (14 locales)
- Modify: `decrees/lectionary/*.json`, only if Step 1's readings assertion fails
- Modify: `docs/decrees/notitiae-register.json` (entry `N2002-887-02-L`: `api.status` "applied", `applied_in`
  "jsondata/sourcedata/rite/roman/decrees/decrees.json", `note` "from 2002 until the 2008 edition") and
  `docs/decrees/notitiae-review.json`
- Modify: `phpunit_tests/Handlers/CalendarMissalInForceTest.php` (`testThe2008ReprintStartsOnTheFirstOfNovember2008`)
- Test: `phpunit_tests/Handlers/CalendarStPioDecreeTest.php` (new)

- [ ] **Step 1: Write the failing tests** in `CalendarStPioDecreeTest`, using the helpers of
      `CalendarMissalInForceTest`:
  - `testStPioIsAbsentIn2001`
  - `testStPioIsAMemorialOn23September2002`: date `2002-09-23`, grade 3.
  - `testStPioIsInThe2008CalendarOnce`: one occurrence on 23 September 2008.
  - `testStPioIsInThe2009CalendarOnce`: one occurrence, from the 2008 edition.
  - `testTheUsCalendarOf2005HasStPioOnce`
  - `testTheDecreedStPioHasReadings`: the 2005 event's readings are not empty.

  In `CalendarMissalInForceTest::testThe2008ReprintStartsOnTheFirstOfNovember2008`, replace the St Pio assertion with St
  Pio present once in 2008, and keep the Juan Diego assertion.

- [ ] **Step 2: Run the tests and watch them fail**

  Run: `set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Handlers/CalendarStPioDecreeTest.php` Expected:
  FAIL. St Pio is absent before 2009.

- [ ] **Step 3: Add the decree item** `StPioPietrelcina_Create`, modelled on `StsLawrenceRuiz_Create`:
  - `decree_date` "2002-06-26", `decree_protocol` "Prot. N. 887/02/L";
  - a description saying that John Paul II inscribed St Pius of Pietrelcina, priest, in the General Roman Calendar as an
    obligatory memorial on 23 September;
  - `liturgical_event`

    ```json
    {event_key: "StPioPietrelcina", grade: 3, month: 9, day: 23, common: ["Pastors:For One Pastor", "Holy Men and Women:For Religious"], calendar: "GENERAL ROMAN", color: ["white"], type: "fixed"}
    ```

  - `metadata`
    `{action: "createNew", since_year: 2002, until_year: 2009, url: "https://www.cultodivino.va/content/dam/cultodivino/rivista-notitiae/2000/notitiae-38-(2002)/Notitiae-435-2002.pdf"}`.

  Copy each locale's `StPioPietrelcina` name from `missals/propriumdesanctis_2008/i18n/<locale>.json` into
  `decrees/i18n/<locale>.json`. If the readings test fails, copy the readings from `lectionary/sanctorum/<locale>.json`
  into `decrees/lectionary/<locale>.json` for the locales that file set has. Update the register and review files as
  listed under Files.

- [ ] **Step 4: Run the tests and watch them pass**

  Run:
  `set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Handlers/CalendarStPioDecreeTest.php phpunit_tests/Handlers/CalendarMissalInForceTest.php phpunit_tests/Docs`
  Expected: PASS.

- [ ] **Step 5: Commit** with the message
      `feat(decrees): St Pio of Pietrelcina in the General Roman Calendar from 2002 (#1331)`.

### Task 3: US rows of 1971 and 1982, Guadalupe as a feast, and the Seton and Neumann names

**Files:**

- Create: `phpunit_tests/Handlers/UsCalendarHelpers.php`: a trait holding the private helpers that are now in
  `CalendarUsSacramentaryTest`: `us()`, `nameOf()`, `body()`, `litcal()`, `occurrences()`, `has()` and `dateOf()`. Make
  `CalendarUsSacramentaryTest` use the trait.
- Create: `phpunit_tests/Handlers/CalendarUsDecreesTest.php`, which uses the trait, with `setUp` and `tearDown` like
  `CalendarUsSacramentaryTest`.
- Modify: `jsondata/sourcedata/rite/roman/calendars/nations/US/US.json`, `US/i18n/en_US.json`,
  `docs/decrees/notitiae-review.json`
- Modify: `phpunit_tests/Handlers/CalendarUsSacramentaryTest.php` (two assertions change on purpose, named in Step 1)

- [ ] **Step 1: Write the failing tests** in `CalendarUsDecreesTest`:
  - `testThe1971CalendarIsNotInForceIn1971`: in 1971 there is no StElizabethSeton, StJohnNeumann, StIsidoreFarmer on 15
    May, StPeterClaver, StFrancesXCabrini or OurLadyOfGuadalupe.
  - `testThe1971CalendarIsInForceIn1972`:
    - StJohnNeumann on 1972-01-05;
    - StIsidoreFarmer on 1972-05-15, grade 2;
    - StPeterClaver on 1972-09-09, grade 3;
    - StFrancesXCabrini on 1972-11-13, grade 3;
    - OurLadyOfGuadalupe on 1972-12-12;
    - StElizabethSeton named `[ USA ] Blessed Elizabeth Ann Seton`;
    - no IndependenceDay.
  - `testSetonIsOn4January1974BeforeThe1974Edition`: present on 1974-01-04, once.
  - `testSetonIsSaintFrom1976`: 1975 `[ US ] Blessed Elizabeth Ann Seton`, 1976
    `[ USA ] Saint Elizabeth Ann Seton, Religious`, 1986 `[ US ] Saint Elizabeth Ann Seton, Religious`.
  - `testNeumannIsSaintFrom1978`: 1977 `[ US ] Blessed John Neumann, Bishop`, 1978 `[ USA ] Saint John Neumann, Bishop`.
  - `testThe1982DecreeIsInForceFrom1983`:
    - 1982 has no KateriTekakwitha, MarieDurocher or StAndreBessette;
    - in 1983, KateriTekakwitha is on 07-14 with grade 3 and the name `[ USA ] Blessed Kateri Tekakwitha, Virgin`;
    - in 1983, MarieDurocher is on 10-06 with grade 2;
    - in 1983, StAndreBessette is on 01-06 with grade 2. 6 January 1983 is a Thursday, so check against Epiphany, which
      the US keeps on a Sunday.
  - `testBessetteIsOn6January1985BeforeThe1985Edition`: once.
  - `testGuadalupeIsAFeastFrom1988`: 1987 grade 3, 1988 and 1998 grade 4.
  - `testBrebeufIsAUsMemorialFrom1972`: 1971 grade 2, 1972 grade 3.

  In `CalendarUsSacramentaryTest`, `testThe1985EditionTakesOverOnFirstMarch1985` now expects 1985 Seton to be
  `[ USA ] Saint Elizabeth Ann Seton, Religious`. `testOurLadyOfGuadalupeIsAUsMemorialUntilTheAmericasFeast` expects
  grade 4 in 1998; rename it `testOurLadyOfGuadalupeIsAUsFeastFrom1988`.

- [ ] **Step 2: Run the tests and watch them fail**

  Run: `set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Handlers/CalendarUsDecreesTest.php` Expected:
  FAIL.

- [ ] **Step 3: Add the rows** in decree order, with the values from the spec's sections "1971 calendar", "1982 decree"
      and "Guadalupe", and "Canonizations":
  - six `createNew` rows for 1972–1974 (`until_year` 1975), with decree
    `{protocol "2153/71", date "1971-12-28", register_id "N1971-2153-71"}`;
  - the StsJeanBrebeuf grade row: `since_year` 1972, and its reason now cites 2153/71;
  - three `createNew` rows for 1983–1985 (`until_year` 1986), with decree
    `{protocol "CD 1208/82", date "1982-12-29", register_id "N1982-CD-1208-82"}`;
  - `setProperty` grade 4 on OurLadyOfGuadalupe for 1988–1998 (`until_year` 1999), with decree
    `{protocol "1341/87", date "1988-01-08", register_id "N1988-1341-87"}`;
  - `setProperty` name StElizabethSeton with `name_key` `StElizabethSeton_1976` for 1976–1985, and StJohnNeumann with
    `name_key` `StJohnNeumann_1978` for 1978–1985. Each reason gives the canonization date.

  Copy each row's `common` and `color` from the edition that later prints it (`propriumdesanctis_US_1974`, then
  `US_1985`). Add the names to `en_US.json`: the editions' English names with the `[ USA ]` prefix, plus
  `StElizabethSeton_1976` and `StJohnNeumann_1978`. Add review decisions for the three register ids.

- [ ] **Step 4: Run the tests and watch them pass**

  Run:

  ```bash
  set -a; . ./.env.local; set +a; vendor/bin/phpunit phpunit_tests/Handlers/CalendarUsDecreesTest.php phpunit_tests/Handlers/CalendarUsSacramentaryTest.php phpunit_tests/Docs && composer lint:jsondata && composer lint:missals && composer lint:diocesan-duplicates
  ```

  Expected: PASS, and every lint is clean.

- [ ] **Step 5: Commit** with the message
      `feat(us): the 1971 calendar, the 1982 decree and Guadalupe's feast in the US calendar (#1331)`.

### Task 4: The 1989 decrees: Drexel, Duchesne, Serra and Chantal

**Files:** `US.json`, `en_US.json`, `notitiae-review.json`, `CalendarUsDecreesTest.php`

- [ ] **Step 1: Write the failing tests**:
  - `testThe1989DecreeIsInForceFrom1989`:
    - StKatharineDrexel on 1989-03-03, grade 2, `[ USA ] Blessed Katharine Drexel, Virgin`;
    - StRoseDuchesne on 1989-11-18;
    - StJaneFrancesDeChantal on 1989-08-18.
  - `testSerraOn28August1989GivesWayToStAugustine`: no JuniperoSerra on 1989-08-28, and StAugustineHippo is there.
  - `testSerraIsOn1JulyFrom1990`: 1990-07-01 if that day is not a Sunday. Otherwise use 1991-07-01, and assert one
    occurrence.
  - `testDrexelIsSaintFrom2001`: 2000 Blessed, 2001 `[ USA ] Saint Katharine Drexel, Virgin`.
  - `testChantalStaysOn18AugustIn2004`: on 2004-08-18 and not on 2004-08-12.
  - `testChantalIsOn12AugustIn2011`: on 2011-08-12.
- [ ] **Step 2: Run the tests and watch them fail.** Expected: FAIL.
- [ ] **Step 3: Add the rows** from the spec's sections "1989 decree" and "Serra to 1 July":
  - with decree `{protocol "1607/88", date "1989-01-20", register_id "N1989-1607-88"}`:
    - `createNew` StKatharineDrexel 3/3 for 1989–2011;
    - `setProperty` name StKatharineDrexel with `name_key` `StKatharineDrexel_2001` for 2001–2011;
    - `createNew` StRoseDuchesne 11/18 for 1989–2011;
    - `createNew` JuniperoSerra 8/28 for 1989 only (`until_year` 1990);
    - `moveEvent` StJaneFrancesDeChantal to 8/18 for 1989–2010 (`until_year` 2011, decree, no `missal`, `makes_room_for`
      "OurLadyOfGuadalupe");
  - `createNew` JuniperoSerra 7/1 for 1990–2011, with decree
    `{protocol "1609/88", date "1989-12-09", register_id "N1989-1609-88"}`.

  All are grade 2. A `moveEvent` finds its celebration by key, so the Chantal row works from 12 December before 2000 and
  from 12 August from 2000 on. If `testChantalStaysOn18AugustIn2004` shows otherwise, split the row at 2000 and record a
  ruling.

- [ ] **Step 4: Run the Task 3 command.** Expected: PASS, and every lint is clean.
- [ ] **Step 5: Commit** with the message `feat(us): the 1989 decrees in the US calendar (#1331)`.

### Task 5: Pro, Juan Diego, Paul of the Cross, Damien, Bessette and Camillus

**Files:** `US.json`, `en_US.json`, `notitiae-review.json`, `CalendarUsDecreesTest.php`,
`CalendarUsSacramentaryTest.php` (two tests change on purpose)

- [ ] **Step 1: Write the failing tests**:
  - `testThe1990DecreeIsInForceFrom1991`:
    - MiguelPro on 1991-11-23, `[ USA ] Blessed Miguel Agustín Pro, Priest and Martyr`;
    - JuanDiego on 1991-12-09, `[ USA ] Blessed Juan Diego`;
    - StPaulCross on 1991-10-20;
    - 1990 has none of the three, and StPaulCross is not on 1990-10-20.
  - `testJuanDiegoIsSaintFrom2002`: 2002 `[ USA ] Saint Juan Diego Cuauhtlatoatzin`.
  - `testJuanDiegoComesFromTheGeneralCalendarIn2008`: one occurrence, named `Saint Juan Diego Cuauhtlatoatzin`.
  - `testDamienIsOn15AprilIn2000`: present on 2000-04-15. It's a Lenten Saturday, so assert the date only.
  - `testDamienIsOn10MayFrom2001`: 2001-05-10, Blessed. 2010 `[ USA ] Saint Damien de Veuster, Priest`.
  - `testBessetteIsSaintIn2011`: 2010 `[ US ] Blessed André Bessette, Religious`, 2011
    `[ USA ] Saint André Bessette, Religious`.
  - `testCamillusMovesTo18JulyIn2011`: 2010 has no StCamillusDeLellis on 07-18, and KateriTekakwitha is on 2010-07-14.
    2011 has StCamillusDeLellis on 2011-07-18.

  In `CalendarUsSacramentaryTest`:
  - rename `testStPaulOfTheCrossMovesToTwentiethOctoberFrom2012` to `…From1991`, and assert 1990 absent and 1991-10-20;
  - rename `testStCamillusMovesToEighteenthJulyFrom2012` to `…From2011`, keep the 1980 assertion and assert 2011-07-18.

- [ ] **Step 2: Run the tests and watch them fail.** Expected: FAIL.
- [ ] **Step 3: Add and change the rows** from the spec's sections "1990 decree", "Damien", "St Camillus" and
      "Canonizations":
  - with decree `{protocol "CD 885/90", date "1990-12-20", register_id "N1990-CD-885-90"}`:
    - `createNew` MiguelPro 11/23 for 1991–2011;
    - `createNew` JuanDiego 12/9 for 1991–2007 (`until_year` 2008);
    - the StPaulCross `moveEvent` gets `since_year` 1991 and the decree in place of `missal`;
  - `setProperty` name JuanDiego with `name_key` `JuanDiego_2002` for 2002–2007;
  - Damien:
    - `createNew` StDamienVeuster 4/15 for 2000 only. Its decree is
      `{date "1999-12-20", url "https://hawaiicatholicherald.com/2013/04/26/st-damiens-feast-day-not-the-customary-date-of-death/"}`,
      with no protocol, and the reason says the protocol is unknown;
    - `createNew` StDamienVeuster 5/10 for 2001–2011, with decree
      `{protocol "2741/99/L", date "2001-04-24", register_id "N2001-2741-99-L"}`;
    - `setProperty` name StDamienVeuster with `name_key` `StDamienVeuster_2010` for 2010–2011;
  - `setProperty` name StAndreBessette with `name_key` `StAndreBessette_2011` for 2011 only;
  - the StCamillusDeLellis `moveEvent` gets `since_year` 2011 and `url` `"https://www.usccb.org/resources/2011cal.pdf"`,
    keeps `missal` US_2011, and its reason says the move is first shown by the 2011 USCCB calendar and no decree was
    found.

  The `createNew` rows are grade 2.

- [ ] **Step 4: Run the Task 3 command.** Expected: PASS, and every lint is clean.
- [ ] **Step 5: Commit** with the message
      `feat(us): the 1990 decree, St Damien and the 2011 renames in the US calendar (#1331)`.

### Task 6: The day of penance, St Vincent and Thanksgiving

**Files:** `US.json`, `en_US.json`, `CalendarUsDecreesTest.php`

- [ ] **Step 1: Write the failing tests**:
  - `testThereIsNoDayOfPenanceIn2002`: no PrayerUnborn in 2002.
  - `testTheDayOfPenanceAndStVincentShare22JanuaryIn2003`: in 2003 (22 January is a Wednesday), both PrayerUnborn and
    StVincentDeacon are on 2003-01-22, each grade 2. PrayerUnborn is named
    `[ USA ] Day of penance for violations to the dignity of the human person committed through acts of abortion`, with
    color violet (`purple` in the data).
  - `testTheDayOfPenanceMovesFromASundayIn2006`: 22 January 2006 is a Sunday, so it is on 2006-01-23.
  - `testIn2011StVincentIsStillOn22January`: both are on 2011-01-22, and there is one PrayerUnborn.
  - `testFrom2012TheDayOfPrayerHasItsCurrentName`: 2012 PrayerUnborn
    `[ USA ] Day of Prayer for the Legal Protection of Unborn Children`, and StVincentDeacon on 2012-01-23.
  - `testThanksgivingCitesItsDecree`: the 1970 calendar has ThanksgivingDay, and the row's `decree.date` is
    "1969-06-01". Read `US.json` directly for the second check.
- [ ] **Step 2: Run the tests and watch them fail.** Expected: FAIL.
- [ ] **Step 3: Add and change the rows** from the spec's sections "Day of Prayer", "St Vincent" and "Rows that stay":
  - `createNew` PrayerUnborn with `name_key` `PrayerUnborn_2003`, 1/22, grade 2, `grade_display` "Day of Penance", color
    `["purple"]`, common `["For the Preservation of Peace and Justice"]`, the existing row's Sunday rule, for 2003–2011
    (`until_year` 2012). Its decree is
    `{protocol "1381/01/L", date "2002-04-17", url "https://archive.ccwatershed.org/media/pdfs/12/03/06/10-13-20_0.pdf"}`,
    and the title is the builder's to settle from GIRM no. 373.
  - The existing PrayerUnborn row gets `since_year` 2012 and decree
    `{protocol "578/10/L", date "2010-07-24", url "https://www.usccb.org/upload/divine-worship-newsletter-aug-sept-2010.pdf"}`.
  - The StVincentDeacon `moveEvent` gets `since_year` 2012.
  - ThanksgivingDay gets decree `{date "1969-06-01"}`, and its reason cites the confirmation of its trial Mass in Canon
    Law Digest 7 and says no URL was found.

  If `RowDecree` requires a url or a protocol, record a ruling and give the reason instead.

- [ ] **Step 4: Run the Task 3 command**, adding `phpunit_tests/Handlers --filter 'StVincent|PrayerUnborn'`. Expected:
      PASS, including `testStVincentIsSuppressedBesideTheTransferredDayOfPrayer`.
- [ ] **Step 5: Commit** with the message `feat(us): the day of penance of 2003–2011 in the US calendar (#1331)`.

### Task 7: Edition years, golden masters and the whole suite

**Files:** `CalendarUsDecreesTest.php`, `phpunit_tests/fixtures/golden-master/*.json` (regenerated)

- [ ] **Step 1: Add `testNoCelebrationIsDoubledInTheYearsAnEditionTakesEffect`.** For 1974, 1985 and 2011, every
      `event_key` of `US.json` and of the three US editions appears at most once in the US calendar.
- [ ] **Step 2: Run it.** Expected: PASS. A failure is a real bug in the rows or the engine: debug it before going on.
- [ ] **Step 3: Regenerate the golden masters**

  Run:
  `set -a; . ./.env.local; set +a; vendor/bin/phpunit --group golden-master-generate && git status --short phpunit_tests/fixtures`
  Expected: only `general-2005.json` changes (St Pio added). The US masters (2023, 2025) and Boston 2025 stay the same.
  Any other change must be explained in the commit message, or fixed.

- [ ] **Step 4: Run the whole suite**

  Run:

  ```bash
  set -a; . ./.env.local; set +a; composer test:quick > /tmp/claude-1000/s/076314554710/scratchpad/quick.txt 2>&1; tail -5 /tmp/claude-1000/s/076314554710/scratchpad/quick.txt && composer analyse && composer lint && composer lint:md && composer lint:jsondata && composer lint:missals && composer lint:diocesan-duplicates
  ```

  Expected: 143 failures, all in `Tests\Routes\*`. PHPStan and every lint are clean.

- [ ] **Step 5: Commit** with the message
      `test(us): no doubled celebration in the edition years; golden masters (#1331)`.
