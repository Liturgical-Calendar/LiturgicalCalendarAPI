# Precedence of proper celebrations, and diocesan groups

Covers issues #1155, #1168 and #1174, and adds diocesan groups to `/calendar`.

## Why

The engine decides what a proper celebration (wider region, nation, diocese) does to the rest of its day at the moment
each row is created, one row at a time, and it asks the wrong question when it does:

- **#1155:** a proper feast checks only the solemnities bag, so it lands beside an Ordinary Time or Christmas Time Sunday
  that outranks it. Those Sundays, and the General Roman Calendar's feasts of the Lord, live in a separate
  `feastsLord` bag that was added later; many checks still only look at `solemnities`.
- **#1168:** since #1157 a proper feast removes its day's memorials at creation, before later rows can move it, lower it
  or refuse it, so memorials vanish for nothing.
- **#1174:** weekdays are created before the national layer and never removed, so they stay listed beside obligatory
  memorials, feasts and solemnities, which the General Roman Calendar never does.

Dioceses were deliberately kept out of precedence: their celebrations are placed *beside* the national calendar,
labelled "[ Diocese ]", because many Ordos are printed for a group of dioceses and that is what such a printed Ordo
does. Groups were planned but never built: a diocese's metadata may name a `group` and `/calendars` lists
`diocesan_groups`, but `/calendar` cannot serve one.

The user's decisions:

1. The celebration whose date is unknown to the churches concerned (the dedication of churches: `DedicationUnknown` in
   FR, CA, PL; `VerjaardagWijdingKerken` in NL) is marked by a **property in the data**, not by hard-coded keys.
2. A **diocese requested on its own gets the precedence rules**. A **diocesan group** returns the national calendar with
   every member diocese's celebrations beside it, each labelled with its diocese, displacing nothing, as printed group
   Ordos do today.
3. The **Feasts of the Lord bag** is sorted out properly, with the golden master proving which outputs change.

## Goals

- Proper celebrations follow the Table of Liturgical Days (UNLYC 59–60) against Sundays, feasts of the Lord, memorials
  and weekdays, for wider regions, nations and single dioceses.
- One precedence question the engine asks everywhere, instead of bag-membership checks that each call site gets
  slightly differently.
- `/calendar/group/{group_id}[/{year}]` serves a diocesan group.
- Every change of calendar output is intended, listed, and visible in golden master fixtures.

## Non-goals

- Sources-dependent questions: St Lidwina's date, Canada's civil days, whether a proper feast of the Lord outranks the
  Visitation, confirmation of the Dutch patrons.
- Ambrosian rite: its own precedence resolver stays as it is; groups are Roman rite only.
- Writing groups through `/data` (PUT/PATCH/DELETE), RBAC for groups, and the client libraries (components-js,
  components-php, Frontend, UTI). Issues are opened for those.

## Anti-goals

- A refactor PR that changes output. PR 1 must leave every golden master fixture byte-identical.
- A group calendar in which one member's settings change what the other members see.
- Breaking existing event keys or `/calendars` fields clients read today. The one exception is deliberate: the diocesan
  `createNew` rows converted to `makePatron` (below) lose their own key, because that key was the duplicate of a
  celebration the calendar already holds; the pull request lists each changed key.

## Approaches considered (for the bags)

- **A. Patch call sites:** keep the bags and add `|| inFeastsLord()` where precedence needs it. Smallest diff, but it
  keeps every call site reasoning about bags, which is how the bug arose.
- **B. One precedence query (chosen):** the collection answers "what outranks this grade on this day?" from the rank of
  what is there (Sundays by season included), and call sites compare ranks. The bags remain only as output lists
  (`solemnities_lord_bvm`, `feasts_lord`, … in metadata). Chosen because it removes the class of bug rather than its
  instances, and the golden master makes it safe.
- **C. Settle every day at the end** with a full precedence resolver, like the Ambrosian one. Correct but a rewrite of
  the Roman engine; out of proportion.

Chosen for the rules: settle each **touched day** once, after a layer is applied (the approach proposed for
issues #1155, #1168 and #1174), using B's query.

## Delivery: three PRs, in order

### PR 1 — the bag refactor (no output change)

1. Widen the golden master matrix first, generated from unchanged `development`, in its own commit: every national
   calendar (CA, FR, HR, IT, NL, PL, US, VA) for 2023 and 2025, plus one liturgical-year case, plus the existing cases
   and every diocese that has data in one year. These fixtures are the yardstick for PRs 1 and 2.
2. Add to `LiturgicalEventCollection` a rank query: the highest-ranking celebration on a date, where an Ordinary Time or
   Christmas Time Sunday counts at its place in the Table (above feasts, below solemnities) and Sundays of Advent, Lent
   and Easter count as higher solemnities. Names and signatures are left to the builder.
3. Move every call site of `inSolemnities`/`notInSolemnities`/`inFeastsLord`/`inSolemnitiesOrFeasts`, etc. in
   `CalendarHandler` onto it **where the behaviour is identical**. A call site whose behaviour would change is left as
   it is and listed in the PR as moved by PR 2.
4. Fixtures must not change. `removeLiturgicalEvent` clearing `feastsLord` (from #1155) belongs here only if it leaves
   fixtures unchanged; otherwise PR 2.

### PR 2 — the precedence rules (#1155, #1168, #1174) and the data property

The engine records each day a layer touches; after all wider-region and national rows are applied it settles those days
once, then does the same after a single diocese's rows:

1. A proper **feast** on an Ordinary Time or Christmas Time Sunday, or on a General Calendar feast of the Lord, is
   omitted that year with a message. Patrons that are feasts are no longer reinstated there.
2. A proper **solemnity** on such a Sunday replaces the Sunday.
3. **Memorials** are removed only if the day ends with a feast or solemnity (#1168); removal at creation time
   (`suppressMemorialsImpededByRegionalOrNationalLiturgicalEvent`, #1157) goes away. When the day ends with an
   obligatory memorial, its **optional memorials and commemorations** are removed: only optional memorials allow other
   optional memorials and the weekday beside them. Two obligatory memorials that meet are both reduced to optional
   memorials when the second is created, and both stay.
4. A **weekday** is removed when the day ends with an obligatory memorial, a feast or a solemnity (#1174); it stays
   beside optional memorials and commemorations, which keeps the privileged weekdays of Advent and Lent. A privileged
   weekday (Table, n. 9: Lent, Advent from 17 December, the Octave of Christmas) gives way only to a feast or higher, in
   the General Roman Calendar too (the Chair of St Peter removes the weekday of Lent).
5. Smaller fixes from #1155: removing a celebration also clears `feastsLord`; "has been added" is said only when the
   celebration really was added.

**The data property.** A `createNew` liturgical event may carry `"only_where_applicable": true`, meaning it is
celebrated only in the churches it concerns, or that it is an observance offered beside the celebration of the day,
such as a civic holiday's Mass. Such a celebration is added as today but takes no part in settling: it never removes or
omits anything, is never omitted by rule 1, and is never refused at creation. Set on `DedicationUnknown` (FR, CA, PL),
`VerjaardagWijdingKerken` (NL), `ThanksgivingDay` (US), and `LabourDay` and `RemembranceDay` (CA); the civic
observances are optional memorials, which the USCCB and CCCB calendars print beside the memorial of the day.
Schemas (`NationalCalendar.json`, `WiderRegionCalendar.json`, `DiocesanCalendar.json`) admit it; the output event carries it when true (`LitCal.json`, XSD, OpenAPI).
For diocesan data the property is accepted by the schema but honoured only from PR 3: until then a flagged diocesan
celebration can still be refused at creation (on a Sunday, say), and the created diocesan event does not carry the flag
in the output.

Fixtures change on purpose. The PR lists every changed case with the rule that changed it, for the user to check.

### Solemnities that meet another solemnity (PRs 2 and 3)

The user's ruling, which binds both PRs:

- **The same celebration is not a conflict.** When a proper patronal solemnity *is* a universal or national solemnity
  (Rome's Sts Peter and Paul, Roermond's Immaculate Conception, Breda's Assumption), nothing moves: the existing
  solemnity carries the patronal title. National calendars already express this with the `makePatron` action. Diocesan
  calendars gain the same `makePatron` action (schema `DiocesanCalendar.json`), and the diocesan `createNew` rows that
  duplicate a universal or national solemnity are converted to it. The builder finds them by scanning for `createNew`
  solemnity rows whose date coincides with a universal or national solemnity of the same mystery, and lists them in the
  PR. On a single-diocese request `makePatron` renames (and if asked, regrades) the existing event; on a group request
  it is shown beside, labelled, like every other member row, because a group displaces nothing.
- **What the sources say** (searched 2026-12-18 in the local *Notitiae* corpus and the General Norms):
  GNLY 60 sends an impeded solemnity to the nearest day free of Table nn. 1–8, before or after; in practice the
  Conference or the bishop picks that day (*Notitiae* 19 (1983) 143–144); a proper solemnity yields to a General
  Calendar solemnity on the same day (*Calendaria particularia* 23a and commentary); GNLY 5 sends a solemnity that falls
  on a Sunday of Advent, Lent or Easter to the following Monday, except on Palm Sunday and Easter Sunday (before a change
  reported in *Notitiae* 25 (1989) 504, it was anticipated to the Saturday: to be read before any history is encoded).
  No norm found treats solemnities of the Lord or of the Blessed Virgin differently from other solemnities, and nothing
  found describes an English practice.
- **A proper solemnity on a Sunday of Advent, Lent or Easter moves to the Monday automatically** (GNLY 5), with a
  message. A national setting may choose anticipating to the Saturday instead (default: Monday), with
  `settings_history` support; England's practice must be verified before it is used. On Palm Sunday, Easter Sunday,
  in Holy Week or the Easter Octave the engine moves nothing and gives the message below.
- **Different solemnities that meet are decided case by case**, by a decree of the Dicastery for Divine Worship when
  one exists. The engine does not transfer them on its own: it adds a message noting the conflict, so the case can be
  referred. The message cites GNLY 60 and names the nearest free day before and after, which is the choice the sources
  leave to the Conference or the bishop. A patronal solemnity is treated the same way (the 2020 responsum that let St
  John the Baptist as patron keep 24 June over the Sacred Heart concerned one year). This covers a proper solemnity on Palm Sunday, Easter Sunday, in Holy Week
  or the Easter Octave, or on a different universal or national solemnity. A national one is not added (as today, with the "has been added" text
  fixed); a single diocese's is kept beside with today's IMPORTANT note (*my call*: dropping a diocese's principal
  patron is worse than showing it beside with a warning). The transfers the engine already makes for the General Roman
  Calendar, and those a decree already encodes, are unchanged.
- **England is out of scope.** The user recalls that its practice differs (romcal followed English rules); the
  *Notitiae* search found nothing on it. Before an England calendar is created, how England
  handles these cases must be verified from authoritative sources.

**A saint celebrated by a diocese on a different day from the General Calendar** (Agrigento's St Agatha and St Lucy
as feasts) is listed twice in a single-diocese calendar for now (*my call*). An issue is opened for a data link
(such as a `replaces` property) that would let a diocesan row stand in for the general one.

### PR 3 — dioceses and groups

**A single diocese** (`/calendar/diocese/{id}`): its rows go through the same creation and settling as national rows,
so a diocesan feast or solemnity displaces memorials and weekdays and obeys rules 1–4. Keys keep the `{diocese_id}_`
prefix and names keep the "[ Diocese ]" label, so clients' keys do not change, except for the rows converted to
`makePatron` (below), which act on the existing celebration under its own key.

**A group** (`/calendar/group/{group_id}[/{year}]`): the national calendar, then each member diocese's celebrations
beside it with today's diocesan behaviour (labelled, prefixed key, displacing nothing; feasts and memorials skipped on
Sundays and solemnities with a message; solemnities added with the coincidence warning). Two members with the same
celebration give two labelled entries.

**Defining a group:** a file `jsondata/sourcedata/rite/roman/calendars/diocesan_groups/{group_id}.json` holding the id
(lowercase kebab-case, unique across nations, e.g. `it-lazio`), its nation, `labels` keyed by language (as wider
regions do) and the member diocese ids. Each member's `metadata.group` names that id, and the two must agree (as a
nation and its wider regions must). The existing "Diocesi del Lazio" value on Rome and Sora-Cassino becomes `it-lazio`,
labelled "Diocesi del Lazio". A schema (`DiocesanGroup.json`) validates the file, and `/validations` checks it.

**Settings (the user's ruling):** a group calendar is calculated with the **nation's** settings, so one member's
overrides never change the calendar of the members that have none. A member whose own settings differ (Boston moves
Epiphany and Corpus Christi differently from the US; Worcester, in the same group, does not) has its overrides layered
on top for itself only: the builder calculates that member's calendar with its effective settings, compares its
temporale celebrations with the national calculation, and adds every one that differs beside the others, labelled with
the diocese and keyed `{diocese_id}_{event_key}` (for example "[ Boston ] Epiphany of the Lord" on 6 January), displacing
nothing. This catches the celebrations that move with a setting (the Baptism of the Lord with Epiphany, the Seventh
Sunday of Easter with Ascension), not only the one the setting names. A member whose holy days of obligation differ
gets a message saying which. No group request is refused for disagreeing settings.

**Locales:** the group's locales are those all members declare and the nation declares too, since a group calendar is
the national calendar; a group file whose members share none, or share none the nation declares, fails validation.

**Discovery:** `/calendars` `diocesan_groups` items gain `id`, `nation` and a resolved `label` (from Accept-Language);
`group_name` stays, deprecated. On each `diocesan_calendars` item the existing `group` field keeps carrying the
group's label (resolved from Accept-Language), so clients that show it are unaffected, and a new `group_id` carries the
id (*my call*: the source field changes meaning, the output field does not). OpenAPI, `LitCalMetadata.json` and the output schemas gain the group path and a
`diocesan_group` setting in the response.

## Follow-up design: decrees that settle conflicts

Out of this project, designed next (the user's ruling): conflicts are settled by decrees of the Dicastery **or of a
bishops' conference**, defined in data the way Dicastery decrees are today, never hard-coded in the engine. Today
`decrees.json` already carries a `calendar` field (enum includes IT, US, NL, CA) but all 17 decrees target the General
Roman Calendar, and no decree action settles a coincidence. Italy's Immaculate Conception on the Second Sunday of
Advent (since 2024, `CalendarHandler.php` around line 2110) is the hard-coded case that design would move into data,
with the golden master proving no change. The national setting for the Sunday of Advent/Lent/Easter rule above may
belong there too; the builder of this project implements it as a plain national setting.

## Testing

- Golden master is the yardstick: PR 1 zero diff; PR 2 and PR 3 diffs listed and explained.
- Unit tests for the rank query (each Sunday kind, a feast of the Lord, an empty weekday).
- Handler tests for each rule 1–5, for `only_where_applicable`, for a single diocese displacing a memorial and a
  weekday, for a group (labels, no displacement, a member's overridden Epiphany shown beside the national one and absent for a member without the override, unknown group → 404).
- XSD validation test extended with a group case.

## Left to the builder

Method names and signatures; where touched days are recorded; message wording (translatable, following existing
message style); how fixtures are listed in the PR body.
