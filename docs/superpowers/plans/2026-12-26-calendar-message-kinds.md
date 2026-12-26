# Calendar message kinds (#1303) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every message of a `/calendar` response becomes `{text, kind, date?, event_keys}`, written by the code that
emits it, in JSON, YAML and XML, and the Ambrosian liturgical year crops its dated messages like the Roman one.

**Architecture:** A `CalendarMessage` value object and a `MessageKind` enum replace the strings in every message sink
(`CalendarHandler::$Messages`, the temporale and precedence contexts, `LiturgicalEventCollection`'s vigil messages).
The handler's `$datedMessages` index map goes: date and the "added" key travel in the object. Serialization goes
through `jsonSerialize()`; the XML converter and the XSD learn the new element.

**Tech Stack:** PHP 8.4, PHPUnit 12, PHPStan level 10, JSON Schema (`LitCal.json`), XSD, `openapi.json`.

**Spec:** `docs/superpowers/specs/2026-12-26-calendar-message-kinds-design.md` (approved 2026-12-26). Read it first:
the kind table, the family-to-kind guide, the *Dates* and *Event keys* rules are there and are not repeated here.

## Global Constraints

- Work only in `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-1303`, branch `feat/message-kinds-1303`.
- Kind values, exactly: `added`, `moved`, `suppressed`, `reinstated`, `coinciding`, `grade_changed`, `renamed`,
  `not_applied`, `settings`, `data_issue`, `info`.
- JSON shape: `text` (string), `kind` (string), `date` (RFC 3339 `Y-m-d\TH:i:sP`, UTC, only when not null),
  `event_keys` (list of strings, `[]` when empty, no duplicates, the celebration the message is about first).
- No msgid changes, except removing "Found Missals for region %1$s: %2$s." (both sites) and "Found a sanctorale data
  file for %s".
- A kind or key is never derived from the message text in `src/`. (Tests may match English text.)
- Commits are signed and pass the hooks; never `--no-verify`. Trailer:
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` then
  `Claude-Session: https://claude.ai/code/session_01MsFmrEgx7tnM5Ra7ZiGBRa`.
- Golden masters are regenerated only with `rm -rf engineCache && vendor/bin/phpunit --group golden-master-generate`,
  and every regeneration's diff is read before committing.
- `composer analyse` and `composer lint` pass at the end of every task.
- Never mutate `jsondata/` in a test: use `ShadowProjectRootTrait`.

## Review Focus

1. A message withdrawn by `withdrawSupersededDayMessages()` after a row rollback (`array_slice` on `$messageMark`) must
   not resurrect or remove the wrong message → pinned by the rollback test in Task 3.
2. A liturgical year whose first-year message has the same object as a second-year message (cloned calendars) must not
   duplicate or lose messages when merged → pinned by the liturgical-year count test in Task 3.
3. An Accept-Language other than English: `kind`, `event_keys` and `date` are identical across locales, only `text`
   differs → pinned by the locale-invariance test in Task 4.
4. A group calendar member's message names `{diocese_id}_{event_key}`, not the bare key → pinned by the invariant test
   in Task 4 (group case).
5. XML of a message with `&`, `<` or quotes in its HTML text stays well-formed and validates → pinned by the XML test
   in Task 2.

---

### Task 1: Baseline golden master for the Ambrosian liturgical year

**Files:**

- Modify: `phpunit_tests/Support/GoldenMaster.php` (matrix, after `ambrosian-2025`)
- Create: `phpunit_tests/fixtures/golden-master/ambrosian-2025-litur.json`

**Interfaces:** Produces the fixture later tasks regenerate and diff.

- [ ] **Step 1:** Add the matrix entry `label: 'ambrosian-2025-litur'`, `uri: '/calendar/ambrosian/2025?year_type=LITURGICAL'`,
  `headers: ['Accept' => 'application/json']`, `pathParams: ['2025']`, `rite: Rite::AMBROSIAN`.
- [ ] **Step 2:** Run `vendor/bin/phpunit --filter ambrosian-2025-litur phpunit_tests/Handlers/CalendarGoldenMasterTest.php`.
  Expected: FAIL (fixture missing).
- [ ] **Step 3:** Regenerate golden masters. Expected: only the new file appears in `git status`.
- [ ] **Step 4:** Rerun Step 2's command. Expected: PASS.
- [ ] **Step 5:** Commit `test: golden master for the Ambrosian liturgical year 2025`.

### Task 2: `MessageKind` and `CalendarMessage`, and their serialization

**Files:**

- Create: `src/Enum/MessageKind.php`, `src/Models/Calendar/CalendarMessage.php`
- Modify: `src/Utilities.php` (`convertArray2XML()`, the `messages` branch)
- Test: `phpunit_tests/Models/Calendar/CalendarMessageTest.php`

**Interfaces — Produces:**

- `enum MessageKind: string` with the eleven cases (`ADDED = 'added'`, …, `GRADE_CHANGED = 'grade_changed'`,
  `NOT_APPLIED = 'not_applied'`, `DATA_ISSUE = 'data_issue'`, …), using `EnumToArrayTrait` like the other enums.
- `final class CalendarMessage implements \JsonSerializable`:
  - `__construct(public readonly MessageKind $kind, public readonly string $text, ?DateTime $date = null,
    array $eventKeys = [], public readonly ?string $appliesWhile = null)`; stores a clone of `$date` as
    `public readonly ?DateTime $date`, and `public readonly array $eventKeys` (`list<string>`, de-duplicated, order
    kept).
  - `jsonSerialize(): array{text:string,kind:string,date?:string,event_keys:list<string>}`.
- `Utilities::convertArray2XML()` turns each item of `messages` (now an associative array after the JSON round trip)
  into the `<Message idx kind date><Text/><EventKeys><Key idx/></EventKeys></Message>` of the spec.

- [ ] **Step 1: Write the failing tests** `CalendarMessageTest`:
  - `testSerializesWithoutDate`: `new CalendarMessage(MessageKind::INFO, 'x')` → `json_encode` gives exactly
    `{"text":"x","kind":"info","event_keys":[]}`.
  - `testSerializesDateInUtcRfc3339`: date `2027-03-22` (Europe/Vatican midnight as the engine builds them) →
    `"date":"2027-03-22T00:00:00+00:00"`.
  - `testEventKeysAreDeduplicatedInOrder`: keys `['StJoseph','Lent4','StJoseph']` → `["StJoseph","Lent4"]`.
  - `testTheAddedKeyIsNotSerialized`: `appliesWhile: 'X'` → no `X` anywhere in the JSON.
  - `testXmlMessageElement`: build an array whose `messages` holds the `jsonSerialize()` of a message with text
    `<a href="u?a=1&b=2">"q"</a>`, kind `moved`, a date and keys `['A','B']`, run `convertArray2XML` into a
    `<LiturgicalCalendar>` root; assert `Message[@idx="0"][@kind="moved"][@date]`, `Text` equals the text,
    `EventKeys/Key[@idx="1"]` is `B`; and a message without date has no `date` attribute and an empty `EventKeys`.
- [ ] **Step 2:** Run `vendor/bin/phpunit phpunit_tests/Models/Calendar/CalendarMessageTest.php`. Expected: FAIL
  (classes missing).
- [ ] **Step 3:** Implement the enum, the class and the XML branch. The date is serialized from a UTC clone, the way
  `litcal` dates are (find their serializer in `LiturgicalEvent` and reuse its format).
- [ ] **Step 4:** Rerun. Expected: PASS. `composer analyse` clean.
- [ ] **Step 5:** Commit `feat: a calendar message with a kind, a date and event keys (#1303)`.

### Task 3: Every sink holds `CalendarMessage`; every site gives its kind and date; schemas follow

**Files:**

- Modify: `src/Handlers/CalendarHandler.php` (all ~88 sites; `$Messages`, `$datedMessages`, `$supersededMessages`,
  `addDatedMessage()`, `cropDatedMessages()`, `datedMessageApplies()`, `withdrawSupersededDayMessages()`, the row
  rollback near `$messageMark`, `prepareResponseBody()`, the liturgical-year merges)
- Modify: `src/Models/Calendar/Temporale/TemporaleContext.php`, `src/Models/Calendar/Precedence/PrecedenceContext.php`,
  `src/Models/Calendar/Precedence/AmbrosianPrecedenceResolver.php`, every engine calling `addMessage()`,
  `src/Models/Calendar/LiturgicalEventCollection.php` (`$Messages`, `getMessages()`, `addVigilMessage()`)
- Modify: `jsondata/schemas/LitCal.json`, `jsondata/schemas/LiturgicalCalendar.xsd`, `jsondata/schemas/openapi.json`
- Modify: every test reading `messages` as strings (`command grep -rln "messages" phpunit_tests`; 28 files)
- Test: `phpunit_tests/Handlers/CalendarMessageKindsTest.php`, `phpunit_tests/Schemas/MessageKindSchemaParityTest.php`
- Regenerate: golden masters

**Interfaces:**

- Consumes: Task 2's `CalendarMessage`, `MessageKind`.
- Produces:
  - `CalendarHandler::message(MessageKind $kind, string $text, ?DateTime $date = null, array $eventKeys = [],
    ?string $appliesWhile = null): void` — the only way the handler adds a message; `addDatedMessage()` is removed.
  - `CalendarHandler::$Messages: list<CalendarMessage>`; `$datedMessages` removed;
    `$supersededMessages: array<string, list<CalendarMessage>>`.
  - `cropDatedMessages(LiturgicalEventCollection $cal, list<CalendarMessage> $messages, ?DateTime $from = null,
    ?DateTime $until = null): list<CalendarMessage>` — crops every message with a date, by `datedMessageApplies()`
    rewritten to take a `CalendarMessage` (its `appliesWhile` replaces the old `key`).
  - `TemporaleContext::addMessage(...)` and `PrecedenceContext::addMessage(...)` with `message()`'s parameters; their
    sinks are `array<CalendarMessage>` by reference.
  - `LiturgicalEventCollection::getMessages(): list<CalendarMessage>`; `addVigilMessage(LiturgicalEvent $litEvent,
    MessageKind $kind, string $message)` dates it by the celebration as today.

- [ ] **Step 1: Write the failing tests.**
  - `CalendarMessageKindsTest::testEveryMessageOfTheMatrixHasTheKindOfItsFamily` — data provider over
    `GoldenMaster::MATRIX` (English, built like `CalendarLiturgicalYearMessagesTest::messages()`); for each message,
    `strip_tags($m->text)` is matched against the spec's family guide, written in the test as an ordered list of
    `[regex, kind]` (first match wins; "would have been transferred … however it is suppressed" before "transferred");
    a message matching no pattern fails the test with its text, so every family is accounted for.
  - `testEveryKindButDataIssueAndNotAppliedAppearsInTheMatrix` — the union of kinds over the matrix contains every
    `MessageKind` except `DATA_ISSUE` and `NOT_APPLIED`.
  - `testAnInvalidStrtotimeIsADataIssue` — with `ShadowProjectRootTrait`, give an existing diocesan calendar a
    `createNew` row with `strtotime: "not a date expression"` and key `TestBadStrtotime`; the response has one message
    with kind `data_issue` naming `TestBadStrtotime` in `event_keys`.
  - `testARowThatCannotApplyThisYearIsNotApplied` — extend the existing "was not added to the calendar" assertion in
    `CalendarHandlerProperPrecedenceTest` to assert kind `not_applied`.
  - `testARolledBackRowLeavesTheOtherMessagesIntact` — in the test that already exercises the rollback
    (`command grep -rn "messageMark\|rolled back\|applied again" phpunit_tests` to find it), assert the message count
    and kinds before and after are those of the fixture.
  - `testALiturgicalYearKeepsEachMessageOnce` — `general-2025-litur`: no two messages have the same text and date.
  - `testYamlMessagesEqualJsonMessages` — `general-2025` as YAML (`Accept: application/yaml`) parses to the same
    `messages` as the JSON response.
  - `MessageKindSchemaParityTest` — the `kind` enum of `LitCal.json#/definitions/CalendarMessage` and the XSD's `kind`
    enumeration both equal `MessageKind::values()`.
- [ ] **Step 2:** Run the two new test files. Expected: FAIL (messages are strings).
- [ ] **Step 3:** Convert the sinks and the bookkeeping (Interfaces above). Withdrawing removes the message from
  `$Messages` by identity (`array_search(..., true)` then `array_splice`); the `''` filter in `prepareResponseBody()`
  goes; the rollback slices `$Messages` only.
- [ ] **Step 4:** Convert every site to `message()` / `addMessage()` with its kind by the spec's table, the date it was
  dated with (`addDatedMessage($date, $key, …)` → `message($kind, …, $date, [], $key)`), no keys yet. Remove the three
  log-line sites. Commit sites in a few commits by region of the file.
- [ ] **Step 5:** Schemas: `LitCal.json` (`definitions/CalendarMessage`, `messages.items.$ref`, example updated),
  `LiturgicalCalendar.xsd` (`Message` with `Text`, `EventKeys`, attributes `idx`, `kind` as an enumeration, optional
  `date` as `xs:dateTime`), then `php scripts/generate-openapi-xml.php --write`; update any other `messages`
  description in `openapi.json`. Run `composer lint:jsondata` and `composer lint:openapi`.
- [ ] **Step 6:** Update the existing tests that read messages as strings to read `text`.
- [ ] **Step 7:** Regenerate golden masters; read the diff: only the new shape and the dropped log lines.
- [ ] **Step 8:** Run `composer test:isolated > <workspace>/t3.log 2>&1; echo $?`. Expected: 0 failures (the one known
  `ExecuteValidationTest` failure outside the isolated runner does not apply here).
- [ ] **Step 9:** Commit the schema, test and fixture changes.

### Task 4: `event_keys` at every site

**Files:**

- Modify: `src/Handlers/CalendarHandler.php`, `src/Models/Calendar/Precedence/AmbrosianPrecedenceResolver.php`, the
  temporale engines, `src/Models/Calendar/LiturgicalEventCollection.php`
- Test: `phpunit_tests/Handlers/CalendarMessageEventKeysTest.php`
- Regenerate: golden masters

**Interfaces:** Consumes Task 3's `message()` / `addMessage()` `$eventKeys` parameter. Keys follow the spec's *Event
keys* rules exactly, including the three exceptions (superseded generated weekdays, "no vigil", data issues).

- [ ] **Step 1: Write the failing tests** `CalendarMessageEventKeysTest`:
  - `testEveryKeyCanBeFound` — over `general-2025`, `nation-IT-2025`, `diocese-boston-2025`, `group-it-lazio-2025`,
    `ambrosian-2025`, `general-2025-litur`: every message whose kind is not `data_issue` has a non-empty `event_keys`
    unless its kind is `settings` or `info`, and every key is in that calendar's `litcal`, or its `/events` (call
    `EventsHandler` in-process with the matching path; for the group, the nation's and each member diocese's, with
    the `{diocese_id}_` prefix removed), or is a generated weekday key (Advent weekdays before 17 December, weekdays
    after Epiphany: match the key patterns `FerialEventNameGenerator` produces).
  - `testATransferNamesTheCelebrationThenWhatItMakesRoomFor` — general 2023: the message about St Joseph's transfer
    has kind `moved`, `event_keys[0]` is St Joseph's key and `event_keys[1]` the key of the Sunday of Lent on 19 March
    2023, `date` `2023-03-20T00:00:00+00:00`.
  - `testASupersededSundayNamesItselfThenTheFeast` — general 2023: "Dominica XVIII" message, kind `suppressed`, keys
    `[<that Sunday's key>, <Transfiguration's key>]`, date `2023-08-06T00:00:00+00:00`.
  - `testCoincidingMemorialsNameBoth` — extend `CalendarHandlerPatronGradeTest::assertObligatoryMemorialsOfOneDayReduced()`:
    each reduction message has kind `coinciding` and `event_keys` `[first key, that key]`.
  - `testKindKeysAndDateDoNotDependOnTheLocale` — `nation-IT-2025` in `en` and `it`: the lists of
    `[kind, event_keys, date]` are identical.
- [ ] **Step 2:** Run it. Expected: FAIL (keys empty).
- [ ] **Step 3:** Give each site its keys, from the variables it already holds.
- [ ] **Step 4:** Rerun; regenerate golden masters; read the diff: only `event_keys` change.
- [ ] **Step 5:** `composer test:isolated`, `composer analyse`, `composer lint`. Commit.

### Task 5: Engine messages dated; the Ambrosian liturgical year crops

**Files:**

- Modify: `src/Models/Calendar/Precedence/AmbrosianPrecedenceResolver.php`, the temporale engines,
  the undated `message()` sites about one celebration on one day in `CalendarHandler.php`,
  `CalendarHandler::ambrosianCalendarResponse()`
- Test: `phpunit_tests/Handlers/CalendarLiturgicalYearMessagesTest.php`
- Regenerate: golden masters

**Interfaces:** Consumes `cropDatedMessages()` from Task 3; `ambrosianCalendarResponse()` follows the shape of
`romanCalendarResponse()`'s crop-and-merge, using the Ambrosian liturgical year's first day as the boundary.

- [ ] **Step 1: Write the failing tests** in `CalendarLiturgicalYearMessagesTest`:
  - `testTheAmbrosianLiturgicalYearKeepsOnlyTheMessagesAboutItsOwnDays` — `/calendar/ambrosian/2025?year_type=LITURGICAL`:
    every message with a `date` lies within the liturgical year (from the first day of Ambrosian Advent 2024 to the
    day before that of 2025, read from the response's own first and last `litcal` dates).
  - `testTheAnticipationOfStAmbroseIsCroppedWithItsDay` — the message about St Ambrose anticipated to Saturday
    6 December 2025 is in Ambrosian liturgical year 2026 and not in 2025.
  - `testEveryAmbrosianPrecedenceMessageHasADate` — `ambrosian-2025`: every message emitted by the precedence resolver
    (kinds `moved`, `suppressed`, `coinciding`) has a `date`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Date the engine messages and the undated one-day sites by the spec's *Dates* rule; give
  `ambrosianCalendarResponse()` the crop and merge.
- [ ] **Step 4:** Rerun; regenerate golden masters; read the diff: dates added, and messages outside the liturgical
  year gone from `ambrosian-2025-litur` and `general-2025-litur`/`nation-FR-2026-litur` only where newly dated.
- [ ] **Step 5:** `composer test:isolated`, `composer analyse`, `composer lint`. Commit.

### Task 6: Documentation

**Files:** `CLAUDE.md` (the `messages` line under *Frontend Architecture → Response Schema Pattern* in the workspace file
is outside this repo: leave it), `README.md` if it describes `messages`, `jsondata/schemas/LitCal.json` description of
`messages`.

- [ ] **Step 1:** `command grep -rn "messages" README.md CLAUDE.md docs/*.md` and update every description of the
  response's messages to the object shape, naming the kinds; add a short paragraph to the API `CLAUDE.md` saying a
  message's kind and keys are given by the code that writes it, via `message()`.
- [ ] **Step 2:** `composer lint:md`. Expected: clean. Commit.
