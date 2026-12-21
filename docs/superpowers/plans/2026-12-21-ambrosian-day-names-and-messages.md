# Ambrosian day names and precedence messages — implementation plan (#1221)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ambrosian generated day names equal the Milan ordo (Italian) and the 1981 Missale Ambrosianum (Latin), and
the eleven Ambrosian precedence messages go through gettext.

**Architecture:** Keep composing names in `AmbrosianTemporale`, but per family, from parts checked against the
sources; a committed ordo snapshot drives a day-by-day comparison test, one data-provider case per family, so each
task turns its own family green. Messages: wrap the frames in `_()` with numbered placeholders, show names and
localized dates, log the loop-cap diagnostic.

**Tech Stack:** PHP 8.4, PHPUnit 12, gettext, PHPStan level 10, phpcs.

**Spec:** `docs/superpowers/specs/2026-12-21-ambrosian-day-names-and-messages-design.md`

## Global Constraints

- Liturgical names are never translated from the English; Italian = the ordo's form, Latin = the 1981 Missal's
  printed form or its own frame applied to its printed Sunday title (derived, marked provisional).
- Event keys do not change.
- Italian week numbers are upper-case Roman numerals (`V`, `XII`); capitalised `Domenica`, `Martirio`,
  `Settimana autentica`; typographic apostrophe `’` as in the ordo (`dell’Epifania`); guillemets in
  `«dell’Accolto»`.
- Latin uses `æ` (`hebdomadæ`, `Quadragesimæ`), the `LatinUtils::LATIN_DAYOFTHEWEEK` weekday forms (`Feria II` …
  `Sabbato`), Roman numerals, genitive season phrases; after the Martyrdom: `post Decollationem`.
- `#[Group('slow')]` only for tests measured to be slow; full-calendar multi-year tests here are.
- Never mutate `jsondata/` in a test. Clear `engineCache/` before regenerating golden masters.
- Commits end with the session trailers; never `--no-verify`.

## Review Focus

1. A leap year, and a year where Easter is early (2024, 31 Mar) or late (2025, 20 Apr): week numbers after Epiphany
   and after Pentecost must still match the ordo; the fixture covers 2022–2026, so the test exercises all of them.
2. The `penultima` / `ultima Domenica dopo l’Epifania` weeks when there are few Sundays after Epiphany (early Easter):
   the counting must name the last two weeks that way, not by number (pinned in Task 3 by 2024 dates).
3. Sunday inside a family block (Dec 17–23 contains a Sunday): the prenatal ferie are counted without it
   (Task 2 pins `IV Feria prenatalizia` on 21 Dec 2026, a Monday after Sunday 20).
4. A Latin request for a pre-2024 year (1980): names come from the same rules and must not error for blocks the 1981
   structure lacks (Task 6 runs the Latin engine for 1980 and asserts no empty names).
5. A message whose celebration name contains `%` or an apostrophe: frames use numbered placeholders, the name is an
   argument, never part of the format (Task 7 test with a name containing `’`).

---

### Task 1: Ordo fixture, language-aware harness, comparison test

**Files:**

- Create: `phpunit_tests/fixtures/ambrosian/ordo-titles-2021-2026.json`
- Create: `phpunit_tests/Models/Calendar/Temporale/AmbrosianOrdoNamesTest.php`
- Modify: `phpunit_tests/Models/Calendar/Temporale/AmbrosianTemporaleHarnessTrait.php`
- Create: `src/LatinUtils.php` method (see Interfaces)

**Interfaces:**

- Produces: fixture rows `{"date":"YYYY-MM-DD","title":string,"url":string}` sorted by date, deduplicated (keep the
  first row per date whose title matches a family pattern, else the first row).
- Produces: `AmbrosianTemporaleHarnessTrait::runEngineEvents(int $year, string $language = 'it'): array<string,LiturgicalEvent>`
  (`'it'` or `'la'`; sets `PRIMARY_LANGUAGE`/`RUNTIME_LOCALE` to `it`/`it_IT` or `la`/`la_VA`, loads the matching
  i18n file).
- Produces: `LatinUtils::romanNumeral(int $n): string` for 1 ≤ n ≤ 40 (`romanNumeral(12) === 'XII'`); throws
  `\InvalidArgumentException` outside.
- Produces: `AmbrosianOrdoNamesTest::FAMILIES` — family name ⇒ regex on the ordo title. Families: `advent-weekdays`,
  `prenatal-ferie`, `christmas-time`, `after-epiphany-weekdays`, `lent-weekdays`, `holy-week`, `easter-weekdays`,
  `after-pentecost`, `martyrdom`, `dedication`, `last-week`, plus the generated Sunday families
  `sundays-after-epiphany`, `sundays-after-pentecost`, `sundays-after-martyrdom`, `sundays-after-dedication`.
- Produces: `AmbrosianOrdoNamesTest::NORMALISE` — ordo variants rewritten to the current form before comparing (the
  spec's rulings: `martirio`→`Martirio`, `domenica`→`Domenica` in Sunday titles, `settimana autentica`/`Settimana
  Autentica`→`Settimana autentica`, `in Albis`→`in albis`, `“dell’Accolto”`→`«dell’Accolto»`, `feria
  prenatalizia`→`Feria prenatalizia`, `Ottava di Natale`/`ottava del Natale`→`Ottava del Natale del Signore`,
  `settimana che precede il Martirio`→`settimana della Domenica che precede il Martirio`, `settimana della
  Dedicazione`→`settimana dopo la Dedicazione`, `precursore`→`Precursore`), each with a comment.
- Produces: `AmbrosianOrdoNamesTest::EXCLUDED` — dates left out with a reason each: 26–28 Dec every year (octave
  precedence issue), 16 Mar 2026 (slip), and every date whose title belongs to no family.

- [ ] **Step 1:** Build the fixture from the three snapshots in `/tmp/claude-1000/s/670642105359/scratchpad/ordo/`
  (`entries-older.json`, `entries-mid.json`, `entries-2025-07_2026-12.json`): parse the Italian `date` ("16
  Dicembre 2026") to ISO, keep `title` and `url`, sort, dedupe as above, write with 2-space JSON, `ensure_ascii`
  false. Expected: ~1,950 rows from 2021-07-05 to 2026-12-21.
- [ ] **Step 2:** Write `LatinUtilsRomanNumeralTest` (1→`I`, 4→`IV`, 9→`IX`, 14→`XIV`, 34→`XXXIV`, 0 and 41 throw),
  run it (FAIL: method missing), implement `romanNumeral()`, run (PASS).
- [ ] **Step 3:** Add the `$language` parameter to the harness; existing callers keep Italian.
- [ ] **Step 4:** Write `AmbrosianOrdoNamesTest::testGeneratedNamesMatchTheOrdo(string $family)` with a data provider
  over `FAMILIES_DONE` (a constant list, starting empty; each later task adds its families). When the environment
  variable `AMBROSIAN_ORDO_ALL=1` is set, the provider yields every family in `FAMILIES` instead. For each civil year
  2022–2026 run the engine in Italian once (cache per year in a static), index events by date; for each fixture row
  of the family not in `EXCLUDED`, assert the temporale event on that date (the one with `is_vigil_mass` false) has
  `name === normalise(title)`. Failure message lists every mismatching `date: expected | actual`. While
  `FAMILIES_DONE` is empty the provider yields one placeholder case that only asserts `FAMILIES_DONE` ⊆ `FAMILIES`
  (PHPUnit rejects an empty provider). Add `testEveryFixtureRowIsClassified()`: every row is in exactly one family or
  in `EXCLUDED`. `#[Group('slow')]` (five engine years).
- [ ] **Step 5:** Run `AMBROSIAN_ORDO_ALL=1 vendor/bin/phpunit phpunit_tests/Models/Calendar/Temporale/AmbrosianOrdoNamesTest.php
  > $WORKSPACE/ordo-baseline.txt` (the plan workspace). Expected: classification PASS, every generated family FAILS with its mismatch
  list (the baseline later tasks start from). Then run without the variable: PASS.
- [ ] **Step 6:** Commit (`test: compare generated Ambrosian names with the Milan ordo`).

### Task 2: Advent, prenatal ferie, 24 December

**Files:** Modify `src/Models/Calendar/Temporale/AmbrosianTemporale.php` (`adventWeekdayName()`, `weekdayName()`,
Advent Sunday naming if generated); Test: `AmbrosianOrdoNamesTest` families `advent-weekdays`, `prenatal-ferie`;
Create `phpunit_tests/Models/Calendar/Temporale/AmbrosianLatinNamesTest.php`.

**Interfaces:**

- Consumes: `LatinUtils::romanNumeral()`, harness `runEngineEvents($year, 'la')`.
- Produces: `AmbrosianLatinNamesTest` with one test method per family; each asserts one or two names with a
  `// Missale Ambrosianum 1981, p. N` comment, or `// derived, provisional until the 2026 editio altera`.

- [ ] **Step 1:** Add the two families to `FAMILIES_DONE`; add Latin tests: `Sabbato hebdomadæ IV Adventus`
  (printed; find the page with `pdftotext -f N -l N -layout`), and the 1981 title of the 17–23 Dec ferie (search the
  PDF for "Exceptato"/"Exceptatus"; if absent, use `Feria IV de Exceptato`, derived).
- [ ] **Step 2:** Run both test classes: FAIL with the mismatches (the same ones as in the Task 1 baseline).
- [ ] **Step 3:** Implement: Italian Advent weekdays `{Weekday} della {N} settimana di Avvento`; 17–23 Dec
  `{N} Feria prenatalizia «dell’Accolto»` counting ferie from 17 Dec and skipping Sunday; 24 Dec the ordo's form
  (read it from the fixture). Latin as pinned.
- [ ] **Step 4:** Run both classes, and `vendor/bin/phpunit phpunit_tests/Models/Calendar/Temporale`: PASS.
- [ ] **Step 5:** Commit.

### Task 3: Christmas time and after Epiphany

**Files:** `AmbrosianTemporale.php` (`calculateChristmasWeekdays`, `calculateChristmasJanuaryWeekdays`,
`calculateAfterEpiphanyWeekdays`, `afterEpiphanySundayName`, `afterEpiphanyWeekNumber`); tests as in Task 2.

- [ ] **Step 1:** Add `christmas-time`, `after-epiphany-weekdays`, `sundays-after-epiphany` to `FAMILIES_DONE`; Latin
  tests: `Dominica IV post Epiphaniam` (printed), `Sabbato hebdomadæ Dominicæ IV post Epiphaniam` (derived), the
  1981 forms for the January ferie if printed. Add the Review Focus case: in 2024 (Easter 31 Mar) the dates the ordo
  names `penultima` and `ultima Domenica dopo l’Epifania` (12–13 Feb 2024 read "dell’ultima settimana dopo
  l’Epifania" in the ordo: normalise or exclude explicitly, with a comment).
- [ ] **Step 2:** Run: FAIL.
- [ ] **Step 3:** Implement: `Lunedì del tempo di Natale`; `{N} Feria dopo l’Epifania` (capital `Feria`) for the
  ferie of 7–… Jan; `Sabato dopo l’Epifania`; `{Weekday} della settimana della {N} Domenica dopo l’Epifania`, the last
  two weeks before Lent `…della penultima Domenica…` / `…dell’ultima Domenica…`; Sundays `{N} Domenica dopo
  l’Epifania`. Week number = number of the Sunday that begins the week, as the ordo counts it (the fixture decides
  whether the Baptism Sunday is I).
- [ ] **Step 4:** Run the temporale tests: PASS. **Step 5:** Commit.

### Task 4: Lent, Holy Week, Easter time

**Files:** `AmbrosianTemporale.php` (`calculateLentWeekdays`, `lentWeekNumber`, `calculateEasterWeekdays`); tests.

- [ ] **Step 1:** Add `lent-weekdays`, `holy-week`, `easter-weekdays` to `FAMILIES_DONE`; Latin tests:
  `Sabbato hebdomadæ IV Quadragesimæ` (printed), `Feria II in Hebdomada Authentica` (printed frame), Easter weekday
  per the 1981 frame.
- [ ] **Step 2:** Run: FAIL.
- [ ] **Step 3:** Implement: `{Weekday} della {N} settimana di Quaresima`; Monday–Wednesday of Holy Week `{Weekday}
  della Settimana autentica` (keys stay `LentWeekday6…`); `{Weekday} della {N} settimana di Pasqua`; Friday and
  Saturday after the Ascension `{Weekday} dopo l’Ascensione`. Days whose names come from data (the Triduum, Easter
  week) are not touched.
- [ ] **Step 4:** Run: PASS. **Step 5:** Commit.

### Task 5: After Pentecost, the Martyrdom, the Dedication, the last week

**Files:** `AmbrosianTemporale.php` (`afterPentecostSundayName`, `afterMartyrdomSundayName`,
`afterDedicationSundayName`, `afterPentecostFamilyName`, `fillFerialBlock`, `blockWeekNumber`); tests.

- [ ] **Step 1:** Add `after-pentecost`, `martyrdom`, `dedication`, `last-week` and the three Sunday families to
  `FAMILIES_DONE`; Latin tests: `Dominica XII post Pentecosten`, `Dominica VII post Decollationem`, `Dominica II post
  Dedicationem` (printed), and the derived weekdays `Sabbato hebdomadæ Dominicæ XII post Pentecosten`, `Feria IV
  hebdomadæ Dominicæ ante Decollationem` (derived; check the 1981 Missal for the Sunday before the Martyrdom's
  title first).
- [ ] **Step 2:** Run: FAIL.
- [ ] **Step 3:** Implement: first week `{Weekday} della settimana dopo Pentecoste`; then `{Weekday} della settimana
  della {N} Domenica dopo Pentecoste`; the week of the Sunday before 29 Aug `{Weekday} della settimana della
  Domenica che precede il Martirio di san Giovanni il Precursore` (its Sunday's name: read the fixture); after the
  Martyrdom `{N} Domenica dopo il Martirio di san Giovanni il Precursore` and its weeks; the week after the
  Dedication `{Weekday} della settimana dopo la Dedicazione`, then `…della settimana della {N} Domenica dopo la
  Dedicazione`; the week before Advent `{Weekday} dell’ultima settimana dell’anno liturgico`. Replace `post Martyrium`
  with `post Decollationem` in Latin.
- [ ] **Step 4:** Run the temporale tests and `AmbrosianTemporaleTest`, `AmbrosianTemporaleCompletenessTest`: PASS
  (update an existing assertion only where it pinned the old composed name; list each in the commit message).
- [ ] **Step 5:** Commit.

### Task 6: Latin years before 2024 and no empty names

**Files:** Test `AmbrosianLatinNamesTest`.

- [ ] **Step 1:** Add `testEveryGeneratedNameIsNonEmptyInLatinFor1980And2025()`: run the engine in Latin for 1980 and
  2025; every event has a non-empty name with no `%` and no Arabic digit in a week position.
- [ ] **Step 2:** Run. If it fails, fix the generator; then run the whole `phpunit_tests/Models/Calendar` folder.
- [ ] **Step 3:** Commit.

### Task 7: Translatable precedence messages

**Files:** Modify `src/Models/Calendar/Precedence/AmbrosianPrecedenceResolver.php` (the 11 `addMessage(sprintf(…))`
sites, lines ~117–710); Test: create `phpunit_tests/Models/Calendar/Precedence/AmbrosianPrecedenceMessagesTest.php`.

**Interfaces:**

- Consumes: `PrecedenceContext::$localeDateFormatter` (`formatLocalizedDate(DateTime): string`), `LoggerFactory`.

- [ ] **Step 1:** Write the tests:
  - `testEveryFrameIsTranslatable()`: run `xgettext --from-code=UTF-8 --add-comments='translators:' -o - <file>` on
    the resolver and assert each of the ten liturgical frames (identify them by a fixed English fragment, e.g.
    `is suppressed by the higher-precedence`) is a msgid with a `translators:` comment, and no message frame passes
    `sprintf` a literal format outside `_()` (grep the source: no `addMessage(sprintf(\n\s*'`).
  - `testSuppressionMessageShowsNamesAndALocalizedDate()`: assemble the Ambrosian 2025 calendar in Italian (reuse
    `AmbrosianRealYearHarnessTrait`), find the suppression message for StRoch on 2025-08-16; assert it contains
    `Sancti Rochi`'s Italian name as the calendar shows it, `16 agosto 2025`, and neither `(StRoch)` nor
    `2025-08-16`.
  - `testANameWithAnApostropheIsAnArgumentNotAFormat()` (Review Focus 5).
  - `testLoopCapGoesToTheLogNotTheResponse()`: force the cap (inject a cap of 0 if the resolver has a seam; else
    assert by source inspection that line 117's branch calls the logger, not `addMessage`).
- [ ] **Step 2:** Run: FAIL.
- [ ] **Step 3:** Implement: each frame `_('…')` with `%1$s`… and a `/**translators: … */` comment naming every
  placeholder; arguments: `$event->name`, `$ctx->localeDateFormatter->formatLocalizedDate($event->date)`; keep the
  English meaning. Line 117 → `LoggerFactory::create('precedence', …)->warning(…)` (match an existing logger use in
  `src/`).
- [ ] **Step 4:** Run the class and the precedence folder: PASS. `composer analyse`, `composer lint`: clean.
- [ ] **Step 5:** Commit.

### Task 8: Golden masters, issues, docs

- [ ] **Step 1:** `rm -rf engineCache public/engineCache` (literal paths), then
  `vendor/bin/phpunit --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`
  (confirm with `--list-tests` that it selected the test).
- [ ] **Step 2:** `git diff --stat phpunit_tests/fixtures/golden-master/`: only the two Ambrosian fixtures may change.
  If a Roman fixture changed, stop and investigate. Review the Ambrosian diff family by family: only names and
  messages change, no date, grade or key.
- [ ] **Step 3:** Run `composer test:quick`, then the slow Ambrosian classes; PASS.
- [ ] **Step 4:** Commit the fixtures.
- [ ] **Step 5:** File two issues with `gh issue create` (bodies end with the session trailers): (a) every proper
  temporale name in `rite/ambrosian/missals/propriumdetempore/i18n/it.json` that differs from the ordo, listed with
  dates and ordo URLs, to check against the 2024 Missal; (b) the Christmas octave days 26–28 Dec: the ordo heads the
  day with the octave day, the engine with the saint. Reference both in the PR body.
