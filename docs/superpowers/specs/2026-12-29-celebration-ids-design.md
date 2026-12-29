# Canonical celebration IDs (CLEDR) and the v6 event-key swap: design

Issue: #1300. Status: draft for review. Related: CatholicOS/crmedr#324 (slugs that collide without the day).

## Intent

Today an event key is built from the saint's English name, honorific included (`StLouis`, `BlAndreGrasset`). So a
canonization breaks the key (`Bl…` → `St…`) together with every calendar, translation and client that names it, and a
bare name is ambiguous (`StLouis` was taken for Aloysius Gonzaga while cross-checking the Italian names).

The goal is an identifier for each celebration that nothing in its history can break: not a canonization, a rename, a
move to another day or a new Missal edition. It is minted once, by rules shared with the Martyrology registry
(CatholicOS/crmedr), and held in a registry of its own, CLEDR (CatholicOS/cledr). The API's event keys become these IDs
in v6, in one clean swap: the API mostly outputs keys, and the few requests that take one (see "The API swap") take
the new IDs from v6 on, with no period in which old keys are also accepted.

A second aim: a national or diocesan office writing its calendar data should find most of its proper celebrations
already identified in the Martyrology catalogue, and refer to them by the same slug.

## Goals

- One ID per celebration, stable across canonization, renaming, moves and Missal editions.
- IDs aligned with crmedr's slugs wherever the celebration's subject has a eulogy.
- One rule for minting IDs for everything else: the temporale, generic celebrations, and particular celebrations with
  no eulogy.
- A machine-readable CLEDR registry that is the authority, and an API swap driven entirely by it.

## Non-goals

- Changing any celebration's date, grade, name or rank: the swap renames keys only.
- Encoding an edition, a day or a rank in the ID. They are registry attributes.
- Changing crmedr's own IDs, or the API's diocese and wider region IDs.
- Supporting the old keys in v6, beyond publishing the mapping (see "The API swap").

## Anti-goals

- An ID that has to change after v6. A second rename is the failure this design exists to prevent.
- An ID that carries a day: celebrations move (St Jane Frances de Chantal from 12 December to 12 August in 2000, every
  national `moveEvent` row), and the day a calendar keeps a saint is often not the eulogy's day.
- An ID that only a reader of English can recognise as the same saint as the Martyrology's.

## What the data shows

Measured on 29 December 2026, by a heuristic match (day and name) that the registry review must confirm:

- **The API's keys.** 712 distinct keys in the source data of both rites; 420 begin with an honorific. 65 are
  hard-coded in `src/`, nearly all of them temporale keys. The temporale has 76 Roman and 43 Ambrosian keys, plus the
  weekday keys the engine generates (`OrdWeekday2Wednesday`). Keys also appear in 62 missal i18n files (the Weblate
  keys), 111 lectionary files, 144 calendar files, the decrees, the composite `{diocese}_{key}` and `…_vigil` keys,
  `name_key` suffixes (`StCatherineSiena_1970`) and in 33 Frontend scripts. `CommonDef.json#/definitions/EventKey`
  pins today's CamelCase shape.
- **Eulogies.** Of 767 sanctorale and proper celebration rows (both rites' sanctorale, and every national, wider region
  and diocesan `createNew`), about 670 match a eulogy of the editio altera 2004, local saints included (Suitbert,
  Liudger, Lydwina, Ivo, Remigius, most Polish saints and blesseds).
- **The day differs.** A proper calendar often keeps a saint on another day than the eulogy's: St Stanislaus Kostka
  (eulogy 15 August, Poland 18 September), St John Sarkander (17 March, Poland 30 May), St Gaspar del Bufalo
  (28 December, Rome 21 October).
- **No eulogy in the 2004 edition, about 100.** About 15 beatified or canonized after 2004 (Paul VI, Wyszyński,
  Benedict Daswa, Bulešić, Clara Fey), some of whom have one from a later decree: Paul VI's, of 29 May, came with the
  decree of 25 January 2019 (Prot. N. 29/19); about 40 not about a person: Marian titles (Częstochowa, Queen of Poland, Salus Populi Romani), dedication
  anniversaries, collective feasts (All Saints of Africa, of Sicily, of the Roman Church), a Eucharistic miracle, civil
  days (Canada Day, Thanksgiving); the rest are companions in a group eulogy (the Gorcum and Košice martyrs), whom only
  crmedr's person IDs name, or saints under another name.
- **crmedr's slugs without the day.** The 4,640 current eulogies have 4,588 distinct slugs; 50 recur on more than one
  day. Most of those are one saint with two eulogies (`gregorius-magnus` on 12 March and 3 September) or on adjacent
  days (`pius-x`). 15 name different subjects, by the registry's own dates and countries: homonyms (`ioannes-bonus`,
  `maria-a-iesu`, `petrus-de-alcantara`, `felix-nolae`, `beatrix-estensis`) and different groups under one slug
  (`claudius-et-socii`, `faustus-et-socii`); 5 more need confirming (`martyres-alexandriae`, among others). crmedr's day
  keeps them apart; without the day they need a disambiguator, which crmedr#324 asks crmedr to give them.
- **Cathopedia.** The Wikibase at data.cathopedia.org has two kinds of item. A person (instance of Q32, human person)
  carries the eulogy IDs (P71) and the person IDs (P76): Q970 Gregorio Magno, Q4958 Stanislao Kostka. A celebration
  (instance of Q514, liturgical day) celebrates (P58) a person or a mystery and carries the API's key (P59): Q1007 Saint
  Gregory the Great, which celebrates Q970; Q560 Transfiguration of the Lord, which celebrates Q453, the Transfiguration
  of Jesus. Only the celebration states the link; the person has none back. Most saints have a person item and no
  celebration item yet, and there is none of either kind for Queen of Poland. Q1007 also carries the General Roman
  Calendar's rank, precedence and season, which belong to that calendar, not to the celebration. Its API is reachable
  from a script.
- **CECDR** (CatholicOS/cecdr) has an ID for every diocese the API knows (`circ:us-boston`), cross-referenced by the
  API's `diocese_id`.

## Approaches considered

- **Key form.** (A) crmedr's own form, day included (`0825-ludovicus`); (B) undated honorific-free English
  (`LouisOfFrance`); (C) crmedr's Latin slug without the day. **Chosen: C.** A carries a day, which breaks on a move; B
  does not align with the Martyrology catalogue. C keeps the alignment, and the slug is what stays the same across one
  saint's several eulogies.
- **The temporale.** (A) the Missal's full Latin title (`dominica-paschae-in-resurrectione-domini`); (B) a short
  nominative lemma, like crmedr's manual overrides for feasts (`pascha`). **Chosen: B**, shorter.
- **The string the API outputs.** (A) the full CLEDR ID with its namespace (`cledr:gregorius-magnus`); (B) the ID
  without it. **Chosen: B.** The namespaces of crmedr, CECDR and CLEDR are placeholders pending a committee decision;
  B keeps a prefix change away from the API and its clients.
- **Links to Cathopedia.** (A) the registry stores a QID per entry; (B) Cathopedia's items reference the CLEDR IDs and
  the registry stores no QID. **Chosen: B.** The slugs settle identity on their own (rule 3), and a registry has no
  need to reference the ontology: the ontology references the registries and is constrained by them, as Wikidata can
  reference Unicode's CLDR while CLDR has no need to reference Wikidata. crmedr refers to Wikidata or Cathopedia items
  only to tell apart the same-named persons and places a eulogy names, where the text alone is ambiguous; a catalogue
  of celebrations has no such need.
- **Order of work.** (A) build and review the registry in CLEDR, then swap the API from it; (B) mint in the API, fill
  CLEDR afterwards. **Chosen: A.** CLEDR is the authority, and IDs minted before review could need a second rename.

## The ID rules

1. **Form.** `slug`, or `owner:slug` for a particular celebration with no eulogy (rule 5). Lowercase ASCII, words
   joined by `-`. No namespace prefix in the API: the namespace lives in the registry.
2. **The ID names the celebration, not its subject.** A celebration whose subject has a eulogy takes the eulogy's
   crmedr slug, the `MMDD-` part dropped. The ID has no date anchor, unlike the crmedr ID: in the Martyrology a
   eulogy's day is fixed, while in the liturgy a celebration can be moved from one day to another. A saint with several
   eulogies keeps one slug. Where one subject has more than
   one celebration in a calendar, each takes an event lemma, as crmedr already does for `ioseph-opifex` and
   `cathedra-petri-apostoli`: `nativitas-ioannis-baptistae` and `passio-ioannis-baptistae`, both still linked to the
   Baptist's eulogies. A celebration of several saints takes the slug of the eulogy that names them
   together (`basilius-magnus-et-gregorius-nazianzenus`); where none does, the slug is minted by crmedr's rule for pairs
   (`-et-<second>`) and groups (`-et-socii`). The ID does not depend on the calendar that keeps it: Poland's St
   Adalbert and the universal one are one ID.
3. **Identity.** The slug settles identity: two celebrations with one slug are one celebration, and two celebrations
   are never given one slug. A crmedr slug that names
   two subjects without its day is disambiguated in crmedr itself (crmedr#324), and CLEDR aligns with the revised slug.
   When a slug CLEDR mints would name two subjects, the one minted later adds crmedr's place genitive or its
   distinguishing name element, as crmedr does within a day (`remigius-remorum`, `remigius-rothomagi`). An ID once
   minted is never re-minted, except a provisional one (rule 7).
4. **The temporale** takes a short nominative lemma: `pascha`, `dominica-i-adventus`, `feria-iv-cinerum`,
   `ascensio-domini`, `pentecostes`. Each is a decision recorded in the registry. The weekdays the engine generates
   follow one pattern, e.g. `feria-iv-hebdomadae-ii-per-annum`.
5. **A particular celebration without a eulogy** (Queen of Poland, Częstochowa, All Saints of Africa) takes an owner
   segment: the nation's ISO 3166-1 alpha-2 code in lowercase (`pl:`), the wider region's ID (`southern-africa:`), or
   the diocese's CECDR ID without `circ:` (`us-boston:`). Its slug is minted by crmedr's rules from the Latin decree,
   or the vernacular one where there is no Latin, ASCII-folded without accents: `pl:maria-regina-poloniae`.
6. **A generic celebration**, one the Missal and the Table of Liturgical Days define for every church (the dedication
   of the cathedral, of one's own church, of a church whose date of dedication is unknown), is universal: one slug
   without an owner, shared by every calendar that keeps it.
7. **Saints beatified or canonized after 2004.** The Dicastery issues eulogies for many of them in its decrees, at times
   announced at the canonization itself; crmedr is expected to mint IDs for those, and CLEDR aligns with them. Where no
   eulogy has been established, CLEDR mints a **provisional** ID by crmedr's rules. A provisional ID may settle into
   another when a eulogy is established or published, so it need not belong to the latest published release of the
   registry, and the registry marks it as such.
8. **Rank and rite are data.** Saint or blessed is a registry attribute, so a canonization leaves the ID unchanged. The
   Ambrosian rite shares the scheme: a saint kept in both rites has one ID; the Ambrosian temporale mints its own
   lemmas, and a lemma that coincides with a Roman one (`dominica-i-adventus`) is harmless, as no response mixes the
   rites. The registry records each entry's rite.

## A response may carry an ID more than once

The same ID can appear twice in one response: in a liturgical year that holds the same celebration at its beginning
and its end, and in a group of dioceses, where two members each keep their cathedral's dedication. The engine labels
each occurrence from the calendar it belongs to.

Today a group response gives a member's celebration the composite key `{diocese_id}_{event_key}`. That key does two
jobs: it keeps entries apart in `LiturgicalEventCollection`, which stores events by key alone, and it is the only
structured way a client can tell which diocese keeps an event (`beside_group_member`, which keeps the celebration out of
precedence, is not in the output). In v6 the two jobs separate:

- The engine keeps a distinct key per diocese internally, so members keeping the same celebration do not overwrite
  each other.
- The output gives the bare ID, plus a field naming the diocese by its `diocese_id`.

## The CLEDR registry

A machine-readable file in CLEDR (its name and layout are the builder's), one entry per celebration, with:

- `id`, `rite` (one or both), `owner` (null, or the nation, region or circumscription), `kind` (temporale, sanctorale,
  generic, particular);
- `martyrology`: the crmedr eulogy IDs, or the person IDs for a companion inside a group eulogy;
- `title_la`, and `source`: the Missal edition (its CLBDR key) or the decree;
- `litcal_keys`: every current LitCal key that becomes this ID (several keys can merge into one: the same saint under
  different keys in different calendars);
- `status`: draft, reviewed, or provisional (rule 7).

The IDs themselves are to be CC0; the CDCF holds the rights to CLEDR and crmedr.

The Catholic Engineering Task Force reviews the registry. The review confirms or corrects each heuristic match and
mints the IDs with no eulogy. Entries may ship as drafts or provisional IDs.

No entry holds a Wikidata or Cathopedia QID. Person QIDs would have a use only if a reader one day showed a card for
each person a celebration names, and even then they would belong to those mentions, not to the catalogue.

## Cathopedia, which refers to CLEDR

Authority runs one way. The Dicasteries of the Holy See, the Bishops' Conferences and the dioceses are the ecclesial
authority; the texts they promulgate (the Martyrology, the Missal, the decrees) are the textual authority; the
registries are derived from the texts, give each thing a unique ID, and constrain it to represent its source
faithfully; an ontology expresses the relationships between persons, places and celebrations and resolves
ambiguities, taking its values from the registries rather than dictating them. So CLEDR informs and constrains
Cathopedia, whose celebration items reference CLEDR, and does not depend on it. These rules for its items were agreed
with the Task Force:

- **A celebration item does not depend on a calendar**, as a CLEDR ID does not. It states what is celebrated (P58), its
  eulogies (P71), its titles, and the celebration's ID (today the API's key, P59; from v6 the CLEDR ID).
- **Each fact is stated once.** "Celebrates" is stated on the celebration only; a person's celebrations are found by
  querying the inverse, so the two sides cannot drift. No property names a calendar (no "celebrated in the General
  Roman Calendar").
- **What a calendar does with a celebration is a qualified statement on the celebration:** an "observed in" statement
  whose value is the calendar's item, with the rank, the day and the years in force as qualifiers, and the decree's item
  as its reference. Q1007's rank, precedence and season move into its General Roman Calendar statement; Poland's
  solemnity of St Adalbert is a second statement on the same celebration, referenced by Poland's decree. The API's
  source data stays the authority for every calendar's rows; Cathopedia states them with their sources.

The registry covers the API's celebrations (about 880 keys), not every crmedr slug; the crmedr-wide collisions are
settled once, in crmedr (crmedr#324), so that an office can later claim any bare slug safely.

CLEDR's current `liturgical_events.md` (a mapping of LitCal, romcal and ePrex keys) is the starting point for its
`litcal_keys`.

## The API swap (v6)

Once the registry is reviewed:

- One script, driven by the registry's `litcal_keys`, rewrites every key in the source data (missals, calendars,
  decrees, lectionaries, every i18n file, `name_key` references), the engine's hard-coded keys, the schemas (the
  `EventKey` pattern, `openapi.json`), the tests and the golden masters.
- Group responses output the bare ID plus the member's `diocese_id`, and keep the per-diocese key internal (see
  above). The `_vigil` suffix and the `_<n>` suffix for a
  second celebration of one kind get a form that fits the new syntax.
- The API publishes the old→new mapping with the release, and the release notes point clients to it.
- Requests that carry keys take only the new IDs, and the release notes list them, with the mapping as the way to
  migrate. An old key there is rejected as unknown, or not found.
  - Reads, open to every client: the `holydays_of_obligation` parameter of `/calendar` (its keys, `StJoseph` among
    them, are the engine's hard-coded `HolyDaysOfObligation` list), and `GET /lectionary/{rite}/{section}/{event_key}`
    (`/lectionary/roman/sanctorale/StJoseph`).
  - The editor's writes, whose paths or payloads name keys: `PUT`, `PATCH` and `DELETE /missals/{missal_id}/{event_key}`,
    `DELETE /temporale/{event_key}` and the `/temporale` payloads, and the calendar data, decrees and tests sent to
    `/data`, `/decrees` and `/tests`.
- Weblate: the i18n files are renamed in the same commit, so their translations carry over rather than being
  re-translated; the components are locked during the swap.
- Stored data that names keys (change requests, outbox rows) is migrated, and the migration refuses to run while live
  rows name a key the mapping lacks, as the wider region ID migration did (#1018).
- If merging old keys into one ID would give one calendar two rows for the same ID, that is a data error, fixed in its
  own pull request before the swap; the swap script refuses such a collision, so the swap stays a rename.
- The XML output, which uses event keys as element names (`HolydaysOfObligation`), changes shape: an ID with an owner
  segment (`pl:…`) is not a usable element name.
- ICS: each event's UID is built from its key, so a subscription to the v6 endpoint (or to `api/dev`, once the swap
  merges into development) sees every event replaced once. Each version is its own deployment (`api/v4`, `api/v5`,
  `api/dev`), so a subscription to `api/v5` keeps the old keys and UIDs. `api/v5` stays available for six months after
  v6 is released, so clients can adopt v6 in their own time; the release notes say so.
- The Frontend and the component libraries move to the new keys in the same release.

## Deferred

- Whether v6 waits for crmedr's committee to freeze the slugs CLEDR uses: one thing at a time.

## Left to the builder

- The registry file's name, layout and validation, and the tooling that checks a crmedr slug.
- The suffixes for vigils and for a second celebration of one kind.
- The name and place of the published mapping, and the name of the field that gives a member's `diocese_id`.
- The order of the API swap's commits.
