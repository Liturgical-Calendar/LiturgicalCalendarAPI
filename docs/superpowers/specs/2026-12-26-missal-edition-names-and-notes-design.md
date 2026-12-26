# Saints' names by vernacular Missal edition, and curator notes

Issues: #1262 (part 1) and #1270. Part 2 of #1262 (event keys) is #1300.

## Why

The Italian national calendar names saints with the wording of the current Italian Missal (*Messale Romano*, 2020) for
every year, including the years when the 1983 Missal was the one in use. A reader comparing an Italian calendar for 2015
with the Missal on the altar that year finds names the book does not print ("presbitero" for "sacerdote", "Beata
Vergine Maria" for "Beata Maria Vergine", …).

And where the API departs on purpose from the Missal in use (the first case: the corrigendum of *Notitiae* 47 (1969)
drops "presbitero" after St Paul Miki, which the 2020 Missal still prints), a reader has no way to learn why. Curator
notes give the reason.

## Decided with the user

- **Saints only.** The Proper of Time keeps one wording: the 1983 and 2020 Missals do not differ there in a way worth
  modelling, and per-edition weekday patterns would multiply the generated names for nothing.
- **The national calendar only.** The General Roman Calendar requested in Italian keeps one current translation.
- **Weblate holds the current wording**, which is the default for every saint in every language. A **previous** Missal
  records only the names it printed differently, as overrides. The overrides are plain data next to that edition and
  are **not** in Weblate: one nation's Missal in one period means nothing to other languages, so there is nothing to
  translate.
- **Order:** the Weblate name, then the previous edition's override for dates before the next edition, then decrees
  on top from their own year (canonizations, Doctor titles, Martha's name), then the calendar layers.
- **The calendar layers win over an override** (wider region, national and diocesan `makePatron` and `setProperty name`
  rows): a patron keeps the name its calendar gives it, in current wording, in every year. Patron titles are decisions
  of those calendars, not printed Missal text, and several postdate the 1983 Missal (the patrons of Europe, 1980 and
  1999). A saint canonized while the 1983 Missal was
  in use shows "beato" before the canonization and "santo" from it.
- **Switch date:** the 2020 Missal applies from the First Sunday of Advent 2020, **29 November 2020** (it could be used
  from then; it was compulsory from Easter 2021). Celebrations on or after that date carry the current names; earlier
  ones carry the 1983 overrides.
- **The 1983 wording covers every year before 2020-11-29**, including 1970–1983: the 1973 first edition is not
  available as a source.
- **Curator notes are kept Missal by Missal**, in that edition's language, written by the curator, and not in Weblate
  either. A note shows only in calendars whose names come from that edition.

## Goals

1. An Italian national calendar (and the diocesan calendars built on it) dated before 2020-11-29 names each saint as
   the 1983 Missal prints it, wherever that differs from the current wording.
2. An optional `notes` array on a liturgical event, in every output format, carrying curator notes of the edition in
   use on the event's date.
3. The first note: St Paul Miki in the 2020 Missal.

## Non-goals

- The Proper of Time, and generated names (weekdays, Christmas Octave, …).
- The General Roman Calendar in Italian, and every other nation (the layout must allow them later, see Constraints).
- Re-wording decree names by edition: a Doctor title given in 1998 shows with the decree's current Italian
  translation, also before 2020.
- Changing the existing `IT_1983` proper events (8 Italian celebrations) or their `since_year`/`until_year`
  (1983–2002), which concern which celebrations exist, not their names.
- Notes produced automatically by comparing names: a note exists because a curator wrote it.
- Event-key changes (#1300).

## Anti-goals

- Override names or notes appearing in Weblate, or in any language other than the edition's.
- An override undoing a decree: a canonization or a Doctor title from before 2020 must still show.
- A change to any name after 2020-11-29, or to the General Roman Calendar in any language: those names must stay
  byte-identical. The golden masters `nation-IT-2023`, `nation-IT-2025` (and the Italian diocesan and group ones) only
  gain the `notes` of St Paul Miki; the general calendars do not move at all.

## How it works today

- Sanctorale names come from `CalendarHandler::loadPropriumDeSanctisData()` (`src/Handlers/CalendarHandler.php`
  ~2004–2072): the Latin editions (1970, 2002, 2008) read `propriumdesanctis_<year>/i18n/<language>.json`, national
  editions read `propriumdesanctis_<edition>/i18n/<locale>.json`; `PropriumDeSanctisMap::setNames()` sets them on the
  events before the calendar is built, so messages carry the same names.
- In `calculateUniversalCalendar()` the decrees then rename events (`applyDecrees` ~:6488–6511, `setPropertyBasedOnDecree`
  ~:3744, `createDoctorsFromDecrees` ~:3877). National `setProperty name` rows apply later still
  (`applyNationalSetProperty` ~:5543).
- `applyNationalMissals()` (~:5788) loads a national calendar's `metadata.missals` (IT: `IT_1983`, `IT_2020`) within
  `RomanMissal::$yearLimits` by year only. `IT_2020` has no data (`$jsonFiles`/`$i18nPath` are `false`).
- With `year_type=LITURGICAL`, the previous civil year is computed in a second pass with `Year - 1`
  (~:8410–8420), so a date check must use each event's own date, not the requested `Year`.

## Approach chosen

Three were considered:

- **Overrides as plain data next to the previous edition (chosen, the user's refinement).** Weblate stays the single
  source of current wording; a previous edition carries only its differences, keyed by event key.
- Per-edition name files in Weblate: rejected, they would put one nation's past wording in front of every translator.
- Recording the 1983 names as `setProperty name` rows of the Italian calendar: rejected, it mixes "what the Missal
  printed" with "what a decree changed", fills the national calendar editor with rows nobody decided, and gives notes
  no edition to belong to.

## Design

### Data

Under `jsondata/sourcedata/rite/roman/missals/`:

- `propriumdesanctis_IT_1983/name_overrides/it_IT.json` — event key → name, only where the 1983 Missal prints a name
  that differs from the current Italian name. A folder outside `i18n/` so no Weblate component file mask matches it.
  It may name General Roman events and the edition's own proper events alike.
  - **Canonizations within the edition's period** (decided with the user): an entry may instead be an object
    `{ "name": …, "until": "YYYY-MM-DD" }`, the date of the canonization. Before it the event carries the "beato"
    name; from it, the current name. The canonization dates are documented (the canonization decrees), so the entry
    does not depend on what the 2015 reprint of the 1983 Missal prints. First cases among the edition's proper events:
    Andrew Kim and companions (6 May 1984), Lawrence Ruiz and companions (18 October 1987), Andrew Dung-Lac and
    companions (19 June 1988); the builder checks each date against the canonization decree. Using the date rather
    than a year is my call, matching the edition switch: a canonization in May already changes a September feast of
    the same year.
- `propriumdesanctis_IT_2020/notes/it_IT.json` — the curator notes of the 2020 Missal. A notes file may exist for any
  edition, including `IT_1983` if the builder finds a departure there. Each note:
  - `event_key`
  - `kind`: enum, for now only `name_differs_from_missal`
  - `printed`: the name as the Missal prints it
  - `text`: the note, in the edition's language, written by the curator
  - `source`: what the API follows instead — a `register_id` of `docs/decrees/notitiae-register.json` where there is
    one, and a short human label ("Notitiae 47 (1969)") always

Both files get a JSON schema in `jsondata/schemas/`, validated like the other source files.

### When an edition applies

Each national edition gets a **date** from which it is in use, next to `RomanMissal::$yearLimits`: `IT_2020` from
2020-11-29. An edition's overrides and notes apply to an event dated on or after its own start (none for `IT_1983`, so
from the beginning) and before the start of the next edition the national calendar lists in `metadata.missals`. The
edition periods are therefore read from the calendar's own list, in order: for IT, `IT_1983` up to 2020-11-28,
`IT_2020` from 2020-11-29.

### Where the override is applied

In `loadPropriumDeSanctisData()`, right after the names are set from Weblate, and only for a national calendar (or a
diocesan calendar of that nation) whose locale has an override file: for each overridden key, the name is replaced when
the event's fixed date in the year being computed falls in the previous edition's period. This runs before the events
are created, so messages carry the override name, and before the decrees, which then still rename what they rename.
The national edition's own proper events (`applyNationalMissalSanctorale`) take the same override. A later calendar
layer that renames the event (patron rows and `setProperty name` of the wider region, the nation or the diocese)
replaces the override, as it replaces the Weblate name.

### Notes in the output

- `LiturgicalEvent` gets an optional `notes` list, serialized only when not empty (as `readings_source_url` is). Each
  item: `kind`, `text`, `source` (`register_id` when known, `label`) and `missal` (the edition the note departs from,
  e.g. `IT_2020`).
- Notes attach after all layers are applied, to the event that ends up on the day, for the edition in use on its date.
- Schemas: `definitions.LiturgicalEvent` and `definitions.LiturgicalEventVigil` in `LitCal.json`; `Notes`/`Note` in
  `LiturgicalCalendar.xsd`; the OpenAPI XML component is regenerated (`php scripts/generate-openapi-xml.php --write`).
- XML: `notes` joins `Utilities::NON_EVENT_KEYS`, and its items serialize as `<Note>` elements.
- ICS: each note's text is appended to `DESCRIPTION` (and the HTML `X-ALT-DESC`), escaped like the rest.

### Sourcing the 1983 names

The 1983 second edition is on disk as a scan (`Messale Romano - edizione 1973 - ristampa 2015x .pdf`, "2ª edizione
1983"); its OCR is rough. The builder extracts each Proper of Saints heading, compares it with the current Italian
name, and records only real differences, checking each by eye against the page image. Unclear readings are listed for
the user rather than guessed.

### Tests

- Unit tests for the edition-period lookup (the boundary: 2020-11-28 vs 2020-11-29), for an override with an `until`
  date (the day before and the day of the canonization), and for loading overrides and notes.
- Golden masters: new `nation-IT-2019`, and a case straddling the switch (`nation-IT-2020`, whose December
  celebrations carry current names and earlier ones the 1983 overrides). Existing fixtures unchanged.
- A decree that renames before 2020 still wins over an override.
- Notes in JSON, XML (schema-valid against the XSD) and ICS.

## Constraints

- PHP 8.4, PHPStan level 10, phpcs, as the repository requires.
- Weblate components must not change: no new file under any `i18n/` folder.
- The layout must work for another nation later (a French or Polish edition) without code changes beyond the edition
  start date.

## Left to the builder

- The exact names of the new properties and classes, and of the edition start-date accessor.
- How the override loader caches its files per request.
- The wording of the Paul Miki note, in Italian, from the Notitiae register entry; the user will review it.
