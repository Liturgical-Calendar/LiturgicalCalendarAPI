# Decrees and responsa wiki renderer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `python3 -m notitiae.wiki` renders `docs/decrees/notitiae-register.json` into wiki pages: one main page
(✅/⬜ acts on calendars the API has) and one sub-page per country, plus one for religious institutes and one for acts
with no country (➖ acts).

**Architecture:** A new module `scripts/notitiae/wiki.py` beside `issues.py`, reusing its `load_diocese_names()` and
`group_key()`. A pure function `render_wiki(entries, diocese_names, country_names) -> dict[str, str]` maps a wiki file
name to its Markdown; `main()` writes them to `scripts/notitiae/out/wiki/` (already gitignored via `out/`). Country
names come from a committed `scripts/notitiae/country_names.json`, because the tools are standard-library only.

**Tech Stack:** Python 3 standard library, `unittest` (run from `scripts/`).

**Spec:** `docs/superpowers/specs/2026-12-22-decrees-wiki-checklist-design.md`

## Global Constraints

- Nothing on the wiki is hand-edited: every mark comes from the register.
- Marks, exactly: `✅` when `api.status == "applied"`; otherwise `⬜` when `api.calendar_implemented` is true;
  otherwise `➖`.
- Main page: General Roman Calendar, wider regions, every national and diocesan calendar the API has, and an index of
  the sub-pages with their counts.
- ➖ acts go on sub-pages grouped by country; a diocese the API does not have, in a nation it has, goes on that nation's
  sub-page; religious-institute acts go on one sub-page grouped by institute, even when they name a country.
- Run the tools from `scripts/` as modules: `python3 -m notitiae.wiki`; tests:
  `python3 -m unittest discover -s notitiae/tests -t .`.
- Generated Markdown must pass markdownlint (`.markdownlint.yml`); start every page with
  `<!-- markdownlint-disable MD013 -->` as `issues.py` does, since summaries are long.
- The register is never edited by this plan.

## Decisions made in this plan (the builder's calls the spec left open)

- File names (GitHub wiki page = file name without `.md`): main `Decrees-and-responsa.md`; country
  `Decrees-and-responsa-<ISO>.md` (e.g. `Decrees-and-responsa-IT.md`, title "Italy"); religious
  `Decrees-and-responsa-religious-institutes.md`; no country `Decrees-and-responsa-other.md`. ISO slugs are ASCII and
  stable where English country names are not.
- Line layout: `- <mark> <date or ????-??-??> · <protocol or no protocol> · <summary_en> ([Notitiae <year> p.
  <printed page or ?>](<url>#page=<first pdf page>))`, then a space and `— followed in <applied_in>` when set, then
  a space and `⚠ summary not yet checked against the source` when `needs_review`.
- Within a section, lines sort by date (undated last), then id.
- A country sub-page has sections in this order: `## National calendar`, then `## <diocese>` per diocese (name from
  `diocese_names` by `diocese_id`, else the printed `target.diocese`, else `Unnamed diocese`), then
  `## Towns, parishes and shrines` for level `other`.
- *Responsa* are not flagged by any register field, so the General Roman Calendar is one section; splitting it waits for
  a field.
- The sidebar link is added when publishing (design step 3), not by the renderer.

## Review Focus

1. A nation code missing from `country_names.json` → the page is titled with the code; no crash.
2. An undated act (51 in the register) or one without a printed page (17) → `????-??-??` sorted last, `p. ?`.
3. A second run after a country loses all its ➖ acts → its old page file is gone from `out/wiki/`.
4. An act `applied` while `calendar_implemented` is false → still `✅` (status wins), on the sub-page where its
   calendar puts it.
5. A religious act that names a country → only on the religious page, never on the country page.

---

### Task 1: Country names file

**Files:**

- Create: `scripts/notitiae/country_names.json`
- Create: `scripts/notitiae/tests/test_wiki.py`

**Interfaces:**

- Produces: `country_names.json`, a flat JSON object `{"IT": "Italy", ...}` with one key per distinct
  `target.nation` in the register, sorted by key, `ensure_ascii=False`, 2-space indent, trailing newline.

- [ ] **Step 1: Write the failing test** `CountryNamesTest.test_every_register_nation_has_a_name`: load the register
  (`notitiae.issues.REGISTER`) and `country_names.json` (path beside `wiki.py`:
  `Path(notitiae.__file__).with_name("country_names.json")`); assert every non-null `target.nation` is a key and every
  value is a non-empty string.
- [ ] **Step 2: Run it** — `cd scripts && python3 -m unittest notitiae.tests.test_wiki -v`. Expected: FAIL
  (`FileNotFoundError`).
- [ ] **Step 3: Generate the file** with ICU's English region names, once:

  ```bash
  cd scripts && python3 -c "import json;r=json.load(open('../docs/decrees/notitiae-register.json'));print(' '.join(sorted({e['target']['nation'] for e in r if e['target'].get('nation')})))" \
    | php -r '$o=[];foreach(explode(" ",trim(stream_get_contents(STDIN))) as $c){$o[$c]=Locale::getDisplayRegion("-".$c,"en");}ksort($o);echo json_encode($o,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";' \
    > notitiae/country_names.json
  ```

  Then check by eye that no value equals its own code (ICU returns the code when it has no name) and fix any by hand.
- [ ] **Step 4: Run the test.** Expected: PASS.
- [ ] **Step 5: Commit** — `git add scripts/notitiae/country_names.json scripts/notitiae/tests/test_wiki.py`,
  message `feat(notitiae): English names for the register's nations`.

### Task 2: The renderer

**Files:**

- Create: `scripts/notitiae/wiki.py`
- Modify: `scripts/notitiae/tests/test_wiki.py`
- Modify: `scripts/notitiae/README.md` (add `wiki.py` to the table: reads the register, diocesan calendar sources and
  `country_names.json`; writes `scripts/notitiae/out/wiki/*.md`)

**Interfaces:**

- Consumes: `notitiae.issues.load_diocese_names() -> dict[str, str]`, `notitiae.issues.group_key(e, diocese_names) ->
  tuple[str, str]`, `notitiae.issues.REGISTER`, `notitiae.issues.OUT`; test helper
  `notitiae.tests.test_merge.entry(id_, protocol, date, level=..., nation=..., diocese_id=...)`.
- Produces: `mark(e: dict) -> str`; `line(e: dict) -> str`; `render_wiki(entries: list[dict], diocese_names: dict[str,
  str], country_names: dict[str, str]) -> dict[str, str]` (file name → Markdown); `write_pages(pages: dict[str, str],
  out_dir: Path) -> None`; `main() -> None`. Constants `MAIN_PAGE = "Decrees-and-responsa.md"`,
  `WIKI_OUT = OUT / "wiki"`.

- [ ] **Step 1: Write the failing tests** in `test_wiki.py`, class `RenderWikiTest`, building entries with `entry()`:
  - `test_marks`: applied → `"✅"`; recorded + implemented → `"⬜"`; recorded + not implemented → `"➖"`; applied + not
    implemented → `"✅"`.
  - `test_line_layout`: for `entry("N1976-1-76", "CD 1/76", "1976-01-01")` with `needs_review=True`,
    `api.applied_in="decrees.json"`, `status="applied"`, `printed_pages=[None, None]`: `line(e) ==
    "- ✅ 1976-01-01 · CD 1/76 · s ([Notitiae 1976 p. ?](https://x/y.pdf#page=5)) — followed in decrees.json ⚠ summary not yet checked against the source"`.
  - `test_main_page_holds_implemented_and_index`: one general implemented act, one IT act not implemented; `pages =
    render_wiki([...], {}, {"IT": "Italy"})`; `"## General Roman Calendar"` in `pages[MAIN_PAGE]`; the IT act's id is
    not in the main page; `"[Italy](Decrees-and-responsa-IT)"` and its count `1` in the main page's index table;
    `"Decrees-and-responsa-IT.md"` in `pages`.
  - `test_country_page_sections`: IT national, IT diocesan (`diocese_id=None`, `target.diocese="Adriensis"`), IT
    level `other`, none implemented; the IT page has `## National calendar`, `## Adriensis`,
    `## Towns, parishes and shrines` in that order and starts with `<!-- markdownlint-disable MD013 -->`.
  - `test_unimplemented_diocese_of_implemented_nation_goes_to_country_page`: a US diocesan act with
    `calendar_implemented=False` appears in `Decrees-and-responsa-US.md`, not in the main page.
  - `test_religious_act_naming_a_country`: level `religious`, `nation="IT"`, `institute="Societas Iesu"`: appears in
    `Decrees-and-responsa-religious-institutes.md` under `## Societas Iesu`, and `Decrees-and-responsa-IT.md` is
    absent from `pages`.
  - `test_no_country_page`: level `other`, `nation=None` → in `Decrees-and-responsa-other.md`.
  - `test_unknown_country_code`: nation `"ZZ"` with `country_names={}` → page `Decrees-and-responsa-ZZ.md` with
    `# ZZ` in it.
  - `test_undated_sorted_last`: two acts in one section, dates `None` and `"1980-01-01"`; the dated line comes first and
    the undated one shows `????-??-??`.
  - `test_write_pages_removes_stale_pages` (uses `tempfile.TemporaryDirectory`): put `Decrees-and-responsa-FR.md` and
    `unrelated.txt` in the folder, call `write_pages({MAIN_PAGE: "x"}, dir)`; the FR file is gone, `unrelated.txt`
    stays, `MAIN_PAGE` holds `x`.
- [ ] **Step 2: Run them** — `cd scripts && python3 -m unittest notitiae.tests.test_wiki -v`. Expected: FAIL
  (`ModuleNotFoundError: notitiae.wiki`).
- [ ] **Step 3: Implement `scripts/notitiae/wiki.py`** with the signatures above and the layout from "Decisions".
  Main page: title `# Decrees and responsa ad dubia`; an intro paragraph (what the page is, the three marks, that it is
  generated from the register and must not be edited by hand, and that *Notitiae* 1965–2022 is surveyed so far); a
  totals line (counts of ✅, ⬜, ➖); sections from `group_key()` over implemented acts, with a nation heading shown as
  its country name; then `## Calendars not yet in the API`, a two-column table `Page | Acts` (pipes aligned, as
  `issues.render_table` does for MD060) linking every sub-page by wiki name (file name without `.md`), countries by
  name, then religious institutes, then other. `write_pages` creates the folder, deletes only files matching
  `Decrees-and-responsa*.md` that are not in `pages`, and writes each page with a trailing newline. `main()` loads the
  register, `load_diocese_names()` and `country_names.json`, and prints each written file with its size.
- [ ] **Step 4: Run the tests.** Expected: PASS, and the whole package suite still passes:
  `cd scripts && python3 -m unittest discover -s notitiae/tests -t .`.
- [ ] **Step 5: Render the real register and lint it** —
  `cd scripts && python3 -m notitiae.wiki && cd .. && npx --yes markdownlint-cli --config .markdownlint.yml scripts/notitiae/out/wiki/*.md`.
  Expected: about 110 files written, the main page holding the 166 implemented acts, and no lint errors.
- [ ] **Step 6: Commit** — `git add scripts/notitiae/wiki.py scripts/notitiae/tests/test_wiki.py scripts/notitiae/README.md`,
  message `feat(notitiae): render the register as wiki pages`.
