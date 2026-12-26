# Saints' names by Missal edition, and curator notes — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The Italian national calendar names saints as the 1983 Missal prints them before 2020-11-29, and liturgical
events carry curator notes of the edition in use (first: St Paul Miki, 2020 Missal).

**Architecture:** A small service reads, for a national calendar, the ordered list of its Missal editions, works out
which edition is in use on a date, and serves that edition's name overrides and notes from plain JSON files outside
`i18n/`. `CalendarHandler::loadPropriumDeSanctisData()` applies the overrides right after the Weblate names, so decrees
and calendar layers still win. Notes are attached to the final events and serialized in every format.

**Tech Stack:** PHP 8.4, PHPUnit 12, PHPStan level 10, phpcs; JSON Schema draft as used in `jsondata/schemas/`.

**Spec:** `docs/superpowers/specs/2026-12-26-missal-edition-names-and-notes-design.md`

## Global Constraints

- Saints only; national calendars (and diocesan calendars of that nation) only; the General Roman Calendar in any
  language must not change.
- No new file under any `i18n/` folder (Weblate components must not change).
- `IT_2020` is in use from **2020-11-29**; the 1983 overrides apply to events dated before it, including years before
  1983.
- Order: Weblate name → edition override → decrees → wider region / national / diocesan rows. A calendar layer that
  renames an event replaces the override.
- An override entry is a string, or `{ "name": string, "until": "YYYY-MM-DD" }` (canonization date; from that date the
  current name applies).
- A note: `event_key`, `kind` (`name_differs_from_missal`), `printed`, `text` (edition's language), `source`
  (`label` always, `register_id` when known).
- Names after 2020-11-29 stay byte-identical; `nation-IT-2023`, `nation-IT-2025`, the Italian diocesan and group
  fixtures may only gain `notes`; the general fixtures do not move.
- The layout must work for another nation by adding data and an edition start date only.
- Never `--no-verify`; commits SSH-signed; quoted heredocs for commit messages.

## Review Focus

1. A `year_type=LITURGICAL` request for 2021: Advent 2020 is computed in the second pass (`Year - 1` = 2020); events
   from 29 Nov 2020 carry current names, events before carry overrides. Test in Task 3.
2. A diocesan calendar of Italy before 2020 (`/calendar/diocese/romamo_it/2019`) gets the overrides like the nation.
   Test in Task 3.
3. An Italian national request in a locale with no override file, or a nation with no overrides at all (US 2019),
   behaves exactly as today. Test in Task 3.
4. An override for an event a decree renames in the same period (Doctor title, e.g. a 2012/2015 Doctor decree, or
   any `setProperty name`) — the decree's name shows. Test in Task 3.
5. XML output with notes validates against `LiturgicalCalendar.xsd`, and the ICS DESCRIPTION stays RFC 5545-escaped.
   Test in Task 4.

---

### Task 1: Edition periods, overrides and notes service

**Files:**

- Modify: `src/Enum/RomanMissal.php` (in-use dates next to `$yearLimits`)
- Create: `src/Services/MissalEditions/MissalEditionData.php`
- Create: `jsondata/schemas/MissalNameOverrides.json`, `jsondata/schemas/MissalNotes.json`
- Test: `phpunit_tests/Services/MissalEditions/MissalEditionDataTest.php`, fixtures under
  `phpunit_tests/fixtures/missal-editions/`

**Interfaces:**

- Produces:
  - `RomanMissal::getInUseFrom(string $missal_id): \DateTimeImmutable` — the date from which an edition is in use.
    Table: `IT_2020 => '2020-11-29'`; any edition not in the table falls back to 1 January of its `since_year`. UTC.
  - `RomanMissal::getEditionFolder(string $missal_id): string` — `JsonData::MISSALS_FOLDER->path() .
    '/propriumdesanctis_' . $missal_id`, for national editions (throws `ValidationException` for `EDITIO_TYPICA_*`).
  - `final class MissalEditionData`:
    - `__construct(array $missals, string $locale, ?string $baseFolder = null)` — `$missals` is the national calendar's
      ordered `metadata.missals` list; `$baseFolder` overrides `getEditionFolder()`'s parent for tests.
    - `editionOn(\DateTimeImmutable $date): ?string` — the listed edition whose period contains the date. An edition's
      period runs from its `getInUseFrom()` (the first listed edition: from the beginning of time) to the next listed
      edition's `getInUseFrom()`, exclusive.
    - `overrideName(string $eventKey, \DateTimeImmutable $date): ?string` — null when the edition in use on the date
      is the last listed one (the current edition = Weblate), when its `name_overrides/<locale>.json` is missing, when
      the key is absent, or when the entry's `until` is on or before the date.
    - `notes(string $eventKey, \DateTimeImmutable $date): list<EventNote>` (`EventNote` from Task 4; in this task
      return the decoded note rows as `list<array{event_key:string,kind:string,printed:string,text:string,source:array{label:string,register_id?:string}}>`
      and let Task 4 switch the return type) — from `<edition folder>/notes/<locale>.json` of the edition in use.
    - Files are read at most once per instance; a missing file is "no data", a malformed one throws.
- File formats (the two schemas pin them):
  - `name_overrides/<locale>.json`: object, event key → string | `{ "name": string, "until": "YYYY-MM-DD" }`.
  - `notes/<locale>.json`: array of notes as in Global Constraints.

- [ ] **Step 1: Write the failing tests** — fixtures: a base folder with `propriumdesanctis_IT_1983/name_overrides/it_IT.json`
  holding `"StA": "Nome 1983"` and `"StB": {"name": "Beato B", "until": "1984-05-06"}`, and
  `propriumdesanctis_IT_2020/notes/it_IT.json` holding one note for `StsPaulMiki`. Tests:
  - `testEditionOnTheSwitchDate`: `editionOn(2020-11-28) === 'IT_1983'`, `editionOn(2020-11-29) === 'IT_2020'`,
    `editionOn(1975-01-01) === 'IT_1983'`.
  - `testOverrideOnlyBeforeTheCurrentEdition`: `overrideName('StA', 2019-06-01) === 'Nome 1983'`,
    `overrideName('StA', 2020-11-29) === null`.
  - `testOverrideEndsOnTheCanonization`: `overrideName('StB', 1984-05-05) === 'Beato B'`,
    `overrideName('StB', 1984-05-06) === null`.
  - `testNoFileMeansNoData`: locale `en_US` → `overrideName('StA', …) === null`, `notes(…) === []`.
  - `testNotesBelongToTheEditionInUse`: `notes('StsPaulMiki', 2021-02-06)` has one row; on 2019-02-06, none.
  - `testInUseFrom`: `RomanMissal::getInUseFrom('IT_2020')` is 2020-11-29; `getInUseFrom('US_2011')` is 2011-01-01.
  - Schema tests: the fixture files validate against the two new schemas (follow the existing
    `phpunit_tests/Schemas/*SchemaTest.php` pattern).
- [ ] **Step 2: Run** `vendor/bin/phpunit --no-coverage phpunit_tests/Services/MissalEditions` — expect failures
  (class missing).
- [ ] **Step 3: Implement** the enum methods, the service and the two schemas.
- [ ] **Step 4: Run** the same tests plus `phpunit_tests/Enum/RomanMissalTest.php` and `phpunit_tests/Schemas` — PASS;
  `composer analyse`, `composer lint` clean. If `CheckableInventoryTest`, `SourceDataSchemaResolverTest` or the
  health schema tests enumerate source files by folder, register the new file kinds there.
- [ ] **Step 5: Commit** (`feat: missal edition periods, name overrides and notes (#1262, #1270)`).

### Task 2: Source the 1983 names

**Files:**

- Create: `jsondata/sourcedata/rite/roman/missals/propriumdesanctis_IT_1983/name_overrides/it_IT.json`
- Create (scratchpad, not committed): a review list for the user

**Interfaces:**

- Consumes: the file format of Task 1.
- Produces: the override data Task 3's golden masters capture.

- [ ] **Step 1: Extract** the Proper of Saints headings from
  `/mnt/c/Users/johnr/Documents/LitCal/Roman Missals/Messale Romano - edizione 1973 - ristampa 2015x .pdf` (2nd ed.
  1983) with `pdftotext`, page by page, keeping page numbers.
- [ ] **Step 2: Compare** each heading with the current Italian name of the same event key (from
  `propriumdesanctis_1970/i18n/it.json`, `propriumdesanctis_2002/i18n/it.json`, `propriumdesanctis_2008/i18n/it.json`
  and `propriumdesanctis_IT_1983/i18n/it_IT.json`), matching by date and person, never by first name alone (the
  `StLouis` trap of #1300). Record only real wording differences; check each against the page image
  (`pdftoppm -f N -l N -r 150`).
- [ ] **Step 3: Canonizations** — for each event of the edition whose saint was canonized after 1983 and before
  2020-11-29 (at least Andrew Kim and companions, Lawrence Ruiz and companions, Andrew Dung-Lac and companions), add a
  `{ "name": "<beati … name>", "until": "<canonization date>" }` entry, the date checked against the canonization
  decree or the Vatican's record.
- [ ] **Step 4: Stop for the user** — list every override (event key, current name, 1983 name, page) and every unclear
  reading in one file, send it to the user, and wait for their review before committing.
- [ ] **Step 5: Validate** the file against `MissalNameOverrides.json`, then commit
  (`data: Italian 1983 Missal names where they differ from the current wording (#1262)`).

### Task 3: Apply the overrides in the engine

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (`loadPropriumDeSanctisData()`, ~2004–2072)
- Modify: `phpunit_tests/Support/GoldenMaster.php`; create fixtures `nation-IT-2019`, `nation-IT-2021-litur`,
  `diocese-romamo-2019`
- Test: `phpunit_tests/Handlers/CalendarMissalEditionNamesTest.php`

**Interfaces:**

- Consumes: `MissalEditionData` (Task 1), the data (Task 2).
- Produces: nothing new for later tasks; `CalendarHandler` keeps one `?MissalEditionData` per request, built when
  `NationalData` is loaded (null for the General Roman Calendar and for nations without editions).

- [ ] **Step 1: Write the failing tests** (handler-level, like `CalendarRequestHeadersCacheTest`):
  - `testItalyBefore2020UsesThe1983Name`: a key from Task 2's file, `/calendar/nation/IT/2019` → the 1983 name.
  - `testItalyFromAdvent2020UsesTheCurrentName`: the same key in a year ≥ 2021 → the Weblate name.
  - `testLiturgicalYear2021SwitchesOnTheFirstSundayOfAdvent`: `/calendar/nation/IT/2021?year_type=LITURGICAL` — an
    event dated 29 Nov–31 Dec 2020 with an override (pick one from Task 2's data; if none falls there, use a fixture
    base folder) carries the current name.
  - `testDioceseOfItalyFollowsTheNation`: `/calendar/diocese/romamo_it/2019` → the 1983 name.
  - `testGeneralCalendarInItalianIsUnchanged`: `/calendar/2019` with `Accept-Language: it` → the Weblate name.
  - `testDecreeStillWins`: an event a decree renames before 2020 (a Doctor decree from `decrees.json`, with an
    override entry added through a fixture base folder) → the decree's name.
  - `testNationWithoutOverridesIsUnchanged`: `/calendar/nation/US/2019` equals today's output for a sampled key.
- [ ] **Step 2: Run** — expect the Italian tests to fail.
- [ ] **Step 3: Implement** — after `setNames($i18nData)`, when the service exists, for each event of
  `$this->missalsMap[$missal]` build its date from `CalendarParams->Year` and the event's month/day and replace the
  name with `overrideName()` when it returns a string.
- [ ] **Step 4: Golden masters** — add the three new cases to the matrix, generate them
  (`vendor/bin/phpunit --no-coverage --group golden-master-generate phpunit_tests/Handlers/CalendarGoldenMasterGenerateTest.php`),
  and confirm with `git diff --stat` that no existing fixture changed.
- [ ] **Step 5: Run** the new test, `CalendarGoldenMasterTest`, `FerialEventNameGeneratorConsistencyTest`,
  `EventsHandlerTest`, `composer analyse`, `composer lint` — PASS.
- [ ] **Step 6: Commit** (`feat: Italian calendars before Advent 2020 follow the 1983 Missal's names (#1262)`).

### Task 4: Curator notes in the output

**Files:**

- Create: `src/Enum/EventNoteKind.php`, `src/Models/Calendar/EventNote.php`
- Create: `jsondata/sourcedata/rite/roman/missals/propriumdesanctis_IT_2020/notes/it_IT.json`
- Modify: `src/Models/Calendar/LiturgicalEvent.php`, `src/Handlers/CalendarHandler.php` (attach; ICS ~7936–7994),
  `src/Utilities.php` (`NON_EVENT_KEYS`, item element), `jsondata/schemas/LitCal.json` (both event definitions),
  `jsondata/schemas/LiturgicalCalendar.xsd`, `jsondata/schemas/openapi.json` (regenerated)
- Test: `phpunit_tests/Handlers/CalendarEventNotesTest.php`; existing XSD/OpenAPI tests

**Interfaces:**

- Consumes: `MissalEditionData::notes()` (Task 1), switched to return `list<EventNote>`.
- Produces:
  - `enum EventNoteKind: string { case NAME_DIFFERS_FROM_MISSAL = 'name_differs_from_missal'; }`
  - `final readonly class EventNote implements \JsonSerializable` — `kind`, `text`, `sourceLabel`, `?sourceRegisterId`,
    `missal`; serializes as `{ "kind", "text", "source": { "label", "register_id"? }, "missal" }`.
  - `LiturgicalEvent::addNote(EventNote $note): void`; `notes` serialized only when not empty.

- [ ] **Step 1: The note** — `propriumdesanctis_IT_2020/notes/it_IT.json`, one note: `event_key` `StsPaulMiki`,
  `printed` `"Santi Paolo Miki, presbitero, e compagni, martiri"`, `source.register_id` `N1969-047-p89-1`,
  `source.label` `"Notitiae 5 (1969), n. 47, p. 303"`, `text` drafted in Italian (the Missal prints "presbitero"; the
  1969 corrigendum to the *Calendarium Romanum* deletes it). Show the text to the user before committing.
- [ ] **Step 2: Write the failing tests**:
  - `testPaulMikiCarriesTheNoteFrom2021`: `/calendar/nation/IT/2025`, event `StsPaulMiki` has exactly that note
    (kind, text, source label and register id, missal `IT_2020`).
  - `testNoNoteBeforeTheEdition`: `/calendar/nation/IT/2019` → no `notes` key on `StsPaulMiki`.
  - `testNoNoteOutsideItaly`: `/calendar/2025` in Italian and `/calendar/nation/US/2025` → no `notes`.
  - `testXmlWithNotesValidates`: IT 2025 as XML validates against `LiturgicalCalendar.xsd` and holds
    `<Notes><Note …>`.
  - `testIcsDescriptionCarriesTheNote`: IT 2025 as ICS, the Paul Miki VEVENT's DESCRIPTION ends with the escaped note
    text.
- [ ] **Step 3: Run** — expect failures.
- [ ] **Step 4: Implement** — attach notes once all layers are applied (after both passes of a LITURGICAL request,
  before serialization), to each event by its key and date; schemas, XSD (`Notes` minOccurs 0, repeated `Note`),
  XML serializer, ICS DESCRIPTION and `X-ALT-DESC`; regenerate the OpenAPI XML component
  (`php scripts/generate-openapi-xml.php --write`).
- [ ] **Step 5: Golden masters** — regenerate; the only diffs allowed are added `notes` on `StsPaulMiki` in Italian
  fixtures dated after 2020-11-29. Check with `git diff` before committing.
- [ ] **Step 6: Run** the new tests, `phpunit_tests/Schemas`, `CalendarGoldenMasterTest`, `composer analyse`,
  `composer lint`, `composer lint:openapi` — PASS.
- [ ] **Step 7: Commit** (`feat: curator notes on liturgical events, first for St Paul Miki (#1270)`).

### Task 5: Finish

- [ ] **Step 1:** Document the two data files in the missals folder's README (or the nearest existing doc on Missal
  data), and add a CHANGELOG entry.
- [ ] **Step 2:** `composer test:quick` (environmental failures needing a server on :8001 are expected locally),
  `composer analyse`, `composer lint`, `composer lint:md`.
- [ ] **Step 3:** Push and open the PR against `development` (closes #1262 part 1 and #1270), then wait for CodeRabbit
  with the waiting-for-coderabbit-reviews skill.
