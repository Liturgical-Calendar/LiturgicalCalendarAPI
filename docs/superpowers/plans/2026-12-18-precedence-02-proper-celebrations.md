# Precedence, PR 2: proper celebrations follow the Table of Liturgical Days — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Wider-region and national celebrations obey the Table of Liturgical Days against Sundays, feasts of the Lord,
memorials and weekdays (#1155, #1168, #1174), the celebration-type bags stop going stale, and the unknown-date
dedication is marked in the data.

**Architecture:** A pure `RomanDaySettler` decides, for one day, what a layer's proper celebrations do to the rest of
the day and returns actions; `CalendarHandler` records the days a layer touches, runs the settler on each once the
wider-region and national rows are applied, turns its actions into removals and messages, and only then refills
weekdays. Single dioceses and groups are PR 3; this PR does not change the diocesan path. The spec's PR 2 paragraph
also mentions settling "after a single diocese's rows", and its solemnity section gives dioceses a `makePatron` action;
both belong with the diocesan work, so both are in PR 3 (the spec's PR 3 section describes single-diocese settling
in full).

**Tech Stack:** PHP 8.4, PHPUnit 12, PHPStan level 10, phpcs, gettext.

**Spec:** `docs/superpowers/specs/2026-12-18-precedence-and-diocesan-groups-design.md` (sections "PR 2" and
"Solemnities that meet another solemnity"). Code map of the current engine: CalendarHandler `applyNationalCalendar`
4788–4901, `handleNationalCalendarEvents` 4567–4776, `createNewRegionalOrNationalLiturgicalEvent` 4392–4527,
`suppressMemorialsImpededByRegionalOrNationalLiturgicalEvent` 4319–4354, `handleMissingPatronEvent` 4102–4166;
LiturgicalEventCollection `addLiturgicalEvent` 238–295, `recategorizeByGrade` 840–875, `removeLiturgicalEvent` 985–1002.

## Global Constraints

- Calendar output changes are intended in this PR, but **every changed golden master fixture must be explained**: each
  task that regenerates fixtures records, per fixture, which events were added, removed or regraded and by which rule
  (summary command in Task 1, Step 5). An unexplained change is a defect.
- The diocesan path (`applyDiocesanCalendar`) and Ambrosian precedence code are not changed in behaviour (the
  Ambrosian metadata lists may change only through Task 1's bag hygiene, as the user decided).
- Never mutate `jsondata/` in a test. Never pass a CLI `--exclude-group` to PHPUnit. Regenerate fixtures only with
  `vendor/bin/phpunit --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`.
- New user-facing messages go through `_()`/`sprintf` with a `/**translators: … */` comment, in the style of their
  neighbours; never hard-code a language.
- Worktree `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-precedence`, branch
  `feat/proper-celebration-precedence`. SSH, signing, attribution and `rm` rules as in the implementer rules file.

## Review Focus

1. A proper solemnity on an Ordinary Time Sunday that is also `only_where_applicable` (France's and Poland's
   "last Sunday of October" dedication): the Sunday stays, the dedication stays beside it, nothing is removed —
   pinned in Task 4.
2. A memorial suppressed by a national feast that a later row of the same layer lowers to a memorial or moves away:
   the memorial is still there at the end (#1168) — pinned in Task 4.
3. Privileged weekdays (Advent from 17 December, Christmas Octave, Lent) keep their weekday beside a national memorial,
   which is reduced to a commemoration — pinned in Task 4.
4. A proper solemnity on the Second Sunday of Advent whose Monday is already a solemnity: no move, a GNLY 60 message
   naming the nearest free days — pinned in Task 5.
5. `removeLiturgicalEvent` on a Sunday or a weekday leaves no stale entry: `highestRankOn` and the Sunday/weekday
   checks for that date answer as if it was never added — pinned in Task 1.

---

### Task 1: Bag hygiene, and `addLiturgicalEvent` split up

**Files:**

- Modify: `src/Models/Calendar/LiturgicalEventCollection.php`
- Test: `phpunit_tests/Models/Calendar/LiturgicalEventCollectionBagsTest.php`
- Regenerate: golden master fixtures

**Interfaces:**

- Produces: `removeLiturgicalEvent()` removes the key from every bag (ranked, Lord/BVM, Sunday and weekday bags);
  `setProperty(…, 'grade', …)` leaves the event in exactly the ranked bag of its new grade (`SOLEMNITY`/`HIGHER_SOLEMNITY`
  → `solemnities`, `FEAST_LORD` → `feastsLord`, `FEAST` → `feasts`, `MEMORIAL` → `memorials`, below → none).

- [ ] **Step 1: Failing tests:** `testRemovedSundayLeavesNoTrace` (add `OrdSunday5` on 9 Feb 2025 as `FEAST_LORD`,
  remove it → `highestRankOn` null, key absent from `getFeastsLordKeys()`); `testRemovedAdventSundayIsNoLongerSunday`
  (`Advent2` on 7 Dec 2025 → after removal `isSundayAdventLentEaster(7 Dec)` false); `testRemovedWeekdayLeavesNoTrace`
  (an `OrdWeekday…` key → after removal `inWeekdaysOrdinary`-style probe for its date false; use whichever public probe
  exists, or `getCalEventsFromDate`); `testRegradeToFeastLordLandsInFeastsLord` (FEAST → FEAST_LORD → rank FEAST_LORD,
  key in `getFeastsLordKeys()`); `testRegradeFromFeastLordToFeastLeavesFeastsLord` (FEAST_LORD → FEAST → rank FEAST,
  key not in feasts-of-the-Lord keys); `testRegradeSolemnityToMemorialLeavesSolemnities`.
- [ ] **Step 2: Run** them; expected FAIL.
- [ ] **Step 3: Implement.** In `removeLiturgicalEvent`, remove from every bag map the collection owns except
  `suppressedEvents`/`reinstatedEvents`. Rewrite `recategorizeByGrade` as "remove from every ranked bag, then add to the
  bag of the new grade". Split `addLiturgicalEvent` into private helpers (one for the ranked bag by grade, one for the
  Sunday bags, one for the weekday bags) so no method exceeds the routing it owns; behaviour of adding is unchanged.
  Also: `LiturgicalEventCollection.php` ~2166 `inSolemnities(d) || inFeastsLord(d)` → `hasRankAtLeast(d, FEAST_LORD)`;
  `hasRankAtLeast` docblock states that grades below `MEMORIAL` are never "reached" because optional memorials,
  commemorations and weekdays carry no rank.
- [ ] **Step 4: Run** the new tests, `phpunit_tests/Models`, then the golden master. Expected: only fixtures whose
  metadata lists held removed or regraded keys change (the two Ambrosian ones at least).
- [ ] **Step 5: Explain fixture drift.** For each changed fixture run
  `diff <(git show HEAD:F | jq -S '{k:[.litcal[]|[.event_key,.date,.grade]],m:.metadata|with_entries(select(.key|endswith("_keys")))}') <(jq -S '…same…' F)`
  and record in the report which keys moved in or out of which list, and why. Regenerate only after the explanation
  holds; commit fixtures with the code.
- [ ] **Step 6: Commit** `fix(calendar): a removed or regraded celebration leaves no stale entry`.

### Task 2: `only_where_applicable`

**Files:**

- Modify: `jsondata/schemas/NationalCalendar.json` (`LitCalCreateNewFixed`, `LitCalCreateNewMobile`),
  `WiderRegionCalendar.json` (`LiturgicalEventCreateNew`), `DiocesanCalendar.json` (`DiocesanCreateNewFixed`,
  `DiocesanCreateNewMobile`), `LitCal.json` (`LiturgicalEvent`), `LiturgicalCalendar.xsd` (`LitCalEvent`),
  `openapi.json` where it mirrors these; the PHP models that hydrate createNew rows (find them from
  `createNewRegionalOrNationalLiturgicalEvent`'s parameter types) and `src/Models/Calendar/LiturgicalEvent.php`;
  `LiturgicalEventCollection::addLiturgicalEvent`.
- Data: `nations/FR/FR.json` (both `DedicationUnknown` rows), `nations/CA/CA.json` (both), `nations/PL/PL.json`,
  `nations/NL/NL.json` (`VerjaardagWijdingKerken`).
- Test: model hydration test beside the existing ones for createNew rows; collection test; handler test with a
  shadow project root (see `ShadowProjectRootTrait`) or the golden master.

**Interfaces:**

- Produces: `LiturgicalEvent::$only_where_applicable` (bool, default false), serialized only when true (JSON key
  `only_where_applicable`, XML element `OnlyWhereApplicable`). `addLiturgicalEvent` puts such an event in
  `liturgicalEvents` and in no ranked, Lord/BVM, Sunday or weekday bag, so it never counts in `highestRankOn` and no
  precedence check sees it.

- [ ] **Step 1: Failing tests:** a createNew row with `"only_where_applicable": true` hydrates with the flag; a collection
  holding such a SOLEMNITY on 26 Oct 2025 (a Sunday) reports `highestRankOn` = the Sunday's rank, not SOLEMNITY; its JSON
  carries `"only_where_applicable": true`; an event without the flag serializes without the key.
- [ ] **Step 2: Run**; expected FAIL.
- [ ] **Step 3: Implement** schema (boolean, optional, `description`: "Celebrated only in the churches it concerns, such
  as the anniversary of the dedication of churches whose date is unknown: shown in the calendar but takes no part in
  precedence."), models, output, collection, data. `composer lint:jsondata`, `composer lint:openapi`.
- [ ] **Step 4: Run** tests, schema validation tests (`phpunit_tests/Schemas`), golden master; explain drift as in Task 1
  (FR, CA, PL, NL: the flag appears; the dedication leaves the metadata solemnities lists).
- [ ] **Step 5: Commit** `feat(calendar): mark celebrations kept only where they apply`.

### Task 3: `RomanDaySettler`

**Files:**

- Create: `src/Models/Calendar/Precedence/RomanDaySettler.php`, `src/Models/Calendar/Precedence/SettleAction.php`
- Test: `phpunit_tests/Models/Calendar/Precedence/RomanDaySettlerTest.php`

**Interfaces:**

- Produces:
  - `final readonly class SettleAction` with `public SettleOutcome $outcome`, `public string $eventKey`,
    `public ?string $byEventKey`; `enum SettleOutcome { case OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD; case
    SUNDAY_REPLACED_BY_SOLEMNITY; case FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY; case MEMORIAL_SUPPRESSED;
    case WEEKDAY_REMOVED; }` (same file or its own, builder's choice).
  - `final class RomanDaySettler { public function __construct(LiturgicalEventCollection $cal) {}
    public function settle(DateTime $date, array $properKeys): array /* list<SettleAction> */ }` — pure decision; it
    does not mutate the collection. `$properKeys` are the keys the layer created or changed (`list<string>`).

  Rules, applied in this order to the events on `$date` that are in the calendar and not `only_where_applicable`:
  1. a proper `FEAST` on a day with a Sunday of Ordinary Time or Christmas Time, or with a non-proper `FEAST_LORD`
     event → `OMITTED_BY_SUNDAY_OR_FEAST_OF_THE_LORD`;
  2. a proper `SOLEMNITY` on a day with an Ordinary/Christmas Time Sunday → `SUNDAY_REPLACED_BY_SOLEMNITY`; with a
     non-Sunday `FEAST_LORD` → `FEAST_OF_THE_LORD_REPLACED_BY_SOLEMNITY`;
  3. if the day's remaining highest rank is `FEAST` or above → every `MEMORIAL`, `MEMORIAL_OPT` and `COMMEMORATION`
     on it → `MEMORIAL_SUPPRESSED` (by the highest-ranking event);
  4. if the remaining highest rank is `MEMORIAL` or above → every weekday on it → `WEEKDAY_REMOVED`.
  "Remaining" means after the actions of earlier rules. A Sunday of Advent, Lent or Easter is never touched here
  (Task 5 handles solemnities there).

- [ ] **Step 1: Failing tests**, one per rule plus: rule order (a proper solemnity on an Ordinary Sunday also suppresses
  that day's memorial and removes nothing else); no proper keys → no actions; `only_where_applicable` solemnity on a
  Sunday → no actions; a proper optional memorial on a weekday → no actions; a proper memorial on an Ordinary weekday
  → `WEEKDAY_REMOVED` only; a proper memorial on 18 Dec reduced to commemoration → no actions.
- [ ] **Step 2–4: Run** (FAIL), implement, run (PASS); `composer analyse`, `composer lint`.
- [ ] **Step 5: Commit** `feat(calendar): decide a day's proper celebrations by the Table of Liturgical Days`.

### Task 4: Settle each touched day after the national layer

**Files:**

- Modify: `src/Handlers/CalendarHandler.php`
- Test: `phpunit_tests/Handlers/CalendarHandlerProperPrecedenceTest.php` (shadow project root with small national
  data, or golden-master cases plus targeted assertions on real calendars — builder's choice, one test per Review
  Focus item 1–3 and per issue)

**Interfaces:**

- Consumes: `RomanDaySettler::settle()`, `SettleAction`, `only_where_applicable`.

- [ ] **Step 1: Failing tests** on real calendars where possible:
  - #1155: a national FEAST on an Ordinary Time Sunday is absent and a message says it is omitted (find a case in the
    widened golden master, e.g. a European patron or St Francis in IT in a year 4 Oct is a Sunday);
  - #1174: a national obligatory memorial on an Ordinary weekday has no weekday beside it (e.g. Our Lady of Guadalupe
    in CA, 12 Dec in a year it is not in Advent's privileged week — or any found in the fixtures);
  - #1168: a memorial suppressed by a feast that a later row moves or lowers is present at the end;
  - Review Focus 1–3.
- [ ] **Step 2: Run**; FAIL.
- [ ] **Step 3: Implement.**
  - Record touched dates and proper keys while applying wider-region and national rows (createNew whether added or
    not, makePatron, setProperty grade, moveEvent old and new dates).
  - Remove the creation-time call to `suppressMemorialsImpededByRegionalOrNationalLiturgicalEvent`; its message text is
    reused for `MEMORIAL_SUPPRESSED`.
  - After the national rows (before `calculateWeekdaysEaster()`), settle each touched date once: apply each action
    with `removeLiturgicalEvent` and add a message (reuse existing strings where they fit; new strings for "omitted
    because it falls on Sunday / the feast of the Lord X" and "Sunday X is replaced by the solemnity Y").
  - `handleMissingPatronEvent`: do not reinstate a patron that is a FEAST on a day ranked `FEAST_LORD` or above.
  - "has been added" only when the event was really added (today it is also said after a refused coincidence).
  - Advent weekdays before 17 December: when removed, the memorial takes the weekday's `psalter_week`, as
    `removeWeekdaysAdventOverridenByMemorials` does today.
- [ ] **Step 4: Run** new tests, `composer test:quick` (Routes failures against the shared :8000 are not this branch's;
  compare with `composer test:isolated` before the PR), golden master. Explain every fixture change per rule as in
  Task 1; regenerate; commit fixtures with the code.
- [ ] **Step 5: Commit** `feat(calendar): settle each day a national calendar touches (#1155, #1168, #1174)`.

### Task 5: Proper solemnities on Sundays of Advent, Lent and Easter, and other solemnity conflicts

**Files:**

- Create: `src/Enum/ImpededSolemnityTransfer.php` (`MONDAY_AFTER`, `SATURDAY_BEFORE`)
- Modify: `jsondata/schemas/CommonDef.json` (`CalendarSettings`, `NationalSettingsHistory`), `LitCal.json`
  (`NationalCalendarSettings`), OpenAPI, `src/Params/CalendarParams.php`, `MetadataNationalCalendarSettings`,
  `CalendarSettingsHistory`, `CalendarHandler::updateSettingsBasedOnNationalCalendar` and
  `createNewRegionalOrNationalLiturgicalEvent` / `handleLiturgicalEventCreationWithCoincidence`
- Test: `phpunit_tests/Handlers/CalendarHandlerImpededSolemnityTest.php`, settings hydration tests

**Interfaces:**

- Produces: national setting `impeded_solemnity_transfer` (optional; default `MONDAY_AFTER`; allowed in
  `settings_history`); `CalendarParams::$ImpededSolemnityTransfer`.

- [ ] **Step 1: Failing tests:** a proper solemnity on the Second Sunday of Advent moves to the Monday with a message
  citing GNLY 5; with `SATURDAY_BEFORE` it moves to the Saturday; when the target day already ranks `SOLEMNITY` or
  above, it is not added and the GNLY 60 message names the nearest free day before and after; a proper solemnity on
  Palm Sunday, Easter Sunday, in Holy Week, in the Easter Octave or on a different General Calendar or national
  solemnity is not added and gets the GNLY 60 message; `settings_history` switches the setting by year.
- [ ] **Step 2: Run**; FAIL.
- [ ] **Step 3: Implement.** The message: "The Solemnity '%1$s' falls on '%2$s' in the year %3$d. By the General Norms
  for the Liturgical Year and the Calendar, n. 60, an impeded solemnity is transferred to the nearest day free of the
  celebrations listed in nn. 1–8 of the Table of Liturgical Days (%4$s or %5$s); the Bishops' Conference or the
  diocesan Bishop determines which." The General Roman Calendar's own transfers (Annunciation, St Joseph, Immaculate
  Conception, and Italy's 2024 exception) are not changed.
- [ ] **Step 4: Run**, golden master (explain drift), `composer lint:jsondata`, `composer lint:openapi`.
- [ ] **Step 5: Commit** `feat(calendar): move or flag proper solemnities whose day is impeded`.

### Task 6: Reduce the complexity CodeFactor flags

**Files:**

- Modify: `src/Models/Calendar/LiturgicalEventCollection.php` — `setSeasonsAndHolyDaysOfObligation`,
  `setYearCyclesAndVigils`, `calculateVigilMass` (`addLiturgicalEvent` was split in Task 1)

- [ ] **Step 1:** Extract cohesive private helpers (by season, by kind of vigil) so each method reads as a sequence of
  named steps. No behaviour change.
- [ ] **Step 2:** Golden master: **zero** diff against the fixtures committed after Task 5. Then `phpunit_tests/Models`,
  `composer analyse`, `composer lint`.
- [ ] **Step 3: Commit** `refactor(calendar): split the season, year-cycle and vigil steps`.

### Task 7: Issues and pull request

- [ ] **Step 1:** Open issues (bodies end with the Claude Code generated line and the session link):
  - a `replaces` data link so a diocesan row can stand in for a General Calendar celebration on another date
    (Agrigento's St Agatha and St Lucy as feasts);
  - "decrees that settle conflicts": Dicastery and bishops' conference decrees defined in data, moving Italy's 2024
    Immaculate Conception exception out of `CalendarHandler` (see the spec's follow-up section);
  - verify England and Wales' practice for impeded solemnities before an England calendar.
- [ ] **Step 2:** Run `composer test:isolated`; push; open the PR against `development` titled
  `Proper celebrations follow the Table of Liturgical Days (#1155, #1168, #1174)`. Body: the rules, the data property,
  the setting, every changed fixture grouped by rule with examples, the issues opened, and that dioceses come in PR 3.
  End with the Claude Code generated line, a blank line, and the session link.
