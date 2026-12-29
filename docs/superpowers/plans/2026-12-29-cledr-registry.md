# CLEDR Celebration ID Registry Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build, in CatholicOS/cledr, a machine-readable registry of canonical celebration IDs with one draft entry for
every event key the Liturgical Calendar API defines or generates, plus the tooling that mints, checks and reports it,
ready for the Catholic Engineering Task Force to review.

**Architecture:** One registry file, `data/celebration_ids.json`, is the source of truth, as crmedr's
`data/martyrology_ids.json` is for crmedr. Scripts read the API checkout, crmedr and CECDR (paths passed as arguments,
never fetched) and only ever *add* draft entries for keys the registry lacks, so a reviewed entry is never overwritten.
A linter checks the registry against the rules of the spec; a report lists every heuristic decision for review.

**Tech Stack:** Python 3 standard library only, `unittest` (as crmedr: no dependency manifest), GitHub Actions.

**Spec:** `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-1300/docs/superpowers/specs/2026-12-29-celebration-ids-design.md`

## Global Constraints

- Work in a branch of the CLEDR clone at `/home/johnrdorazio/development/CatholicOS_org/cledr` (create a git worktree
  beside it, `cledr-registry`, from `origin/main`); the PR targets `main`. Do not touch the API repository.
- Read crmedr at `/home/johnrdorazio/development/CatholicOS_org/crmedr`, CECDR at
  `/home/johnrdorazio/development/CatholicOS_org/cecdr` and the API at
  `/home/johnrdorazio/development/LiturgicalCalendar/wt-api-1300`; never write to them.
- ID form: `slug` or `owner:slug`; slug = lowercase ASCII words joined by `-` (`^[a-z0-9]+(?:-[a-z0-9]+)*$`). No `mr:`
  or other namespace prefix in the ID.
- Owner: a nation's ISO 3166-1 alpha-2 code in lowercase (`pl`), a wider region's API id (`southern-africa`), or a
  diocese's CECDR id without `circ:` (`us-boston`). Owner is set only on `kind: particular`.
- A eulogy subject takes crmedr's slug with the `MMDD-` dropped (`mr:0312-gregorius-magnus` → `gregorius-magnus`).
- Temporale IDs are short Latin nominative lemmas (`pascha`, `dominica-i-adventus`, `feria-iv-cinerum`,
  `ascensio-domini`, `pentecostes`); generated weekdays follow one pattern (`feria-iv-hebdomadae-ii-per-annum`).
- `status` is one of `draft`, `reviewed`, `provisional`. Nothing this plan writes is `reviewed`: review is the Task
  Force's.
- An entry's `cathopedia` = the QID (`^Q[0-9]+$`, never a page URL) of a `data.cathopedia.org` celebration item: an
  instance (P1) of Q514, liturgical day. A person's QID (instance of Q32) is an error, and entries name no person. API:
  `https://data.cathopedia.org/w/api.php` (`wbgetentities`, `wbsearchentities`). User agent
  `cledr-registry/0.1`; cache answers in `.cache/cathopedia/` (git-ignored).
- Do not change `LICENSE`: the CC0 switch for the IDs is the CDCF's, in preparation. The registry header states
  `"license_intent": "CC0-1.0 (IDs), pending"`.
- Store no eulogy text from crmedr's private sources; crmedr's public `i18n/{la,it,en}.json` subject names may be read.
- Every script runs from the repo root as `python3 scripts/<name>.py …`; tests run with
  `python3 -m unittest discover -s tests`.

## Review Focus

1. A rerun of a mint script after the Task Force has edited an entry must leave that entry byte-identical (add-only).
2. A key that the API declares in several missals or layers (`StPeterClaver` in 2002, IT_1983, US_2011) yields one
   entry, not one per file; a key reused for different saints (`StIsidore` before #939) must not silently merge.
3. A diocesan row whose `action` is absent is a `createNew` (the API treats it so); the inventory must not drop it.
4. Two keys merged into one ID that one calendar would both define (on its inheritance chain) are a lint error.
5. A crmedr slug flagged in crmedr#324 (names two subjects without its day) must not be adopted silently: the report
   lists every entry that takes one.

---

### Task 1: The LitCal key inventory

**Files:**

- Create: `scripts/litcal_inventory.py`, `data/litcal_keys.json` (generated), `tests/test_litcal_inventory.py`,
  `tests/fixtures/api/` (a minimal API tree: one Roman missal, the temporale, one nation with a wider region, one
  diocese with an actionless row, one Ambrosian missal), `.gitignore` (`.cache/`, `__pycache__/`).

**Interfaces:**

- Produces: `build_inventory(api_root: Path) -> dict` and the file `data/litcal_keys.json`:
  `{"api_commit": str, "keys": {key: {"rite": ["roman"|"ambrosian", …], "kind_hint": "temporale"|"sanctorale",
  "layers": [{"layer": str, "rite": str, "action": str, "month": int|None, "day": int|None}], "names": {locale: str}}},
  "calendars": {calendar_id: {"type": "nation"|"wider_region"|"diocese", "parents": [calendar_id]}}}`.
  `rite` lists every rite whose data declares the key (143 keys, `Advent1` among them, are in both), and each layer
  carries its own `rite`, so a key shared by the two rites keeps both. `layer` is `missal:<folder>`, `nation:<ISO>`, `wider_region:<id>`, `diocese:<diocese_id>` or `temporale`.
  `names` holds each i18n file's name for the key (Latin first when present).
- CLI: `python3 scripts/litcal_inventory.py <api_root>` writes `data/litcal_keys.json`, keys sorted.

- [ ] **Step 1: Write the failing tests** in `tests/test_litcal_inventory.py` against `tests/fixtures/api/`:
  `test_key_in_two_missals_is_one_entry_with_two_layers` (fixture `StPeterClaver` in two missal folders → one key,
  `len(layers) == 2`); `test_actionless_diocesan_row_is_createNew` (`layers[0]["action"] == "createNew"`);
  `test_diocese_parents_are_its_nation_then_regions` (`calendars["diocese:testdi_xx"]["parents"] ==
  ["nation:XX", "wider_region:testregion"]`); `test_latin_name_comes_first` (`next(iter(names)) == "la"`);
  `test_temporale_keys_have_kind_hint_temporale`; `test_ambrosian_key_has_rite_ambrosian`.
- [ ] **Step 2: Run** `python3 -m unittest tests.test_litcal_inventory -v`. Expected: FAIL (module missing).
- [ ] **Step 3: Implement** `build_inventory()`. Read `jsondata/sourcedata/rite/{roman,ambrosian}/missals/*/` (structure
  file `{folder}/{folder}.json`, Roman temporale `rite/roman/missals/propriumdetempore/propriumdetempore.json`, Ambrosian
  `rite/ambrosian/missals/propriumdetempore/`: every missal folder is read alike), `calendars/nations/{ISO}/{ISO}.json`,
  `calendars/wider_regions/{id}/{id}.json`, `calendars/dioceses/{ISO}/{diocese_id}/*.json` (the folder name is the
  `diocese_id`; the file name is the diocese's name), each with its `i18n/` folder. A row's key is
  `liturgical_event.event_key` (or `event_key`), its action `metadata.action` defaulting to `createNew`. A nation's
  parents are its `metadata.wider_regions` (or the deprecated `wider_region`). `api_commit` from
  `git -C <api_root> rev-parse HEAD`.
- [ ] **Step 4: Run** the tests. Expected: PASS. Then
  `python3 scripts/litcal_inventory.py /home/johnrdorazio/development/LiturgicalCalendar/wt-api-1300` and check
  `python3 -c "import json;print(len(json.load(open('data/litcal_keys.json'))['keys']))"` prints about 712 (record the
  exact count in the commit message).
- [ ] **Step 5: Commit** `feat: inventory of the API's event keys`.

### Task 2: The registry format and its linter

**Files:**

- Create: `data/celebration_ids.json` (header only: `$comment`, `license_intent`, `id_scheme`, `entry_count: 0`,
  `entries: []`), `scripts/lint_registry.py`, `tests/test_lint_registry.py`, `tests/fixtures/crmedr/` and
  `tests/fixtures/cecdr/` (a few entries each).

**Interfaces:**

- Consumes: `data/litcal_keys.json` (Task 1).
- Produces: entry shape `{"id", "rite": ["roman"]|["ambrosian"]|["roman","ambrosian"], "owner": str|None,
  "kind": "temporale"|"sanctorale"|"generic"|"particular", "cathopedia": str|None, "martyrology": [str],
  "title_la": str|None, "source": str|None, "litcal_keys": [str], "status", "match": str, "note": str|None}`.
  `match` records how the draft was made: `curated`, `same-day`, `other-day`, `minted`, `pattern`.
  `lint(registry: dict, inventory: dict, crmedr_root: Path, cecdr_root: Path) -> list[Finding]`, with
  `Finding = namedtuple("Finding", "level code id message")`, `level` `error` or `warning`.
  `load_registry(path) -> dict` and `save_registry(path, registry)`: entries sorted by `id`, JSON with
  `ensure_ascii=False`, indent 2, trailing newline, `entry_count` recomputed.
- CLI: `python3 scripts/lint_registry.py <crmedr_root> <cecdr_root>`; exit 1 on any error.

- [ ] **Step 1: Write the failing tests**, one per check, each building a tiny registry in memory:
  `grammar` (`"Gregorius-Magnus"` and `"mr:gregorius-magnus"` are errors); `unique-id`; `key-once` (a litcal key in
  two entries); `key-coverage` (an inventory key in no entry is an error, a registry key not in the inventory is an
  error); `owner-kind` (owner on a non-particular entry, or a particular entry without one, is an error);
  `owner-known` (`xx` not a nation of the inventory, `nowhere` not a region, `zz-unknown` not a CECDR id: errors);
  `martyrology-known` (an `mr:` id absent from crmedr's current or deprecated entries is an error);
  `qid-form` (`"https://…"` is an error); `provisional-has-no-eulogy` (status `provisional` with a non-empty
  `martyrology` is an error); `merge-collision` (an entry whose two keys are both `createNew` on layers of one
  calendar's chain, e.g. `missal:propriumdesanctis_1970` and `nation:PL`, is an error; on `nation:PL` and `nation:IT`
  it is not); `day-collision-slug` (an entry adopting a slug listed in `data/crmedr_ambiguous_slugs.json` is a warning
  naming crmedr#324); and `test_save_registry_is_stable` (load → save → bytes unchanged).
- [ ] **Step 2: Run** `python3 -m unittest tests.test_lint_registry -v`. Expected: FAIL.
- [ ] **Step 3: Implement** the checks and the loader. A calendar's chain is the calendar, its parents, and every
  `missal:` and `temporale` layer of its rite. Create `data/crmedr_ambiguous_slugs.json` with the 15 slugs of
  crmedr#324 (`andreas-et-socii`, `beatrix-estensis`, `claudius-et-socii`, `elias-et-socii`, `eusebius-et-socii`,
  `faustus-et-socii`, `felix-nolae`, `gerardus-claravallensis`, `ioannes-bonus`, `iosephus-tuan`, `maria-a-iesu`,
  `petrus-de-alcantara`, `petrus-et-socii`, `quirinus-romae`, `straton-et-socii`) and the 5 to confirm
  (`macedonius-et-socii`, `martyres-alexandriae`, `plurimi-martyres-alexandriae`, `serapion-alexandriae`,
  `marcus-antonius-durando`), each with `"issue": "CatholicOS/crmedr#324"`. A CECDR owner `x` is known when
  `circ:x` is an id in `cecdr/data/circumscriptions.json`.
- [ ] **Step 4: Run** the tests. Expected: PASS. `python3 scripts/lint_registry.py …` on the empty registry: exit 1,
  only `key-coverage` errors.
- [ ] **Step 5: Commit** `feat: registry format and linter`.

### Task 3: The temporale lemmas

**Files:**

- Create: `data/temporale_curated.json` (`{key: {"id", "title_la", "rite"}}` for every inventory key with
  `kind_hint: temporale`), `data/weekday_patterns.json`, `scripts/mint_temporale.py`,
  `tests/test_mint_temporale.py`.

**Interfaces:**

- Consumes: `load_registry`, `save_registry` (Task 2); `data/litcal_keys.json` (Task 1).
- Produces: `weekday_id(key: str) -> str | None` and `add_temporale(registry, inventory) -> int` (entries added).
  Patterns are regexes over the generated keys, each with an ID template. Day words: Monday `feria-ii`, Tuesday
  `feria-iii`, Wednesday `feria-iv`, Thursday `feria-v`, Friday `feria-vi`, Saturday `sabbatum`; week numbers as
  lowercase Roman numerals. Season tails: `per-annum` (`OrdWeekday`), `adventus` (`AdventWeekday`), `quadragesimae`
  (`LentWeekday`), `paschae` (`EasterWeekday`); Advent and Christmas weekdays named by date: `dies-xvii-decembris`,
  `dies-ii-ianuarii`. Ambrosian weekday keys (`AfterPentecostWeekday…`, `AfterEpiphanyWeekday…`, `AdventWeekday`
  of six weeks) get patterns of their own in the same file, marked `"rite": "ambrosian"`.

- [ ] **Step 1: Write the failing tests:** `weekday_id('OrdWeekday2Wednesday') == 'feria-iv-hebdomadae-ii-per-annum'`;
  `weekday_id('OrdWeekday34Saturday') == 'sabbatum-hebdomadae-xxxiv-per-annum'`;
  `weekday_id('LentWeekday1Monday') == 'feria-ii-hebdomadae-i-quadragesimae'`;
  `weekday_id('AdventWeekdayDec17') == 'dies-xvii-decembris'`; `weekday_id('Easter') is None`;
  `test_every_weekday_key_in_the_golden_masters_has_a_pattern` (scan the `event_key` of every
  `phpunit_tests/fixtures/golden-master/*.json` in the API; each key that is in no inventory layer, and is not
  derived from a base key (a `_vigil` suffix such as `Advent1_vigil`, or a group member's `{diocese}_{key}`), must match
  a pattern); `test_curated_covers_every_temporale_key`; `test_rerun_adds_nothing` (second `add_temporale` returns 0 and
  the file is unchanged).
- [ ] **Step 2: Run** `python3 -m unittest tests.test_mint_temporale -v`. Expected: FAIL.
- [ ] **Step 3: Write** `data/temporale_curated.json` (one lemma per key, from the Missal's Latin title in the API's
  `la` i18n, shortened to its nominative core: `Easter` → `pascha`, `Advent1` → `dominica-i-adventus`, `AshWednesday`
  → `feria-iv-cinerum`, `Ascension` → `ascensio-domini`, `Pentecost` → `pentecostes`) and the patterns; implement the
  script, which adds one entry per curated key (`kind: temporale`, `match: curated`, `status: draft`,
  `source: "missale_romanum"` or the Ambrosian Missal's CLBDR key) and one per pattern-generated key it finds in the
  golden masters (`match: pattern`). A Roman and an Ambrosian key with the same lemma are two entries of one ID only if
  they are the same day; otherwise the Ambrosian takes its own lemma (spec rule 8): record any such case in `note`.
- [ ] **Step 4: Run** the tests. Expected: PASS. Run the script on the real inventory; record the count added.
- [ ] **Step 5: Commit** `feat: temporale lemmas and weekday patterns`.

### Task 4: Sanctorale drafts from crmedr

**Files:**

- Create: `scripts/mint_sanctorale.py`, `scripts/slugs.py`, `data/sanctorale_curated.json`,
  `docs/mint-report.md` (generated), `tests/test_mint_sanctorale.py`, `tests/test_slugs.py`.

**Interfaces:**

- Consumes: Tasks 1-2; crmedr's `data/martyrology_ids.json` and `i18n/{la,it,en}.json`.
- Produces: in `scripts/slugs.py`, `fold(text: str) -> str` (NFKD, `æ`→`ae`, `œ`→`oe`, drop combining marks,
  lowercase) and `propose_slug(title: str) -> str` (fold, drop the honorifics `sanctus sancta sancti sanctae beatus
  beata beati beatae s b ss bb`, cut at the first comma, words joined by `-`); in `scripts/mint_sanctorale.py`,
  `match(key_info: dict, crmedr: Crmedr) -> Match` with `Match = namedtuple("Match", "tier eulogy_ids slug")`,
  `tier` one of `same-day`, `other-day`, `none`; and `add_sanctorale(registry, inventory, crmedr, cecdr) -> int`.
- `data/sanctorale_curated.json` is `{key: {"id"?, "kind"?, "owner"?, "martyrology"?, "status"?, "note"?}}` and always beats
  the matcher. Seed it with the generic celebrations (spec rule 6): the API's cathedral-dedication, own-church
  dedication and unknown-date dedication keys (find them by their `la` names, *Dedicatio ecclesiae cathedralis* etc.),
  `kind: generic`, IDs `dedicatio-ecclesiae-cathedralis`, `dedicatio-ecclesiae-propriae`,
  `dedicatio-ecclesiae-cuius-dies-ignoratur`; and the Baptist pair, `nativitas-ioannis-baptistae` and
  `passio-ioannis-baptistae`, each with both eulogies `mr:0624-ioannes-baptista` and `mr:0829-ioannes-baptista`; and the
  saints of proper calendars beatified or canonized after 2004 with no eulogy (spec rule 7), each `kind: sanctorale`,
  `owner: null`, `status: provisional`, starting with `BlStefanWyszynski` (Poland) and the others the spec names that the
  inventory holds (Benedict Daswa, Miroslav Bulešić, Clara Fey); the report's provisional list shows them. A saint whose
  eulogy a decree issued is never provisional, even when crmedr has no entry for it yet: search `docs/decrees/` in the
  API for *elogium* first, and seed each one found with `status: draft` and a `note` citing the decree, which overrides
  the universal layer's default below. Paul VI is such a saint (`StPaulVI`, Prot. N. 29/19, a 29 May elogium): his
  entry waits for crmedr's ID, and the report lists it among the eulogies crmedr has yet to mint.

- [ ] **Step 1: Write the failing tests:** `fold('Beatæ Mariæ')=='beatae mariae'`;
  `propose_slug('Sancti Stanislai, episcopi et martyris') == 'stanislai'` (a placeholder the review corrects; the test
  pins that no honorific or descriptor survives); `test_same_day_name_match` (fixture `StGregoryGreat`, 3 September,
  names "Gregorio Magno" → tier `same-day`, slug `gregorius-magnus`); `test_other_day_unique_match` (a key kept on a
  day with no matching eulogy but one unique match elsewhere → `other-day`); `test_no_match_mints_particular_with_owner`
  (a `nation:PL` createNew with no eulogy → entry `kind: particular`, `owner: "pl"`, id `pl:<propose_slug>`,
  `match: minted`, `status: draft`); `test_no_match_in_diocese_uses_cecdr_owner` (fixture diocese `boston_us` whose
  CECDR entry is `circ:us-boston` → owner `us-boston`); `test_key_in_two_missals_makes_one_entry`;
  `test_curated_beats_matcher`; `test_curated_status_makes_wyszynski_provisional` (fixture `nation:PL` createNew
  `BlStefanWyszynski`, no eulogy, curated `status: provisional` → `status: provisional`, `owner: null`, `kind:
  sanctorale`, not `pl:`); `test_decree_eulogy_is_not_provisional` (fixture `StPaulVI`, no crmedr eulogy, curated
  `status: draft` with its decree note → `status: draft`, listed in the report's eulogies to mint);
  `test_rerun_leaves_edited_entry_unchanged` (edit an added entry's `cathopedia`, rerun,
  entry identical); `test_report_lists_heuristic_and_ambiguous` (report contains every `other-day` and `minted` entry
  and every entry whose slug is in `data/crmedr_ambiguous_slugs.json`).
- [ ] **Step 2: Run** `python3 -m unittest tests.test_slugs tests.test_mint_sanctorale -v`. Expected: FAIL.
- [ ] **Step 3: Implement.** Name tokens: fold every name of the key and every crmedr subject name, drop the stop
  words of honorifics, titles and connectives in en/it/la/es/fr/de/pt/nl/pl/hu/sk/vi, keep words of 3+ letters; a match
  needs every token of the eulogy's slug or a majority of the key's tokens. Same-day first; otherwise across all days,
  accepted only if exactly one slug matches. A key matched to several eulogies of one slug lists them all in
  `martyrology`. When no eulogy matches, the owner is the layer the key is created on (missal → universal: the key
  becomes `kind: sanctorale` with no owner and `status: provisional`, spec rule 7, which also covers a saint of a
  proper calendar beatified or canonized after 2004: `data/sanctorale_curated.json` may set its `status`; nation → its
  ISO in lowercase;
  wider region → its id; diocese → its CECDR id via `cecdr.litcal_id`). `title_la` from the key's `la` name.
  `source`: the first layer's missal folder, or the decree `url` of the row. The report (`docs/mint-report.md`,
  regenerated on every run) has one table per tier, plus the ambiguous-slug list and the provisional list.
- [ ] **Step 4: Run** the tests. Expected: PASS. Run on the real data, then
  `python3 scripts/lint_registry.py <crmedr> <cecdr>`: expected no `key-coverage` errors; record the remaining
  errors and warnings in the commit message (merge collisions here are data findings for the API, spec "The API
  swap": list them in the report under "Collisions to fix in the API", not by changing entries).
- [ ] **Step 5: Commit** `feat: sanctorale drafts matched to crmedr eulogies`.

### Task 5: Cathopedia QIDs

**Files:**

- Create: `scripts/cathopedia.py`, `data/cathopedia_review.json` (generated), `tests/test_cathopedia.py`,
  `tests/fixtures/cathopedia/` (recorded `wbgetentities` and `wbsearchentities` answers).

**Interfaces:**

- Consumes: Tasks 2 and 4.
- Produces: `check(registry, fetch) -> list[Finding]` (QIDs that do not exist, redirect, or are not an instance of Q514) and
  `suggest(registry, inventory, crmedr, fetch) -> dict` (for each entry without a QID, the celebration items among the
  results of a search by the inventory's `names["it"]` of the entry's first `litcal_keys` key that has one, else its
  crmedr Italian subject name, an item whose P59 is one of the entry's
  `litcal_keys` first: `{id: [{"qid", "label", "description"}]}`). Entries with no candidate are where a celebration
  item is to be created. `fetch(params: dict)
  -> dict` is injected; the real one calls the API with the user agent and the cache of Global Constraints.
- CLI: `python3 scripts/cathopedia.py check|suggest <crmedr_root>` (it reads `data/litcal_keys.json` for the inventory); `suggest` writes `data/cathopedia_review.json` and
  never the registry. The Task Force copies accepted QIDs into entries.

- [ ] **Step 1: Write the failing tests** with a fake `fetch` over the fixtures: `test_celebration_qid_passes` (Q1007);
  `test_person_qid_is_an_error` (Q970, instance of Q32); `test_missing_qid_is_an_error`;
  `test_redirected_qid_is_reported_with_target`; `test_suggest_keeps_only_celebration_items` (entry `gregorius-magnus`
  → `Q1007`, not `Q970`); `test_suggest_puts_a_matching_litcal_key_first` (P59 `StGregoryGreat`);
  `test_suggest_skips_entries_with_a_qid`; `test_suggest_uses_the_inventory_name_without_a_eulogy` (entry
  `pl:maria-regina-poloniae`, no `martyrology`, inventory `it` name "Beata Vergine Maria Regina della Polonia" → the
  search is made with that name).
- [ ] **Step 2: Run** `python3 -m unittest tests.test_cathopedia -v`. Expected: FAIL.
- [ ] **Step 3: Implement**, batching `wbgetentities` 50 ids per call.
- [ ] **Step 4: Run** the tests. Expected: PASS. Run `suggest` against the live API once; record how many entries got
  at least one candidate.
- [ ] **Step 5: Commit** `feat: Cathopedia QID check and suggestions`.

### Task 6: Documentation, CI and the pull request

**Files:**

- Modify: `README.md` (a "Celebration ID registry" section: the rules, summarised with a link to the API spec; the
  fields; the scripts in run order; how the Task Force reviews: edit an entry, set `status: reviewed`, run the linter).
- Create: `.github/workflows/registry.yml`: on push and pull request, check out this repo plus `CatholicOS/crmedr`
  and `CatholicOS/cecdr`, run `python3 -m unittest discover -s tests` and `python3 scripts/lint_registry.py crmedr
  cecdr`. The lint step fails on errors only.

- [ ] **Step 1: Write** the README section and workflow; run `npx --yes markdownlint-cli README.md docs/*.md`.
  Expected: no errors.
- [ ] **Step 2: Run** the whole suite and the linter. Expected: all tests pass; linter exit 0, or the only errors are
  the merge collisions listed in the report. Then list those collisions, with the API issue that fixes them, in
  `data/lint_allow.json`, which the linter reports as warnings; every other error still fails CI. Never make the lint
  step `continue-on-error`, which would let any later error pass.
- [ ] **Step 3: Commit** `docs: registry README and CI`, push the branch, open the PR against `main` with the entry
  counts by `kind`, `match` and `status`, the collision list, and a link to API#1300 and crmedr#324.
