# Dioceses and Diocesan Groups Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to
> implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A diocese requested on its own follows the Table of Liturgical Days like a nation does, dioceses gain `makePatron`,
and `/calendar/group/{group_id}[/{year}]` serves a diocesan group as printed group Ordos do.

**Architecture:** `applyDiocesanCalendar()` gains two modes. `SETTLED` (a single diocese) sends diocesan rows through the
same creation checks, touched days and `RomanDaySettler` as national rows. `BESIDE` (each member of a group) keeps
today's behaviour: labelled, prefixed, displacing nothing. A group is defined by its own source file, calculated with
the nation's settings, and each member whose settings differ adds the temporale celebrations that move for it, labelled.

**Tech Stack:** PHP 8.4, PHPUnit 12, JSON Schema (draft 7), the existing golden master.

**Spec:** `docs/superpowers/specs/2026-12-18-precedence-and-diocesan-groups-design.md`, sections "Solemnities that meet
another solemnity" and "PR 3 — dioceses and groups". PR 2 (#1201) is merged; its rules 1–4, `only_where_applicable`,
GNLY 5 transfer and the dated-message machinery are the base this plan builds on.

## Global Constraints

- Diocesan keys keep the `{diocese_id}_` prefix and names keep the "[ Diocese ]" label, in both modes, so clients' keys
  do not change.
- A group displaces nothing: no member row removes, moves or regrades a national or universal event in a group calendar.
- A group calendar uses the **nation's** settings; one member's overrides never change what another member sees.
- Group id: lowercase kebab-case, unique across nations (e.g. `it-lazio`). Rome's and Sora-Cassino's "Diocesi del Lazio"
  becomes `it-lazio`, labelled "Diocesi del Lazio".
- Groups are Roman rite only. The Ambrosian resolver is untouched.
- A different solemnity meeting a diocesan solemnity on a single-diocese request is **kept beside** with today's
  IMPORTANT note (spec, "my call"); a national one stays refused as in PR 2.
- `/calendars` keeps `group_name` (deprecated) on `diocesan_groups` items and keeps `group` on `diocesan_calendars` items
  carrying the group's **label**; new fields are `id`, `nation`, `label` (groups) and `group_id` (dioceses).
- Every output change is intended, listed and visible in golden master fixtures; regenerate only with
  `vendor/bin/phpunit --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`, after
  explaining each change.
- New user-facing strings through `_()`/`sprintf` with a `/**translators: */` comment, following existing message style.
- Never mutate `jsondata/` in a test (`phpunit_tests/Support/ShadowProjectRootTrait.php`). `composer analyse`, `composer lint`,
  `composer lint:jsondata`, `composer lint:openapi`, markdownlint clean at every commit.

## Review Focus

1. **A liturgical-year request** (`year_type=LITURGICAL`) for a single diocese and for a group: both civil passes must
   apply the diocesan layer and settle it, and the crop keeps only the days of the liturgical year. Tests in Tasks 1 and 4.
2. **A group member's solemnity on a national solemnity** (Roermond's Immaculate Conception in a Dutch group; Rome's Sts
   Peter and Paul in `it-lazio`): shown beside, labelled, with the coincidence note, never replacing. Test in Task 4.
3. **An unknown or malformed group id**, or a group under the Ambrosian rite: 404 for an unknown id, 400 for the
   Ambrosian path, never a 500. Tests in Task 4.
4. **A member file whose `metadata.group` disagrees with the group file**: `/validations` reports it, and the group
   calendar serves exactly the members its group file lists. Tests in Tasks 3 and 4.
5. **An `Accept-Language` outside the group's shared locales**: the group's first shared locale is used, as a diocese
   falls back to its first declared locale. Test in Task 4.

---

### Task 1: A single diocese follows the Table of Liturgical Days

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (`applyDiocesanCalendar()` ~5682, the two call sites ~6942 and ~6975,
  `settleTouchedDays()`, `liturgicalEventCanBeCreated()`/`liturgicalEventDoesNotCoincide()`/`transferImpededProperSolemnity()`
  signatures)
- Create: `src/Enum/DiocesanLayerMode.php`
- Test: `phpunit_tests/Handlers/CalendarHandlerDiocesanPrecedenceTest.php` (shadow root, like
  `CalendarHandlerProperPrecedenceTest`)

**Interfaces:**

- Produces: `enum DiocesanLayerMode: string { case SETTLED = 'settled'; case BESIDE = 'beside'; }`
- Produces: `private function applyDiocesanCalendar(DiocesanData $data, string $dioceseId, string $dioceseName, DiocesanLayerMode $mode): void`
  (today's body becomes the `BESIDE` branch, unchanged in behaviour; Task 4 calls it once per member).
- Produces: the settling step callable for the diocesan layer: `settleTouchedDays()` settles whatever `touchDay()` recorded
  since the last settle; the diocesan `SETTLED` pass resets `touchedDays`/`properKeys` like `applyNationalCalendar()` does,
  then settles, then recalculates Easter/Ordinary/Lent weekdays exactly as `applyNationalCalendar()` does after its rows.

- [ ] **Step 1: Write the failing tests** (shadow root: a diocese of CA with rows written by the test)
  - `testADiocesanFeastDisplacesTheMemorialAndTheWeekday`: a diocesan FEAST on a weekday with a GRC obligatory memorial →
    the memorial is in `suppressed_events` with the settler message, no `OrdWeekday…` that day, the feast's key is
    `{diocese}_{key}` and its name starts with "[ " + diocese name + " ] ".
  - `testADiocesanFeastOnAnOrdinarySundayIsOmitted`: rule 1, message "is omitted … because it falls on the Sunday".
  - `testADiocesanSolemnityReplacesAnOrdinarySunday`: rule 2.
  - `testADiocesanSolemnityOnASundayOfAdventMovesToTheMonday`: GNLY 5 with the **nation's** `impeded_solemnity_transfer`.
  - `testADiocesanSolemnityOnANationalSolemnityIsKeptBesideWithANote`: both present, IMPORTANT message, nothing moved.
  - `testAFlaggedDiocesanCelebrationIsShownAndDisplacesNothing`: `only_where_applicable` row → present, flag in output,
    memorial and weekday kept.
  - `testALiturgicalYearRequestSettlesBothPasses`: `year_type=LITURGICAL`, a diocesan feast in December of the previous
    civil year and one in the requested year both displace their memorials; nothing outside the liturgical year remains.
- [ ] **Step 2: Run and see them fail**: `vendor/bin/phpunit phpunit_tests/Handlers/CalendarHandlerDiocesanPrecedenceTest.php`
- [ ] **Step 3: Implement `SETTLED`**: widen the national admission helpers to accept
  `DiocesanLitCalItemCreateNewFixed|DiocesanLitCalItemCreateNewMobile`; create with the prefixed key and labelled name;
  `touchDay()` and `properKeys[prefixedKey] = true`; honour `only_where_applicable` (bypass admission, as for nations);
  impeded solemnity: GNLY 5 transfer first, else add beside with today's IMPORTANT note (not refused); record dated
  messages with `addDatedMessage()` so the liturgical-year crop applies. `CalendarHandler` calls `SETTLED` for
  `/calendar/diocese/{id}`.
- [ ] **Step 4: Run the tests, then the golden master**: diocesan fixtures change. List every change by kind in the task
  report (memorials displaced, weekdays removed, feasts omitted on Sundays, Sundays replaced), check a sample against the
  diocese's source file, then regenerate.
- [ ] **Step 5: Run** `phpunit_tests/Handlers`, `phpunit_tests/Models`, analyse, lint. **Commit**
  `feat(calendar): a diocese requested on its own follows the Table of Liturgical Days`.

### Task 2: `makePatron` for dioceses, and the duplicate rows converted

**Files:**

- Modify: `jsondata/schemas/DiocesanCalendar.json` (a `makePatron` row: `event_key`, `name`, `grade`, as in
  `NationalCalendar.json`'s makePatron), the diocesan row models under `src/Models/RegionalData/DiocesanData/` (new
  `DiocesanLitCalItemMakePatron` + metadata, mirroring the national ones), the diocesan loader, `CalendarHandler.php`
  (`SETTLED` and `BESIDE` branches)
- Modify data: `romamo_it` (StsPeterPaulAp, 29 Jun), `bredad_nl` (Assumption, 15 Aug), `haaams_nl` and `utrech_nl`
  (Willibrord, 7 Nov), `roermo_nl` (ImmaculateConception, 8 Dec): each `createNew` solemnity that duplicates the national
  or universal one becomes `makePatron` of that key, keeping the diocese's name in its i18n files (move the translated
  name from the old key to the target key in every locale file of that diocese). Agrigento's and Rome's own dedication
  (25 Oct) are not duplicates (Italy has no `DedicationUnknown`) and stay.
- Test: `phpunit_tests/Handlers/CalendarHandlerDiocesanMakePatronTest.php`, `phpunit_tests/Schemas/…` if the schema tests
  enumerate actions

**Interfaces:**

- Consumes: `DiocesanLayerMode` (Task 1).
- Produces: `DiocesanLitCalItemMakePatron` with `event_key`, `name`, `grade: LitGrade`.

- [ ] **Step 1: Failing tests**
  - `testMakePatronRenamesTheExistingSolemnityForASingleDiocese`: Roermond 2025 → one event `ImmaculateConception` with the
    diocese's patronal name, no `roermo_nl_…` duplicate, no coincidence message.
  - `testMakePatronWithAGradeRegradesForASingleDiocese` (shadow root): a memorial made a FEAST patron → grade 4, settled.
  - `testMakePatronInBesideModeIsShownBesideLabelled` (unit-level through Task 4's caller, or a direct call): the national
    event keeps its name; a `{diocese}_{key}` entry with "[ Diocese ] " + patronal name is added beside.
- [ ] **Step 2: Run and see them fail.**
- [ ] **Step 3: Implement** the schema row, model, loader dispatch and both branches; convert the five rows; run
  `composer lint:jsondata` and the i18n lint.
- [ ] **Step 4: Tests, golden master** (roermo, bredad, haaams, utrech, romamo fixtures: duplicate entries disappear and
  coincidence messages go; explain, regenerate).
- [ ] **Step 5: Commit** `feat(calendar): dioceses can make an existing celebration their patron`.

### Task 3: Diocesan groups as source data

**Files:**

- Create: `jsondata/schemas/DiocesanGroup.json`, `jsondata/sourcedata/rite/roman/calendars/diocesan_groups/it-lazio.json`
- Modify: `src/Enum/JsonData.php` and `JsonDataConstants` (`DIOCESAN_GROUPS_FOLDER`, `DIOCESAN_GROUP_FILE` =
  `…/diocesan_groups/{group_id}.json`), `src/Enum/LitSchema.php` (role `SOURCE`), romamo_it and socaap_it metadata
  `"group": "it-lazio"`, `jsondata/schemas/DiocesanCalendar.json` (`group` described as a group id, pattern
  `^[a-z]{2}(-[a-z0-9]+)+$`), `src/Models/ValidationsPath/CheckableInventory.php` (one checkable item per group file:
  exists/parses/validates)
- Create: `src/Models/RegionalData/DiocesanGroupData.php` (`fromObject()`, properties `id`, `nation`, `labels`,
  `dioceses`), `src/Services/DiocesanGroupRepository.php`
- Test: `phpunit_tests/Models/DiocesanGroupDataTest.php`, `phpunit_tests/Services/DiocesanGroupRepositoryTest.php`

**Interfaces:**

- Produces: group file shape `{ "id": "it-lazio", "nation": "IT", "labels": { "it": "Diocesi del Lazio", "en": "Dioceses of Lazio" }, "dioceses": ["romamo_it", "socaap_it"] }`
  (`labels` keyed like wider regions: `en` plus the languages of the shared locales; validate with `WiderRegionLabels::validate()`
  or a generalised copy).
- Produces: `DiocesanGroupRepository::find(string $id): ?DiocesanGroupData`, `::all(): array<string,DiocesanGroupData>`,
  `::consistencyErrors(DiocesanGroupData $g): list<string>` (member missing; member's `metadata.group` ≠ id; member of
  another nation; no locale shared by all members; a member in two groups), `::sharedLocales(DiocesanGroupData $g): list<string>`
  in the order of the first member's `locales`.

- [ ] **Step 1: Failing tests**: the Lazio file loads; `consistencyErrors()` is empty for it and names each fault for a
  shadow-root group built to break each rule; `sharedLocales()` = `['it_IT']`; the schema rejects `It-Lazio`, an empty
  `dioceses`, a missing `en` label.
- [ ] **Step 2–4:** fail, implement, pass; add the group to the `/validations` inventory and extend
  `CheckableInventorySchemaRoleTest` if it lists schemas.
- [ ] **Step 5: Commit** `feat(data): diocesan groups have their own source file`.

### Task 4: `/calendar/group/{group_id}[/{year}]`

**Files:**

- Modify: `src/Params/CalendarParams.php` (path `group` alongside `nation`/`diocese`; new `?string $DiocesanGroup`;
  unknown id → `NotFoundException` (404); Ambrosian rite with a group → `ValidationException` (400)), `src/Router.php` if
  the rite prefixes are routed there, `src/Handlers/CalendarHandler.php` (group flow), the engine cache key (must include
  the group id), the serializer (`settings.diocesan_group`, and `national_calendar` = the group's nation)
- Create: `src/Models/Calendar/GroupMemberSettingsLayer.php`
- Test: `phpunit_tests/Handlers/CalendarHandlerDiocesanGroupTest.php`, `phpunit_tests/Params/CalendarParamsTest.php`
  (path cases)

**Interfaces:**

- Consumes: `DiocesanGroupRepository` (Task 3), `applyDiocesanCalendar(…, DiocesanLayerMode::BESIDE)` (Task 1),
  `DiocesanLitCalItemMakePatron` beside handling (Task 2).
- Produces: `GroupMemberSettingsLayer::differingTemporale(LiturgicalEventCollection $national, array $memberLitcal): array<string,LiturgicalEvent>`
  — the member's temporale events (keys declared in the Proprium de Tempore) whose date differs from, or is absent in, the
  national calculation, keyed `{diocese_id}_{event_key}`, named "[ Diocese ] " + name. The member's calendar is computed
  in-process with a fresh `CalendarHandler` for `diocese/{id}/{year}`, same `year_type` and locale (the sweep scripts show
  the pattern), only for a member whose effective `epiphany`, `ascension` or `corpus_christi` differs from the nation's.

Flow: load the nation with its settings (no diocesan settings applied) → national calendar as today → for each member in
the group file's order, `applyDiocesanCalendar(member, BESIDE)` → for each member with differing settings, add
`differingTemporale()` beside → for each member whose holy days of obligation differ, a message naming them. Locale:
the request's if it is in `sharedLocales()`, else the first shared locale.

- [ ] **Step 1: Failing tests** (real `it-lazio` where possible; a shadow-root US group of Boston plus a second diocese
  without overrides for the settings cases)
  - `testAGroupIsTheNationalCalendarWithEachMembersCelebrationsBeside`: it-lazio 2025 → every IT national event present
    with its national name; romamo and socaap rows present, prefixed and labelled; `settings.diocesan_group` = `it-lazio`.
  - `testAGroupDisplacesNothing`: a national memorial on the day of a member's feast is still present; no member row
    appears in `suppressed_events`.
  - `testAMembersSolemnityOnANationalSolemnityIsShownBeside` (Review Focus 2): romamo's patron entry beside StsPeterPaulAp.
  - `testTwoMembersWithTheSameCelebrationGiveTwoEntries`.
  - `testAMembersOverriddenEpiphanyIsShownBesideForThatMemberOnly`: the US test group → national Epiphany on the Sunday,
    `boston_us_Epiphany` "[ Boston ] …" on 6 January (or whatever Boston's override gives), Baptism moved with it, nothing
    for the member without overrides.
  - `testALiturgicalYearGroupRequest` (Review Focus 1).
  - `testAnUnknownGroupIs404`, `testAGroupUnderTheAmbrosianRiteIs400` (Review Focus 3).
  - `testAGroupServesExactlyTheMembersItsFileLists` (Review Focus 4, shadow root).
  - `testAnUnsupportedLanguageFallsBackToTheGroupsFirstLocale` (Review Focus 5).
  - `testGroupResponsesValidateAgainstLitCalJsonAndTheXsd` and ICS output has unique UIDs.
- [ ] **Step 2: Run and see them fail.**
- [ ] **Step 3: Implement** params, flow, settings layer, cache key, serializer; `LitCal.json` and
  `LiturgicalCalendar.xsd` gain `settings.diocesan_group`.
- [ ] **Step 4: Tests; add a golden master case `group-it-lazio-2025`** to `CalendarGoldenMasterTest`'s case list and
  generate it; existing fixtures must not change in this task.
- [ ] **Step 5: Commit** `feat(calendar): serve a diocesan group at /calendar/group/{group_id}`.

### Task 5: Discovery, OpenAPI and documentation

**Files:**

- Modify: `src/Services/CalendarMetadataProvider.php` (`buildDiocesanCalendarData()`: `group` = resolved label,
  `group_id` = id; `diocesan_groups` built from `DiocesanGroupRepository`: `id`, `nation`, `label`, `group_name`
  (= label, deprecated), `dioceses`), `src/Models/Metadata/MetadataDiocesanGroupItem.php`,
  `MetadataDiocesanCalendarItem.php`, `MetadataCalendars.php`, `jsondata/schemas/LitCalMetadata.json`,
  `jsondata/schemas/openapi.json` (`/calendar/group/{group_id}`, `/calendar/group/{group_id}/{year}` and the `/roman/`
  aliases if the other paths have them; the `diocesan_group` setting), `CLAUDE.md` (groups paragraph under Data Sources;
  `makePatron` for dioceses)
- Test: `phpunit_tests/Services/CalendarMetadataProviderTest.php` (or the existing metadata handler test)

- [ ] **Step 1: Failing tests**: `/calendars` with `Accept-Language: en` → `diocesan_groups[0]` has `id` `it-lazio`,
  `nation` `IT`, `label` "Dioceses of Lazio", `group_name` "Dioceses of Lazio", `dioceses` both ids; with `it` → label
  "Diocesi del Lazio"; romamo's `diocesan_calendars` item has `group` = the label and `group_id` = `it-lazio`.
- [ ] **Step 2–4:** fail, implement, pass; `composer lint:openapi`, `composer lint:jsondata`, markdownlint.
- [ ] **Step 5: Commit** `feat(metadata): announce diocesan groups by id and label`.

### Task 6: Follow-up issues

- [ ] Open issues (body ending with the session footer) for: writing groups through `/data` (PUT/PATCH/DELETE) and RBAC
  for groups; components-js and components-php (`CalendarSelect` groups, `group_id`); Frontend; UTI (group calendars in
  `/validations` runs). List them in the PR body.
