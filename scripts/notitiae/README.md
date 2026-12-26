# Notitiae survey tools

Tooling for the survey described in
`docs/superpowers/specs/2026-09-16-notitiae-decree-survey-design.md`.
The corpus is looked up at `~/development/sources/notitiae/` unless `NOTITIAE_CACHE`
points elsewhere.

| Script             | Reads                                     | Writes                                                   |
|--------------------|-------------------------------------------|----------------------------------------------------------|
| `locate.py`        | corpus text                               | `scripts/notitiae/worklist.json`                         |
| `gate.py`          | worklist, corpus text, `decrees.json`     | report on stdout; exit 1 on a missed decree              |
| `merge.py`         | the register, fragments if any, calendars | `docs/decrees/notitiae-register.json`                    |
| `issues.py`        | the register, diocesan calendar sources   | see below                                                |
| `patron_grades.py` | fragments if present, else the register   | the same files, with unprinted patron grades nulled (B4) |
| `patron_dates.py`  | fragments if present, else the register   | the same files, with unprinted patron month/day nulled   |
| `issue_tokens.py`  | fragments if present, else the register   | the same files, with `source.issue` set from the pdf     |
| `wiki.py`          | the register, calendars, `country_names`  | `scripts/notitiae/out/wiki/*.md`, the checklist pages    |

Run from `scripts/`, as a module (a bare `python3 notitiae/locate.py` fails on the
package-relative imports): `python3 -m notitiae.locate`, `python3 -m notitiae.gate`,
`python3 -m notitiae.merge`, `python3 -m notitiae.issues`. Tests:
`python3 -m unittest discover -s notitiae/tests -t .`.

`worklist.json` and `out/` are build products and are gitignored.

`wiki.py` renders the register as the *Decrees and responsa ad dubia* checklist: `Decrees-and-responsa.md` holds
the acts on calendars the API has, marked ✅ (`api.status` is `applied`) or ⬜, and one sub-page per country
(`Decrees-and-responsa-<ISO>.md`), one for religious institutes and one for acts that name no country hold the rest,
marked ➖. A page left over from an earlier run is removed. Country names come from `country_names.json`, generated once
from ICU's English region names; add a nation there when the register gains one.

The pages are published on GitHub Pages, at <https://liturgical-calendar.github.io/LiturgicalCalendarAPI/>, and never
edited there. On every push to `development` that changes the register,
these scripts or the diocesan calendars, the *Decrees pages* workflow (`.github/workflows/decrees-pages.yml`)
runs `pages/build.sh`, which renders them into a folder with the home page again as `index.md` and the Jekyll
configuration and layout of `pages/`, and deploys the site Jekyll builds from it. A pull request that touches them
builds the site without deploying it.

`wiki.py` reads `calendar_implemented` as the register stores it, so run `python3 -m notitiae.merge` before committing a
change to the register: an act on a calendar added since the last merge is otherwise placed on a sub-page and marked ➖.
Then run `python3 -m notitiae.wiki` and read the rendered pages in `out/wiki/`: they are what the site will show.

`merge.py` canonicalises every id before folding (`normalise_id`: protocol-less ids gain the issue
token, a bare `N.` token is dropped) and refuses — with both citations named — to fold two entries that
share an id but come from different volumes under different or missing protocols, since those are
plausibly two different acts. Resolve such a pair in the fragment, never in the merged output.

`issues.py` writes four files, because a full per-entry checklist (one line per register entry) is far
too large for a GitHub issue body — the not-implemented checklist alone runs to ~1.5 MB, well past the
65,536-character body cap. The full checklists are committed generated files, one per epic:
`docs/decrees/epics/implemented.md` and `docs/decrees/epics/not-implemented.md`, grouped by calendar
(diocesan entries group by `metadata.diocese_name` looked up from `diocese_id`, never by the printed
Latin spelling, so two spellings of the same diocese never split into separate sections). The epic
bodies themselves go to `scripts/notitiae/out/epic-implemented.md` and `epic-not-implemented.md`
(gitignored, opened with `gh issue create --body-file`): a short explanation, a summary table of
entries/applied/needs-review per calendar, and a link to the matching checklist file. Only the
implemented epic's body also appends a compact per-entry checklist beneath its table, and only while
the whole body stays under a size threshold (`render()`'s `checklist_threshold`, default 60,000
characters) — otherwise it says so instead.

## Re-running the merge

Three things a future merge must repeat or keep in mind:

- **Same protocol, distinct acts.** `merge.py` folds by id, and the id is the protocol, so one protocol
  that covers two *distinct* acts (a patron confirmation and a calendar change under one number) must
  be split by hand before merging: the second act gets the `-2` suffix (`N2002-444-02-L-2`), the third
  `-3`. The refusal above only catches the cross-volume case; two acts printed in one volume under one
  protocol fold silently into a single entry, so that check is manual and must be repeated for every
  new fragment.
- **The register is an input.** `main()` folds the existing `notitiae-register.json` back in *before*
  the fragments, so a fragment re-transcribed after a merge does not replace the entry it produced the
  first time — the earlier version wins and the new one is folded into its `also_in`. To re-import a
  volume, delete its entries from the register (or the whole register) first, and remove the fragments
  once they are folded so they are not merged again. Before deleting a volume's entries, note which of them
  have a decision in `notitiae-review.json`: if the re-import gives an act a new id, move its decision to the
  new id, or the merge stops on the old one. If a re-import is interrupted, `git checkout` the register and
  the review file and start again.
- **`calendar_implemented` is stored.** `merge.py` recomputes the flag from the calendars present under
  `jsondata/sourcedata/rite/roman/calendars/`; `issues.py` only reads the stored value. After adding a
  calendar, run `python3 -m notitiae.merge` and then `python3 -m notitiae.issues`, or the new calendar's
  entries stay in the not-implemented epic.
- **Review decisions are an input too.** `docs/decrees/notitiae-review.json` maps an act id to its decision:
  `{"act": "<opening words>", "calendar": "<level/…>", "status": "applied", "applied_in": "<path>", "note": "…"}` or
  `{"act": "<opening words>", "calendar": "<level/…>", "status": "not_applicable", "note": "<reason>"}`. `act` quotes the
  opening words of the act's excerpt and `calendar` names its whole target (`general`, `national/PL`, `wider_region/Europe`, `diocesan/IT/romamo_it/Roma`),
  since one act can be recorded for several calendars with the same text. The merge stops if the register's entry under
  that id no longer matches both: an id given by position on a page can pass to another act after a re-import, and its
  decision must not pass with it. If the excerpt was only corrected, check the act against the source and update `act`.
  `merge.py` applies it after folding, refuses an id the register does not hold, and requires `applied_in` for
  `applied` and `note` for `not_applicable`. It is the only source of a status: an act with no decision is `recorded`. The file must exist and hold an object; write
  `{}` to it to reset every decision.
  Change a decision there, never in the register, then run the merge.
