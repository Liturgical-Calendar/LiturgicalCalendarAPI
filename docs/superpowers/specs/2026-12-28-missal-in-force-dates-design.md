# Missal editions in force from the day their decree sets (issue #1325)

## Intent

Each edition of the Roman Missal should shape the calendar from the day its decree makes it binding, not from 1 January
of its year. Today every edition switches on and off on 1 January of the civil year being calculated, so:

- a civil year can apply an edition months before it entered use (the US 2011 Missal from 1 January 2011, though it
  entered use on 27 November 2011);
- a liturgical year, calculated as two civil years trimmed at the First Sunday of Advent, can mix two editions, switching
  on 1 January in the middle of it.

## Goals

- Every edition with sanctorale data, and the Italian 2020 edition (names, #1307), is in force over a period of days.
- Each sanctorale celebration of an edition is checked by its own date against that period, inside each civil-year
  calculation. A liturgical-year request then needs nothing special.
- `/missals` reports the two dates.

## Non-goals

- The Ambrosian editions (`AmbrosianMissal::$yearLimits`): a follow-up issue, once their decrees are read.
- The national editions without sanctorale data (Netherlands 1978, Poland 1986, Canada 2011 and 2016, France 2021) and
  the Latin 1971 and 1975 editions: their dates are sourced when their data is added. They keep 1 January of their
  `since_year`.
- Dating each General Calendar insertion by its own decree (#1273), and the year gates of `decrees.json`.

## Anti-goals

- A change to any year outside the ones the new dates touch. The golden masters may change only for the years listed
  under Tests, and every change there is read and explained.
- Breaking `/missals` clients: `year_limits` and `year_published` keep their values.

## The rule (decided with the user)

An edition is in force from the day its decree makes it binding. Where the decree only allows its use "as soon as
published", from the First Sunday of Advent after its confirmation.

| Edition                              | Source                                                                                                                                  | In force from | In force until |
| ------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------- | ------------- | -------------- |
| `EDITIO_TYPICA_1970`                 | Prot. 166/70; its sanctorale is the _Calendarium Romanum_ (1969), in force from 1 January 1970                                          | 1970-01-01    |                |
| `EDITIO_TYPICA_TERTIA_2002`          | Prot. 143/00/L: "incipere autem vigebit in Sollemnitate Corporis et Sanguinis Domini anno 2000" (Corpus Christi, Thursday 22 June 2000) | 2000-06-22    |                |
| `EDITIO_TYPICA_TERTIA_EMENDATA_2008` | Prot. N. 652/08/L of 8 June 2008 (Notitiae 44 [2008], pp. 175-176): "vigere autem incipiet a die 1 mensis novembris 2008"               | 2008-11-01    |                |
| `USA_EDITION_2011`                   | USCCB decree of publication, 15 August 2010: "enters into use … as of the First Sunday of Advent, November 27, 2011"                    | 2011-11-27    |                |
| `ITALY_EDITION_1983`                 | CEI Prot. 745/83, "si potrà adoperare appena pubblicato"; confirmed by Prot. CD 1045/83 of 29 June 1983                                 | 1983-11-27    | 2000-06-22     |
| `ITALY_EDITION_2020`                 | CEI Prot. 551/19: "diventerà obbligatorio dal 4 aprile 2021"                                                                            | 2021-04-04    |                |

The Italian 1983 sanctorale ends where the Latin 2002 edition starts, as today's `until_year` 2002 ends it where the
Latin 2002 edition starts: the Latin 2002 edition took its celebrations into the General Calendar. The end is exclusive.

## Approaches

1. **Per-celebration date check inside each civil-year run (chosen).** Every sanctorale celebration has a fixed date, so
   the check is one comparison; it is the mechanism #1307 already uses for names.
2. **Switch editions at the First Sunday of Advent.** Avoids mixed liturgical years, but ignores the decrees' dates, so
   it does not satisfy the rule.
3. **Calculate the year twice and splice at the in-force date.** Same result as 1 with far more machinery.

## Design

### Data (`RomanMissal`)

- `$inUseFrom` becomes the list of in-force days for every edition in the table, plus `$inUseUntil` for
  `ITALY_EDITION_1983`. `getInUseFrom()` keeps its signature and fallback (1 January of `since_year`).
  `getInUseUntil(string): ?\DateTimeImmutable` falls back to 1 January of `until_year` when one exists, else null.
- A helper, `RomanMissal::isInForceOn(string $missal_id, \DateTimeInterface $date): bool`, is the one place the period
  is checked: `from <= date` and, when there is an end, `date < until`.
- The docblock of each date cites its decree, as in the table.
- `$yearLimits` stays as it is: it gives `year_limits` and `year_published` in `/missals` and the sort order there.

### Engine (`CalendarHandler`)

- The Latin gates (`Year >= 2002`, `Year >= 2008`, four places) become "the edition's period overlaps the civil year"
  (`year(from) <= Year` and, with an end, `Year <= year(until)`), so the data is loaded only in years it can apply.
- `calculateMemorials()` skips a celebration of the 2002 or 2008 edition whose date in the year is not in force. A
  skipped celebration is neither added nor reported as superseded.
- `applyNationalMissals()` uses the same overlap test in place of the `since_year`/`until_year` comparison, and
  `applyNationalMissalSanctorale()` skips each celebration whose date is not in force.
- `handleSaintJaneFrancesDeChantal()` moves her from 12 December to 12 August only when 12 August of the year is in
  force for the 2002 edition. With 22 June 2000, that is from 2000 on.
- Messages: `addMissalMemorialMessage()` and the three St Jane Frances messages say "since the year 2002" or "since the
  year %d". They give the edition's in-force date instead (a localized date in place of the year). This changes four
  msgids; their translations are redone in Weblate.
- `setSinceYear(2002|2008)` gives the year of the in-force date.

### Names (#1307)

`MissalEditionData` already takes its periods from `getInUseFrom()`, so the Italian 2020 names start on 4 April 2021
with no change to it; the 1983 names cover Advent 2020 to Holy Saturday 2021. Its docblock and the `$inUseFrom` comment
for `ITALY_EDITION_2020` are updated.

### `/missals`

Each Roman edition gains `in_force_from` (`YYYY-MM-DD`) and, where it has one, `in_force_until`. The OpenAPI schema and
the JSON schema of the missals response describe both.

## Tests

- `RomanMissal`: `getInUseFrom()`, `getInUseUntil()` and `isInForceOn()` for each dated edition, the day before and the
  day of each boundary.
- Calendar: the US civil year 2011 has no US 2011 celebration before 27 November and has those after it; the Italian
  civil year 2000 has the IT 1983 celebrations only before 22 June and the 2002 ones only from it; the liturgical year
  2001 (Advent 2000) of the General Roman Calendar carries the 2002 additions in Advent 2000; Italy 2021 has the 1983
  names before 4 April and the 2020 names from it.
- Golden masters: expected to change only for the years the new dates touch (1983, 2000-2002, 2008-2009, 2011-2012,
  2020-2021, in civil and liturgical form). Each change is checked by hand before regenerating.

## Left to the builder

- Where the overlap test lives (a private helper in `CalendarHandler` or on `RomanMissal`).
- The exact wording of the four new messages, within the existing message style.
- Whether `getInUseFrom()` and `getInUseUntil()` share a private parser.
