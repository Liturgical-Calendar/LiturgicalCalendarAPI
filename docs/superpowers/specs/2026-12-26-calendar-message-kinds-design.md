# Calendar message kinds (#1303) — design

## Intent

Each message in a `/calendar` response says what kind of message it is and which celebrations it is about, so that a
client can filter messages without parsing a translated sentence: all the transfers of a year, everything about the
Annunciation, only the problems found in the source data. This is a breaking change to the response, made once, for
the v6.0 milestone. Our own clients are the only real consumers and are updated in step.

## Goals

- Every message is an object `{text, kind, date?, event_keys}` in JSON and YAML, and the matching element in XML.
- `kind` comes from one closed enum, the same in PHP, `LitCal.json`, the XSD and `openapi.json`.
- `event_keys` names the celebrations the message is about, and is always present.
- `date` is present exactly when the message is about one day.
- The code that writes a message names its kind and keys; nothing infers them afterwards.

## Non-goals

- No change to the wording of any message except the dropped log lines (below). Translations are untouched.
- No change to which messages a calendar gives, beyond the dropped log lines and the cropping rule under *Dates*.
- No transitional format (no parallel list of strings, no request parameter for the old shape).
- No filtering UI in the Frontend in this work: the Frontend PR only renders the new shape. Filtering by kind is a
  later enhancement.
- No bump of `API_VERSION`: that belongs to the v6.0 release.

## Anti-goals

- A kind or key worked out from the text of a message (matching msgids, regexes on the sentence). It breaks with
  translation and with any rewording.
- A kind chosen per site by habit rather than by what the message says: two sites that say the same kind of thing get
  the same kind.
- An `event_keys` entry that is not a key a client can find: in `litcal`, or in `/events` for a celebration that is not
  in the calendar.

## Approaches

1. **One message object, every site classified in one pass** (chosen). A `CalendarMessage` value object and a
   `MessageKind` enum; every sink holds objects; each of the ~100 sites passes its kind and keys. One API PR changes the
   response, the schemas and the golden masters once; then one PR per client.
2. Two steps: switch to objects with `kind: info` and no keys everywhere, then classify family by family. Smaller PRs,
   but `development` would serve meaningless kinds between merges, and the golden masters would change several times.
3. Keep strings internally and classify by matching the msgid when the response is built. Least code, but fragile under
   translation and rewording: ruled out (see *Anti-goals*).

The user chose approach 1 (2026-12-26).

## Decisions already made (by the user, on #1303)

- One `kind` per message, from a closed enum (tags only if classification proves them needed: it did not, see below).
- `event_keys` is always present, an empty list for a message about no celebration.
- `event_keys` names every celebration involved: the one moved and the one it makes room for, the two that coincide,
  the one suppressed and the one that suppresses it.
- The keys are those of the `litcal` entries where the celebration is in the calendar (a vigil's own key, a group
  member's `{diocese_id}_{event_key}`), and the event key otherwise, so a suppressed celebration can be found too.
- When a celebration has several keys, a message names only the one it is about: a message about the vigil names the
  vigil's key, not the celebration's as well.
- `text` is the translated message as today, HTML where it has links.
- Messages about problems in the source data get kinds of their own (option A). The log lines "Did not find any Missals for
  region …", "Found Missals for region …" and "Found a sanctorale data file for …" are dropped.

## The kinds

`MessageKind` is a string-backed enum in `src/Enum/MessageKind.php`; its values are the JSON values.

- `added`: a celebration is added by a missal, a decree or a calendar layer.
- `moved`: a celebration is transferred or anticipated, by a rule, a row, a decree or a setting.
- `suppressed`: a celebration is suppressed, superseded, omitted, impeded without transfer, or not kept on a day.
- `reinstated`: a celebration that would have been suppressed is kept (Year of St Paul 2009, a memorial settled back).
- `coinciding`: two celebrations meet and one or both are reduced, or the case is referred to the Dicastery or the
  Conference.
- `grade_changed`: the grade of a celebration is changed.
- `renamed`: the name of a celebration is changed.
- `not_applied`: a row of a calendar could not be applied in this year (its date is impeded, its event is absent this
  year).
- `settings`: a setting of the calendar shapes the year (holy days of obligation, Chrism Mass day, a group member's
  settings).
- `data_issue`: the source data is wrong or inconsistent: an invalid `strtotime`, a key declared twice, a row that
  changes nothing, a member of a group with no calendar or translation, a missing sanctorale file.
- `info`: anything else about the calendar as a whole (the sanctorale taken from an older edition, the 2012 faculty).

`superseded_decree`, proposed in the issue, is dropped: no message is about a superseded decree; "superseded by" in the
messages means a celebration is suppressed.

How the families of today's messages map, as a guide (the builder classifies each site and may move a family to another
kind only where the table above says so more exactly):

- "has been added on … since the year …" → `added`.
- "is transferred from … to …", "has been moved from … to …", "transferred to the following Monday", "anticipated"
  → `moved`.
- "is suppressed by", "is superseded by", "is omitted in the year", "is not kept on … either", "impeded … omitted this
  year" → `suppressed`.
- "would have been suppressed … has been reinstated"; a memorial settled back by a grade row → `reinstated`.
- "coincides with another Memorial … reduced to optional memorials", "Solemnity … coincides with the Solemnity",
  "Feast … coincides with another Feast" → `coinciding`.
- "The grade of … has been changed to …" → `grade_changed`.
- "The name of … has been changed to …" → `renamed`.
- "… but could not be applied to the year", "was not added … because it conflicts", "has been moved … but this could
  not take place" → `not_applied`.
- "would have been transferred … however it is suppressed by" → `suppressed`.
- "the holy days of obligation differ", "could not be calculated with its own settings", "celebrated on … instead of
  Holy Thursday" (the Chrism Mass) → `settings`.
- "Cannot create mobile liturgical event", "Cannot create liturgical event with key", "tried to declare a new
  liturgical event", "tried to modify … no such event", "override … already set to that value", "skipped because a
  liturgical event with the same key", "Could not find a sanctorale data file", "could not be derived from the diocese
  ID", "does not agree with the calendars of its members", "has no calendar", "has no translation in the locale" →
  `data_issue`.
- "The sanctorale for the year … was taken from …", "In 2012, Pope Benedict XVI gave faculty …", "We should be
  creating a new liturgical event, however …" → `info`, except the last, which is `data_issue`.

One kind proved enough: the messages that both move and suppress ("would have been transferred …, however it is
suppressed") say what finally happens, which is the kind.

## The message object

`src/Models/Calendar/CalendarMessage.php`, a final class implementing `JsonSerializable`:

- `text: string`, `kind: MessageKind`, `date: ?DateTime`, `eventKeys: list<string>` — public, read-only once built.
- An internal `appliesWhile: ?string`, never serialized: the key of the celebration a message *adds*, which today is
  the `key` of `datedMessages`. A message with it is dropped when that celebration is not in the calendar on `date`
  (`datedMessageApplies()`, unchanged in meaning).
- `jsonSerialize()` gives `text`, `kind` (the enum's value), `date` (RFC 3339, `Y-m-d\TH:i:sP` in UTC, as the `litcal`
  dates are) only when not null, and `event_keys` (a JSON list, `[]` when empty).
- `event_keys` has no duplicates and keeps the order the site gives: the celebration the message is about first, then
  the one that causes it (the one it makes room for, the one that suppresses it, the other that coincides).

## Sinks

- `CalendarHandler::$Messages` becomes `list<CalendarMessage>`. `$datedMessages` is removed: the date and
  `appliesWhile` travel in the object. `addDatedMessage()` and every `$this->Messages[] =` become calls to one private
  `message(MessageKind $kind, string $text, ?DateTime $date = null, array $eventKeys = [], ?string $appliesWhile = null)`.
- `$supersededMessages` keeps its role (messages to withdraw if a Sunday or weekday is kept after all), holding the
  objects; withdrawing a message removes it from the list by identity instead of blanking it, since no index map needs
  the positions any more. The `''` filter in `prepareResponseBody()` goes.
- The row rollback (`$messageMark`, `array_slice`) keeps working on the count; its `array_filter` on `datedMessages`
  goes.
- `cropDatedMessages()` takes and returns `list<CalendarMessage>` and crops every message that has a `date`.
- `TemporaleContext::addMessage()` and `PrecedenceContext::addMessage()` take the same arguments as `message()`; their
  by-reference sinks become `array<CalendarMessage>`. `AmbrosianPrecedenceResolver` and the temporale engines pass
  kinds and keys like any other site.
- `LiturgicalEventCollection::$Messages` (the vigil messages, already dated) holds `CalendarMessage` objects; the
  handler folds them in as it does today.
- The year-merging code for liturgical years (around `CalendarHandler.php:8350–8500`) moves objects instead of strings.

## Dates

A message has a `date` when it is about one day: every message that `addDatedMessage()` dates today, with the same day,
and every other message that is about one celebration on one day, chiefly the temporale and precedence engines'
messages and the undated `$this->Messages[]` sites about a celebration. The day follows what the dated messages already
do: for a transfer or anticipation, the day the celebration is finally kept; for a suppression or omission, the day it
would have fallen; for a coincidence, the shared day. Calendar-wide messages (settings, data issues, info) have none.

The cropping rule is one rule, in both rites: every message with a `date` is cropped by it in a liturgical year. Giving
a date to a message that had none therefore also crops it to its liturgical year, which is the behaviour #1207 wanted
for every message about one day.

The Ambrosian liturgical year does not crop today: `ambrosianCalendarResponse()` concatenates the messages of both civil
years it is built from, and does not reset the dated messages between them. It gets the same crop-and-merge as
`romanCalendarResponse()`: the messages of the first civil year cropped from the first day of the Ambrosian liturgical
year, those of the second cropped before its first day of the next one, then merged (the user ruled for this,
2026-12-26). The messages that newly get a date are almost all Ambrosian (`AmbrosianPrecedenceResolver`), so this is
where the change shows. No golden master covers an Ambrosian liturgical year: one is added, before the crop is
written, so that the diff of the crop is visible on its own.

Besides the dropped log lines, these croppings are the only change to which messages a calendar gives.

As built:

- A message about one celebration on one day keeps its date even when its kind is `info` or `data_issue` (the Eternal
  High Priest message, the patron-grade and grade-override rows), as a `settings` message about the Chrism Mass does.
  Without the date, a liturgical year would show the copies of both civil years it is built from.
- The Ambrosian liturgical-year golden master was added, but it cannot show messages: `GoldenMaster::normalize()` drops
  the messages of non-English locales, and the Ambrosian rite has only `it` and `la`. The crop is therefore proven by
  tests in `CalendarLiturgicalYearMessagesTest`, and the master pins `litcal` only.

## Event keys

The site names the keys it already has in hand; it never searches the calendar by name.

- A celebration in the calendar: its `litcal` key, as it is in the calendar at that point (`{diocese_id}_{event_key}`
  for
  a member's celebration beside its nation's in a group, the vigil's key for a message about a vigil).
- A celebration that is not in the calendar (suppressed, not added, absent this year): its event key.
- A temporale day named as the cause (a Sunday that suppresses a feast): its key in the calendar.
- A data issue names the key the bad row declares when it has one, else none.
- Settings and info messages name none, except a setting message about one celebration (the Chrism Mass), which names
  it.

Keys that a client cannot look up anywhere (raised by the builder check; settled as the designer's call):

- A superseded generated day (every day the engine generates and removes: Advent and Christmas weekdays, weekdays
  after Epiphany, ordinary weekdays, Saturday memorials of the BVM, Ambrosian ferias and numbered Sundays) is removed
  from `litcal` and is not in `/events`. Its message still names its key: it is the key that day has in `litcal` in a
  year where it is kept, so it is what a client filters on.
- A message that a celebration will have no vigil names the celebration's key, not a `_vigil` key that is never made.
- A `data_issue` message names the key the bad row declares, even when no such celebration exists: that is the key the
  calendar's maintainer will search the source data for.
- A reduction to a Commemoration names only the memorial: its cause, a privileged season or weekday, is found by date
  and is not held at the site.
- The "to make room for '…'" message of a `moveEvent` row names only the moved celebration, because the row gives the
  other celebration only as a name. Naming it would need a key on the `moveEvent` row: a schema change, left for a
  follow-up.
- The invariant test therefore checks every key of every message that is not a `data_issue` against `litcal`,
  `/events` of that calendar, and the keys of the generated days; for a group, against the `/events` of the nation
  and of each member diocese, with the `{diocese_id}_` prefix removed.

## Output formats

- **JSON**: through `jsonSerialize()`.
- **YAML**: `Utilities::objectToArray()` must turn a `CalendarMessage` into the same array as JSON (go through
  `jsonSerialize()` for `JsonSerializable` objects if it does not already).
- **XML**: each message becomes

  ```xml
  <Message idx="0" kind="moved" date="2027-03-22T00:00:00+00:00">
    <Text>The Solemnity …</Text>
    <EventKeys><Key idx="0">StJoseph</Key></EventKeys>
  </Message>
  ```

  `date` omitted when null; `EventKeys` always present, empty when there are none. `Utilities::convertArray2XML()`
  builds it; `LiturgicalCalendar.xsd` declares `kind` as an enumeration of the same values; `openapi.json`'s `LitCalXML`
  is regenerated with `php scripts/generate-openapi-xml.php --write`.
- **ICS**: gives no messages today and does not start to.

## Schemas

- `LitCal.json`: `messages.items` becomes `{"$ref": "#/definitions/CalendarMessage"}`, with `text`, `kind`, `event_keys`
  required, `date` optional (`format: date-time`), `additionalProperties: false`, `kind` an enum of the values above,
  `event_keys` an array of strings with `uniqueItems`. The example in `LitCal.json` is updated.
- `openapi.json`: wherever it describes `messages` beyond the `$ref` to `LitCal.json`, it follows. Serialization stays
  canonical (`composer lint:jsondata`).

## Tests

- `CalendarMessage` serialization: JSON with and without date, empty keys, YAML array equality, XML element shape.
- One test per kind that builds a calendar known to give that kind and asserts the message's kind, keys and date
  (for example: St Joseph on a Sunday of Lent → `moved` with `StJoseph`; the Haarlem memorials → `coinciding` with both
  keys; a vigil message → the vigil's key; a diocesan row with an invalid `strtotime` → `data_issue`).
- A test that every `MessageKind` value appears in the `LitCal.json` enum and the XSD enumeration, and the reverse.
- The invariant test of *Event keys*, over a sample of calendars: General Roman, a national, a diocesan, a group, an
  Ambrosian, and a liturgical year.
- The existing tests that read `messages` as strings read `->text` / `['text']` instead.
- Golden masters regenerated (`vendor/bin/phpunit --group golden-master-generate`, `engineCache/` cleared first); their
  diff shows only the new shape, the dropped log lines and the newly cropped dated messages.
- An Ambrosian liturgical-year golden master, and a test that it gives no dated message outside its liturgical year.
- `composer test:isolated`, `composer analyse`, `composer lint`, `composer lint:jsondata`, `composer lint:openapi`.

## Clients (separate PRs, after the API PR merges)

Each renders `message.text` where it rendered the string, and models the object in its types: `liturgy-components-js`
(including `CalendarViewer`, `CalendarControls` and the `.d.ts`), `liturgy-components-php` (`Models/LiturgicalCalendar`),
the Frontend (`extending.php` and the JS that shows messages), `examples/php`, and each other `liturgy-components-*`
library that models `messages` (dotnet, flutter, go, java, kotlin, python, ruby, swift, react, jquery: each checked, and
left alone if it does not read them). UnitTestInterface is checked too.

## Left to the builder

- The exact kind of each site within the table above, and its keys within the rules above.
- The order of the work inside the API PR, and how the sites are grouped into commits.
- Helper names beyond `message()` and `CalendarMessage`.
