# Decrees and responsa checklist on the wiki — design

Approved in conversation on 2026-12-22.

## Intent

A public wiki page that lists every decree, concession and *responsum ad dubium* of the Dicastery for Divine Worship
(and of the Sacred Congregation of Rites and the Congregations before it) that bears on a liturgical calendar, as a
checklist. An act the API follows is ticked. The page serves two readers: the project, to see which acts it still has
to take into account, and the public, to see how the API's calendars follow the authoritative sources.

## What exists

- `docs/decrees/notitiae-register.json`: 3,920 acts printed in *Notitiae* 1965–2022, each with its source (volume,
  page, PDF link), protocol, date, kind, target (general, wider region, nation, diocese, religious institute, other),
  celebration and an English summary. Each entry's `api` block holds `status` (`recorded` or `applied`),
  `applied_in` and `calendar_implemented`. No entry is `applied` yet, although the API already follows many of them,
  among them the 17 acts in `jsondata/sourcedata/rite/roman/decrees/decrees.json`.
- `scripts/notitiae/`: the survey tooling. `merge` rebuilds the register; `issues` renders the two epic checklists in
  `docs/decrees/epics/`.
- The wiki has a Sources page that links to `docs/decrees/`.

## Goals

- One main wiki page, **Decrees and responsa**, plus sub-pages, generated from the register. Nothing on the wiki is
  edited by hand: a tick comes from `api.status` in the register, so the page cannot drift from the data.
- Three marks:
  - ✅ followed: `api.status` is `applied` (with `applied_in` naming where);
  - ⬜ still to consider: the API has the calendar the act concerns, but the act is not yet marked as followed;
  - ➖ calendar not in the API yet.
- The main page holds the General Roman Calendar (decrees and responsa), the wider regions, and every national and
  diocesan calendar the API has (✅ and ⬜), and an index of the sub-pages with their counts.
- Entries marked ➖ go on **sub-pages grouped by country**. A diocese the API does not have, in a nation it has, goes
  on that nation's sub-page. *Choice made in the design, not by the user:* entries for religious institutes, most of
  which name no country (1,073 of 1,221), go on one sub-page of their own, grouped by institute; an institute entry
  that names a country still goes there, not on the country page.
- A review pass sets `api.status: applied` for every act the API follows, before the page is first published.
- A survey of the Dicastery's website (cultodivino.va, and the Congregation's pages on vatican.va) adds the acts that
  *Notitiae* does not carry, notably those after 2022, to the same register.

## Non-goals

- Implementing the acts marked ⬜ or ➖. The page says what remains; landing an act in `jsondata/` stays ordinary work.
- Editing the wiki by hand, or any second source of truth for a tick.

## Order of work

1. The renderer (`python3 -m notitiae.wiki`), writing the pages to `scripts/notitiae/out/wiki/` (gitignored).
2. The review pass: the 95 General Calendar acts and the 166 on calendars the API has, `decrees.json` included.
3. Publishing to the wiki, after the user has seen the rendered pages: it is public.
4. The website survey, then a republish.

Each of 1, 2 and 4 is its own pull request.

## Review pass rulings

Decided by the user on 2026-12-25, before the review pass:

- **A fourth mark, ⚪ not applicable,** for an act a calendar API cannot follow: a ruling whose effect lies entirely
  before 1970, the API's first year; a procedural instruction that sets no celebration, date, grade or name; a matter
  outside the calendar, such as the Martyrology. The line gives the reason (`api.note`), so the ⬜ count holds only
  work still to do.
- **A superseded act is ✅ only if the API gives its value for the years it was in force:** its grade, date or name from
  the year it took effect until the act that replaced it. The API promises historical accuracy, so an act whose own
  years it does not give stays ⬜.

The decisions live in `docs/decrees/notitiae-review.json`, keyed by act id, and `merge.py` applies them whenever it
rebuilds the register. `applied_in` is the repository path that follows the act: a calendar or missal file, a
`decrees.json` entry (`…/decrees.json#<decree_id>`) or the engine (`src/Handlers/CalendarHandler.php`).

## Left to the builder

Page titles and slugs, the layout of each line (date, protocol, summary, source link, mark), how sub-pages are linked
from `_Sidebar.md`, and how the review pass records `applied_in` (a source file path, a decree id or a PR).
