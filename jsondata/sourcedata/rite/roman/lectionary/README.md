# Roman rite lectionary corpus

This folder holds the rite-level Roman lectionary readings, one file per section (`sanctorum`,
`dominicale_et_festivum_A`/`_B`/`_C`, `feriale_tempus_*`, `feriale_per_annum_*`), each keyed by
`event_key` and holding one `{locale}.json` per supported locale (`en`, `hr`, `it`, `fr`, `nl`, `la`).

## Overrides: where a conference's lectionary differs

A `{locale}.json` here is named by bare language and holds every entry of its section. Two conferences that share a language may
still print different citations, because their lectionaries follow different Bible editions (#1126). Such a conference records
only its differences, in a sparse file named by full locale, in the section's `overrides` folder:

```text
dominicale_et_festivum_A/it.json                  every entry, for the language
dominicale_et_festivum_A/overrides/it_IT.json     only the citations that the CEI lectionary prints differently
```

```json
{
    "Lent2": { "gospel_acclamation": "…" }
}
```

- The calendar lays the file over the language's file field by field. A national or diocesan calendar uses the overrides of the
  locale it is served in, so Italy and its dioceses always use those of `it_IT`.
- The General Roman Calendar never uses them, since it belongs to no conference: it has the citations of the language's file
  whether the request asks for `it` or `it_IT`.
- The readings of a national missal, a wider region, a nation or a diocese still replace the whole entry afterwards.
- An override changes a citation, never the shape of an entry: it cannot add a second reading, or a set of readings per year, where
  the language's file has none. A path the language's file does not have is ignored by the calendar.
- An empty string says that the conference's book prints no citation there.
- Psalms follow the numbering convention of the language.
- The decrees lectionary (`decrees/lectionary/overrides/`) works the same way.

`composer lint:lectionary-overrides` fails on a path the language's file does not have, and on a value that repeats it. When
an override file is added, record here which printed lectionary it follows:

- `it_IT`: the CEI lectionaries; see [the Italian section](#italian-the-olm-in-it-the-cei-lectionaries-in-it_it).
- `en_US`: the readings the USCCB publishes; see [the United States section](#united-states-what-the-usccb-prints-in-en_us).

## Readings that depend on the Sunday cycle

The weekday and sanctorale sections are not divided by Sunday cycle, but a few of their entries still change with it. The Ordo
Lectionum Missae gives them another reading in the year when the Sunday has just read their own, or gives them one gospel per
year. Such an entry holds one full set of readings per year under `year_a`, `year_b` and `year_c` (`CommonDef.json`
`ReadingsByCycle`), each of the shape the entry would otherwise have: ferial in the weekday sections, festive for the
Transfiguration. All three years carry every field, even those that do not change, and they must have the same shape.

```json
"AdventWeekday1Monday": {
    "year_a": { "first_reading": "Isaiah 4:2-6", "responsorial_psalm": "…", "gospel_acclamation": "…", "gospel": "…" },
    "year_b": { "first_reading": "Isaiah 2:1-5", "responsorial_psalm": "…", "gospel_acclamation": "…", "gospel": "…" },
    "year_c": { "first_reading": "Isaiah 2:1-5", "responsorial_psalm": "…", "gospel_acclamation": "…", "gospel": "…" }
}
```

The calendar resolves the entry to the year of the **liturgical** year the event falls in, which begins on the First Sunday of
Advent (so Monday of the 1st week of Advent always takes the year that is just beginning), the same way it chooses the Sunday
lectionary. The weekday Year I/II choice is unaffected: in `feriale_per_annum_I` and `_II` the entry is keyed by cycle within each
of those files. Output stays flat. The shape is a SOURCE shape only: `SourceReadings` admits it and the output `Readings` does
not. The `/lectionary` route serves the entry verbatim, and a temporale write accepts it wherever it accepts one set of readings.

| entry                  | section(s)                     | what changes                          | source                                    |
| ---------------------- | ------------------------------ | ------------------------------------- | ----------------------------------------- |
| `AdventWeekday1Monday` | `feriale_tempus_adventus`      | first reading: Is 4:2-6 in Year A     | OLM 175; CEI *Tempi forti*                |
| `LentWeekday5Monday`   | `feriale_tempus_quadragesimae` | gospel: Jn 8:12-20 in Year C          | OLM 251; CEI also changes the acclamation |
| `EasterWeekday4Monday` | `feriale_tempus_paschatis`     | gospel: Jn 10:11-18 in Year A         | OLM 279; CEI *Tempi forti*                |
| `OrdWeekday18Monday`   | `feriale_per_annum_I`, `_II`   | gospel: Mt 14:22-36 in Year A         | OLM 407; CEI also changes the acclamation |
| `OrdWeekday18Tuesday`  | `feriale_per_annum_I`, `_II`   | gospel: Mt 15:1-2, 10-14 in Year A    | OLM 408; CEI also changes the acclamation |
| `Transfiguration`      | `sanctorum`                    | gospel: Mt 17 (A), Mk 9 (B), Lk 9 (C) | OLM 614; CEI *Santi*                      |

Where the OLM makes the change optional (*vel, ad libitum*), the entry records the reading it names for that year. `en` and
`it` follow the OLM, which keeps one acclamation for all three years; `it_IT` follows the CEI books, which also change those of
`LentWeekday5Monday` (Year C: Gv 8, 12), `OrdWeekday18Monday` (Year A: Gv 1, 49b) and `OrdWeekday18Tuesday` (Year A: Cf. At 16,
14b). These six are every entry the OLM and the printed CEI books mark as changing with the Sunday cycle.

### General readings and optional sets in Years B and C

For four celebrations the OLM gives one set of readings for every year (only the gospel changes) and a second set that may be
used instead (*ad libitum*) in Years B and C. The entries of those years list both, the general reading first:

| entry             | OLM | fields with two sets in Years B and C                    |
| ----------------- | --- | -------------------------------------------------------- |
| `HolyFamily`      | 17  | first reading, psalm, second reading, gospel acclamation |
| `BaptismLord`     | 21  | first reading, psalm, second reading, gospel acclamation |
| `Ascension`       | 58  | second reading (Year B's own also has a short form)      |
| `Pentecost` (day) | 63  | second reading, gospel                                   |

The alternatives of one set belong together: `Psalm 128` goes with `Sirach 3`, and `Psalm 105` with `Genesis 15`. The fields do
not say so, because each lists its alternatives on its own. `LectionaryGeneralReadingsTest` checks that the general set is the one
of Year A.

## Psalm numbering convention (#973)

The Psalter is numbered two incompatible ways — Hebrew/Masoretic and Greek/Vulgate — and a locale's
own liturgical books may print either, and may or may not gloss it with the other system's number.
Two numbering systems times "glossed or not", plus the order of a gloss, is why the seven locales
below follow **three** distinct conventions rather than two. **Getting a citation's number wrong does not produce a
differently-formatted citation; it names a different psalm.** `Psalm 71` (Hebrew) and `Psalmo 71`
(Vulgate) are not the same text — the Vulgate equivalent of Hebrew 71 is 70.

Every value below was taken from a bishops' conference or a printed liturgical book, not inferred.
Where a source is a website it was fetched and quoted; where it is a book it was identified by its
psalm incipits.

### Target forms

| locale | form                 | example          | authority                                                                                                                                  |
|--------|----------------------|------------------|--------------------------------------------------------------------------------------------------------------------------------------------|
| `la`   | **Vulgate (Hebrew)** | `Psalmo 88 (89)` | [Lectionarium pro Missis de BMV, 1987](https://archive.org/details/CMBMV1987Lectionary); iBreviary                                         |
| `it`   | **Vulgate (Hebrew)** | `Salmo 88 (89)`  | [CEI](https://www.chiesacattolica.it/liturgia-del-giorno/)                                                                                 |
| `fr`   | **Vulgate (Hebrew)** | `Psaume 88 (89)` | [AELF](https://www.aelf.org/2026-06-24/romain/messe)                                                                                       |
| `nl`   | **Hebrew (Vulgate)** | `Psalm 89 (88)`  | [Nederlands Lectionarium deel IV](https://dionysiusparochie.nl/lectionaria/deel-iv/24-juni-geboorte-van-de-h-johannes-de-doper-hoogfeest/) |
| `es`   | **Hebrew (Vulgate)** | `Salmo 89 (88)`  | [USCCB/CEM Leccionario III](https://usccb.org/path-file/22260); see below                                                                  |
| `en`   | bare **Hebrew**      | `Psalm 89`       | [USCCB](https://bible.usccb.org/bible/readings/090926.cfm)                                                                                 |
| `hr`   | bare **Hebrew**      | `Ps 89`          | corpus-internal consistency only — see below                                                                                               |

**Spanish.** The lectionaries themselves print a bare **Vulgate** number. Spain's
[*Calendario litúrgico-pastoral 2024–2025*](https://www.cancionero-liturgico.org/Calendario-liturgico-2025.pdf)
(Conferencia Episcopal Española) gives `Sal 24` (*A ti, Señor, levanto mi alma*, Hebrew 25) for I Advent C,
`Sal 21` for Palm Sunday C and `Sal 103` for Pentecost; the USCCB's Spanish readings, whose psalms are "los
del Leccionario que se utiliza en México" (CEM), give
[`Salmo 144, 17-18, 19-20. 21`](https://bible.usccb.org/es/bible/lecturas/090526.cfm) where the English has
Psalm 145. A USCCB booklet drawn from the CEM's Leccionario III prints `Salmo 80 (79)` and
`Salmo 123 (122)`, Hebrew first with the Vulgate glossed, and that is the form `es` adopts: it names the
same psalm as the books, cannot be misread as the other numbering, and is the form `nl` already uses. A
client fetching an `es` citation from a Hebrew-numbered Bible takes the leading number; the verse numbers
are the same in both.

The parenthetical is written **if and only if the two numbers differ**. Where they coincide the psalm is
cited bare, and a gloss that repeats the number (`147 (147)`, `9 (9)`) is refused. They coincide for
Ps 1–8, Hebrew 9 (Vulgate 9 is Hebrew 9–10, so the number is the same), Hebrew 147:12-20 (Vulgate 147)
and Ps 148–150. CEI prints a bare `Sal 5` for 7 September 2026, and a bare `Sal 147`, as the rule
expects. Hebrew 147 splits by verse, so where the Hebrew number leads (`nl`, `es`) a bare `147` needs
its verses to say which half it is; a Vulgate `147` is only ever Hebrew 147:12-20.

The Latin finding is the load-bearing one. The 1987 Latin lectionary prints bare Vulgate numbers,
proven by its incipits:

| printed       | incipit                          | Hebrew |
|---------------|----------------------------------|--------|
| `Ps 112, 1-2` | *Laudate, pueri Domini*          | 113    |
| `Ps 23, 7-10` | *Attollite, portae… rex gloriae* | 24     |
| `Ps 18, 8-9`  | *Lex Domini immaculata*          | 19     |
| `Ps 102, 1-2` | *Benedic, anima mea, Domino*     | 103    |
| `Ps 144, 1-2` | *Exaltabo te, Deus meus rex*     | 145    |

Note that the Vatican's *Nova Vulgata* uses the opposite order from the lectionaries (`PSALMUS 139
(138)` — Hebrew first). The lectionary, not the Bible, decides the **number** written first, so `la`
leads with the Vulgate number as the Latin lectionary prints it.

**`la` deliberately adds a Hebrew gloss the printed Latin lectionary does not carry**
(`Psalmo 88 (89)`, as `it` and `fr` do). A bare Vulgate number is ambiguous to every reader who does
not already know the convention, and it cannot be fetched correctly from BibleGet: NVBSE (the Nova
Vulgata) numbers the Psalter Hebrew-first, so a bare `Psalmo 88` returns Hebrew 88, while VGCL
(Clementine) has the right psalm but its own verse numbering (its Ps 15 ends at v. 10, the Nova
Vulgata's — which the lectionary's verse numbers follow — at v. 11). With the gloss, BibleGet can
tell which number is the Hebrew one and query NVBSE by it
([BibleGet-I-O/endpoint#210](https://github.com/BibleGet-I-O/endpoint/issues/210)). The gloss is
omitted in the aligned range (1–8, 148–150), as for every other glossed locale.

### Hebrew ↔ Vulgate mapping

Deterministic except in two zones, which depend on the verse range:

| Hebrew               | Vulgate     |
|----------------------|-------------|
| 1–8                  | same        |
| 9–10                 | 9           |
| 11–113               | −1          |
| 114 / 115            | 113A / 113B |
| 116:1-9 / 116:10-19  | 114 / 115   |
| 117–146              | −1          |
| 147:1-11 / 147:12-20 | 146 / 147   |
| 148–150              | same        |

Vulgate 113 joins Hebrew 114 and 115. The lectionaries that number by the Vulgate name its two halves
with a letter, each with the Hebrew psalm's own verse numbers: the *Ordo Lectionum Missae* prints
`Ps 113 A, 1-2. 3-4. 5-6` and `Ps 113 B, 3-4. 5-6. 7ab-8. 9-10`, CEI `Sal 113A (114)` and
`Sal 113B (115)`. The corpus writes the letter on the Vulgate number, wherever it stands:
`Salmo 113B (115)` in `it`, `Psaume 113B (115)` in `fr`, `Psalmo 113B (115)` in `la`,
`Psalm 115 (113B)` in `nl` and `Salmo 115 (113B)` in `es`. `en` and `hr`, bare
Hebrew, write `114` and `115`. The lint refuses a bare `113` for either, a letter that does not match
the Hebrew number, and a letter on any other number.

`Ps 116` and `Ps 147` are the two exceptions: whether a citation of either maps to the first or the
second Vulgate value depends on which verses are cited, not on the psalm number alone. A whole-psalm
citation of either (no verse numbers at all) cannot be resolved from the number alone.
`scripts/lint-lectionary-psalms.php` skips such citations from its pair/cross-locale check rather
than guessing, and reports how many it skipped so they stay visible instead of silently vanishing
from the failure count.

### Fetching a citation from BibleGet

Every citation names the Hebrew psalm (bare in `en`/`hr`, glossed in `it`/`fr`/`la`, leading in
`nl`/`es`), and the verse numbers are the same in both numberings. What a client sends depends on the
BibleGet deployment.

**On the `dev` endpoint, send the psalm as it is cited here.** A single number is read as Hebrew. Of two
numbers the larger is the Hebrew one, in either order, so `Salmo 88 (89)` and `Psalm 89 (88)` are the same
psalm, and each Bible edition is queried by its own numbering
([BibleGet-I-O/endpoint#210](https://github.com/BibleGet-I-O/endpoint/issues/210)). The letter of a half is
read too, on either number: `Sal 113B (115), 3-4` and `Psalm 115 (113B), 3-4` are both Hebrew 115:3-4
([BibleGet-I-O/endpoint#303](https://github.com/BibleGet-I-O/endpoint/issues/303)). The rules are in
BibleGet's wiki, under [Psalms Numbering](https://github.com/BibleGet-I-O/endpoint/wiki/Psalms-Numbering).

**Psalms 116 and 147 cited without verses are the exception.** Each is two psalms in the Vulgate, and such a
citation means one of them, but BibleGet returns the whole Hebrew psalm. Send the verses of the half:

| `it`, `la`, `fr` | `nl`        | means     | send, for example |
|------------------|-------------|-----------|-------------------|
| `114 (116)`      | `116 (114)` | 116:1-9   | `Sal116,1-9`      |
| `115 (116)`      | `116 (115)` | 116:10-19 | `Sal116,10-19`    |
| `146 (147)`      | `147 (146)` | 147:1-11  | `Sal147,1-11`     |
| `147`            |             | 147:12-20 | `Sal147,12-20`    |

`nl` always gives the verses of the second half of 147, and `en` gives the verses of both psalms. `hr`'s bare
`Ps 116` and `Ps 147` do not say which half is meant: take it from the same entry in `it`. `Ps 147` on the
first Saturday of Advent, for example, is `Salmo 146 (147)` there, so 147:1-11.

**On a deployment without those changes**, such as v3, send one number only. Which one depends on the Bible
version. Checked against
[`query.bibleget.io`](https://query.bibleget.io/v3/metadata.php?query=bibleversions) by fetching
Hebrew Ps 23 ("The LORD is my shepherd") from each version:

| version   | lang | Psalter numbering | number to send                                                                 |
|-----------|------|-------------------|--------------------------------------------------------------------------------|
| `NABRE`   | en   | Hebrew            | `en`'s number                                                                  |
| `CEI2008` | it   | Hebrew            | the parenthetical: `Salmo 22 (23)` → `Sal23`                                   |
| `NVBSE`   | la   | Hebrew            | the parenthetical: `Psalmo 22 (23)` → `Ps23`                                   |
| `BLPD`    | es   | Hebrew            | the leading number: `Salmo 23 (22)` → `Sal23`                                  |
| `DRB`     | en   | Vulgate           | the Vulgate number; its verse numbering is not the lectionary's, so avoid it   |
| `VGCL`    | la   | Vulgate           | the Vulgate number; its verse numbering is not the lectionary's, so avoid it   |

Such a deployment does not read a half letter: in `Sal113B(115),3-4` the `B` is taken for the start of a
book name and the query fails. Send the Hebrew number alone with the same verses (`Sal115,3-4`), since the
halves keep Hebrew 114's and 115's verse numbers.

BibleGet serves no `fr`, `nl` or `hr` Bible. In the aligned range (Ps 1–8, 148–150) there is one number
and it is sent as is.

The four Hebrew-numbered versions count superscriptions alike and agree on the verse count of 143
psalms. In the other seven the edition divides the verses differently, exactly as its source prints
them ([BibleGet-I-O/endpoint#217](https://github.com/BibleGet-I-O/endpoint/issues/217)), so a client
mapping a citation onto the edition clamps the end of a range to the chapter's last verse
(`/metadata/versionindex`, or the error-13 detail) and uses these equivalences:

- `NABRE` Ps 2 has 11 verses: NABRE emends Hebrew vv. 11b–12a and prints Hebrew vv. 11–12 as its v. 11.
  The US lectionary's psalm for the Monday after Epiphany is `Psalm 2:7bc-8, 10-12a`; from `NABRE`,
  request `Ps2:7-8,10-11` for the same text. A query naming 2:12 fails outright. No citation in the
  corpus reaches 2:12 at present: `en` once carried that psalm at `ChristmasWeekdayJan5` by mistake
  (#979), and its `DayAfterEpiphany` entries cite the bare `Psalm 2`.
- `NVBSE` follows vatican.va's Nova Vulgata, which joins some verses to the one before: Hebrew Ps 12:9
  is NVBSE 12:8, 44:27 is 44:26, 60:13 is 60:12 and 60:14 is 60:13, 150:6 is 150:5; Hebrew 94:23 is
  NVBSE 94:23-24; Hebrew 72:20 has no NVBSE equivalent. No citation reaches those verses. Whether the
  printed 1986 Nova Vulgata divides them the same way has not been checked.

### The three whole-psalm `Ps 147` citations, resolved

Three keys in `feriale_tempus_nativitatis` cite Hebrew 147 with no verses at all, so the mapping
table alone cannot say whether they mean Vulgate 146 or 147. All three carry the same reading pair
(1 John 5:5-13 with Luke 5:12-16 or Mark 1:7-11 / Luke 3:23-38), and all three were resolved from
printed lectionaries to **Vulgate 147** — the *Lauda, Ierusalem* half of the Hebrew psalm:

| `event_key`              | source                                                                      | printed citation                                  |
|--------------------------|-----------------------------------------------------------------------------|---------------------------------------------------|
| `ChristmasWeekdayJan6`   | [AELF, 6 January 2024](https://www.aelf.org/2024-01-06/romain/messe)        | `Ps 147 (147b), 12-13, 14-15, 19-20`              |
| `DayAfterEpiphanyFriday` | [AELF, 10 January 2025](https://www.aelf.org/2025-01-10/romain/messe)       | `147 (147B), 12-13, 14-15, 19-20`                 |
| `DayAfterEpiphanyJan11`  | [CEI, 11 January 2025](https://www.chiesacattolica.it/liturgia-del-giorno/) | `Dal Sal 147` (*Celebra il Signore, Gerusalemme*) |

Because Hebrew 147:12-20 and Vulgate 147 carry the **same** number, every locale cites them bare:
`it` as CEI prints them (`Salmo 147`, without verses, like every Italian psalm), the others with the
verses the *Ordo Lectionum Missae* gives (nn. 209 and 216: `Ps 147, 12-13. 14-15. 19-20`), so a
Hebrew-leading `nl` citation says which half of Hebrew 147 it is. They used to be glossed
`Psaume 147 (147)` / `Psalmo 147 (147)` / `Psalm 147 (147)` with no verses, which the rule now refuses.

### Findings this conversion turned up, and what was done with each

- **`en` held Vulgate numbers at three leaves.** `JesusChristEternalHighPriest/responsorial_psalm`
  read `Psalm 39` / `Psalm 109` / `Psalm 22` in years A/B/C while `hr` read `Ps 40` / `Ps 110` /
  `Ps 23`. The [England & Wales Liturgy Office lectionary for the
  feast](https://www.liturgyoffice.org.uk/Calendar/Sanctoral/May/OLJC-Lectionary.pdf) gives the
  **pairs** 40/39, 110/109 and 23/22 (its printed strings, re-fetched and extracted verbatim, are
  `Psalm 40(39):7-8a, 10-11ab, 17`, `Psalm 110(109):1b-e, 2, 3` and `Psalm 23 (22):2-3, 5, 6`).
  **What settles the question is pair membership, not print order**, which is just as well: other
  England & Wales material prints the same pairs the other way round — Universalis prints
  `Psalm 23(24)` for *Attollite portae*, and CJM's setting for this very feast's year C is
  "Psalm 22" with the refrain "The Lord is my shepherd" — so nothing here should be read as
  evidence of a house order. Either way the corpus's `39` / `109` / `22` are the Vulgate members
  of those pairs and `40` / `110` / `23` the Hebrew ones, corroborated by the texts themselves
  (year A cites verse 17, and Hebrew 39 has only 13 verses; year B is *Dixit Dominus Domino meo…
  tu es sacerdos in aeternum*; year C is *Dominus pascit me*). So `hr` was right and `en` was
  naming a different psalm. **Fixed** — `en` now carries 40, 110 and 23. This mattered beyond
  `en`: the lint derives `la`'s expected Vulgate number from `en`, so leaving it would have
  renumbered four locales onto the wrong psalm.
- **Four citations were spelled `Psalmus`** (`la` and `nl`, years B and C of the same feast).
  `Psalm\s+` does not match `Psalmus`, so the lint's regex could not see them at all and its
  per-locale counts read 128 for corpora of 130. They are now spelled per their locale's
  convention, **and `Psalmus` was added to the lint's recognised prefixes** — recognised precisely
  so that it is reported as a prefix no locale allows, rather than passing unseen. It is the Latin
  nominative and the form the *Nova Vulgata* prints, so reintroduction is likely rather than
  exotic. A `runSelfTest()` case pins it.
- **A `;`-joined continuation reference was left unconverted, in nine leaves.** The Easter Vigil's
  seventh psalm is *two* psalms in one citation, and only the first carries a prefix:
  `Psalm 42:3,5;43:3,4`. The first conversion pass read the leading reference and stopped, leaving
  `Psalmo 41:3,5;43:3,4` in `la` — where the bare `43` resolves to Hebrew 44 (*Deus, auribus
  nostris*) instead of Hebrew 43 (*Iudica me, Deus*) — and the equivalent in `it` and `fr`. `nl`'s
  was merely missing its gloss. **Fixed**: `la` `;42:3,4`, `it` `;42 (43), 3.4`, `fr` `;42 (43):3,4`,
  `nl` `;43 (42):3,4`, in all three `dominicale_et_festivum_*` sections. **A continuation reference
  follows exactly the same rule as the leading one** — that is now the corpus convention, and the
  lint enforces it (see below).
- **`fr`'s year C row for that feast was a verbatim duplicate of its own year B row** — first
  reading, psalm, second reading and gospel were all year B's. A reading-level defect, left alone
  here; its psalm was renumbered from year B's Hebrew (`Psaume 109 (110)`) rather than from `hr`'s
  year C value, which would have left the row internally contradictory. #978 replaced the whole row
  with year C's, psalm included (`Psaume 22 (23):2-3,5,6`), from the Congregation's lectionary for
  the feast (*Notitiae* 551-552, 2012, pp. 354-362). The same issue found the Easter Vigil gospel
  was Luke 24:1-12 in every year in `fr`, `it`, `la` and `nl`; `phpunit_tests/LectionaryYearCycleTest.php`
  now catches a row that repeats one year's reading where the references vary it.
- **`en`'s `ChristmasWeekdayJan5` row held a different day's readings** than every other locale
  (`1 John 3:22—4:6` with `Matthew 4:12-17, 23-25`, against `hr`'s `1 Iv 3,11-21` / `Ps 100` /
  `Iv 1,43-51`). A reading-level defect, left alone here and corrected in #979 from the *Ordo
  Lectionum Missae* (nn. 205, 207, 208), which also filled `en`'s empty 2 and 4 January.
  `phpunit_tests/LectionaryChristmasWeekdaysTest.php` now guards the 1 John course of these days.

### Croatian (`hr`): open question

`hkm.hr` and `hilp.hr` could not be reached, so `hr` is recorded as bare Hebrew on the strength of
corpus-internal consistency only — every one of its rite-level citations already uses the bare form
and none carries a parenthetical, and #958 treated `hr` as an authoritative source for other
conventions in this corpus — **not** on a printed Croatian liturgical book. If a printed source is
ever found and it disagrees with the bare-Hebrew form recorded here, `hr`'s convention (and
`scripts/lint-lectionary-psalms.php`'s `REQUIRED_PREFIX['hr']`) will need to change together.

No `hr` file is modified by the #973 data fix, but the fix does **depend** on `hr` being bare
Hebrew: `hr` carries a citation at every leaf where `it`, `fr`, `nl` or `la` carries one, so it was
used as the Hebrew ground truth the converted numbers were derived from, cross-checked leaf by leaf
against `en`. That cross-check is what surfaced the three `en` leaves listed above. If `hr` ever
turns out not to be bare Hebrew, the converted numbers — not just `hr`'s own — would need revisiting.

**`hr` follows the *Ordo lectionum Missae* (1981) and the CEI lectionaries, pending a Croatian source (#1126).** Its
empty fields were filled from `it`, which then held the CEI books' citations (now in `it_IT`), written in `hr`'s own form (`Mal 3,1-4`, `Usp.` for *cf.*, an en dash for a span
across chapters). Every `hr` citation was then checked against the OLM at chapter and verse level. Wherever the OLM and
the CEI book cover different verses, half-verses included, `hr` follows the OLM, since a Croatian lectionary translates
the OLM and not the Italian book:

- the OLM's verse parts (`Mt 20,1-16a`, `Iz 12,2-3.4bcd.5-6`, `Kol 3,15a.16a`, against CEI `1-16`, `2-6`, `15a-16a`);
- `Usp.` only where the OLM prints *cf.*, which the CEI books print far more often;
- the OLM's own verse numbering (Vulgate) for Sirach and Wisdom, where an English or Croatian Bible may number
  differently;
- no acclamation where the OLM prints the text without a citation (the Second Sunday of Lent, all three years, and the
  Tuesday of the fifth week of Lent).

A citation that covers the same verses as the OLM but writes them differently (`Dn 3,52-56` for the OLM's
`52. 53. 54. 55. 56`) is left as written. Every gospel acclamation, those of the saints included, is the one the OLM names,
with `Usp.` only where it prints *cf.* Celebrations that are not in the 1981 OLM keep the CEI book's choice.

`hr`'s responsorial psalms stay as the corpus wrote most of them, a bare Hebrew number (`Ps 34`): `it` records no psalm
verses, and that leaves no verified source for them. Canticles carry verses as `it` records them, or as the OLM
records them where the two differ. If an authoritative Croatian lectionary is found and differs, the differences belong
in a Croatian lectionary file that records only what differs, not in this one. `LectionaryCroatianCitationFormTest` pins
`hr`'s form.

## The lint

`composer lint:lectionary-psalms` (`scripts/lint-lectionary-psalms.php`) walks every `{locale}.json`
in this folder and checks every recognised psalm reference against the table above. It recognises
**six** psalm prefixes in **every** locale's file, not just that locale's own — a locale-only matcher
would find nothing in a file that still holds another locale's numbering (as `nl.json` did for years)
and pass having checked nothing. Five of the six (`Psalm`, `Salmo`, `Psalmo`, `Psaume`, `Ps`) are
valid for some locale; the sixth, `Psalmus`, is valid for none and is recognised so that it is
**reported** rather than skipped.

It also splits a citation into its **leading reference plus every `;`-joined continuation**
(`Psalm 42:3,5;43:3,4` is two references, and the second names its psalm without repeating the
prefix) and holds each to the same locale rule — for `la`, against that continuation's own
counterpart in `en`, not against the leading one. Anything after a `;` inside a psalm citation that
cannot be read as a psalm reference is **failed, not skipped**: silently dropping it is what let nine
wrong psalm numbers through. Only values that *begin* with a psalm citation are examined this way, so
a `;`-joined pair of gospel references such as `John 1:7; Luke 1:17` is never touched.

It prints a per-locale citation count and a continuation count in its summary line for the same
reason it recognises foreign prefixes: a zero for a locale that should have hundreds of citations —
or for a corpus that is known to hold two-psalm citations — is the signal that the matcher, or the
file, is wrong. `runSelfTest()` pins each of these rules and fails the whole run, distinctly from a
data violation, if any of them is relaxed.

## Italian: the OLM in `it`, the CEI lectionaries in `it_IT`

Plain `it` follows the *Ordo lectionum Missae* (editio typica altera, 1981), the book every conference's lectionary
translates. `overrides/it_IT.json` holds the 295 citations that the printed CEI lectionaries give differently, so Italy and
its dioceses read exactly what the CEI books print (#1126).

| section                        | printed CEI book                                                 |
|--------------------------------|------------------------------------------------------------------|
| `dominicale_et_festivum_A/B/C` | *Lezionario domenicale e festivo*, Anno A, B, C                  |
| `feriale_per_annum_I/II`       | *Lezionario feriale, Tempo ordinario*, anno dispari / anno pari  |
| `feriale_tempus_*`             | *Lezionario feriale, Tempi forti*                                |
| `sanctorum`                    | *Lezionario per le celebrazioni dei santi*, which for a memorial |
|                                | with no proper readings names its choice from the Commons        |

The differences are of these kinds:

- **Verses**: `Sofonia 3, 14-18a` in the OLM, `Sofonia 3, 14-17` in the CEI book. A canticle is cited by its strophes in the
  OLM (`Isaia 12, 2-3.4bcd.5-6`) and as a whole in the CEI book (`Isaia 12, 2-6`).
- **`Cf.`**: each file has it where its own book prints it. The CEI books print it more often.
- **Acclamations of the saints**: the OLM and the CEI book often choose another one. The CEI book prints 44 of them without a
  citation, which is an empty string in `it_IT`.
- **The optional sets of Years B and C** (see [below](#general-readings-and-optional-sets-in-years-b-and-c)). The CEI books for
  those years print only the year's own set, without the general readings.
- **Acclamations the OLM prints without a citation** and the CEI book with one, which are empty in `it`.

What `it` does not change although the two books look different:

- **Psalms** are written without verses, so only another psalm is a difference (the 15th Sunday, Year C: Psalm 68 or 18).
- **Verse numbers of the Vulgate.** `Sapienza 9, 13-18` (23rd Sunday, Year C) and `Marco 9, 7` are the passages the OLM numbers
  9, 13-19 and 9, 6.
- **Celebrations the 1981 OLM does not have**, such as the Holy Name of Mary, and memorials it only refers to a Common: `it`
  keeps the CEI book's choice, as `en` and `hr` do.
- **Shorter forms** the OLM allows in some memorials' readings are not recorded.
- **Memorials the CEI book refers to a Common** name the page of each reading they choose there. The Commons print each
  gospel with its own acclamation, right before it, so such a memorial takes the acclamation printed with its gospel
  (St Rita: Lc 6, 27-38, p. 1064, with Gv 13, 34). That acclamation is the CEI book's choice, so it goes in `it_IT`:
  `it` keeps the OLM's acclamations, and the OLM has none for these memorials (`LectionaryOlmAcclamationsTest`).
  `LectionaryItalianCommonAcclamationsTest` pins them.

`LectionaryItalianCitationFormTest` pins the written form of every citation in both files, and
`LectionaryItalianOverridesTest` pins an example of each kind of difference.

Some fields stay empty in both files on purpose:

- **Memorials whose book entry names only a Common**, with no readings (for example St Juan Diego).
- **Acclamations that neither book prints with a citation.**

Where the CEI book is not followed, and why:

| where                                    | printed                              | recorded                    | why                                                   |
|------------------------------------------|--------------------------------------|-----------------------------|-------------------------------------------------------|
| Baptism of the Lord (A), acclamation     | `Mc 9, 6`                            | `Cf. Marco 9, 7`            | 9, 7 everywhere else; 9, 7 in the CEI Bible           |
| Monday of Advent week 3, acclamation     | `Sal 85, 8`                          | `Salmo 84 (85), 8`          | the book's number is Hebrew; Vulgate is 84            |
| acclamations from a psalm                | `Sal 117, 24` (no gloss)             | `Salmo 117 (118), 24`       | the gloss the `it` convention requires                |
| XV Sunday (C), psalm                     | `Dal Salmo 18`                       | `Salmo 18 (19)`             | as above                                              |
| psalms 42–43                             | `Dai Salmi 41-42 (42-43)`            | `Salmo 41 (42);42 (43)`     | the two-psalm form the lint reads                     |
| Easter Vigil (C), second reading         | `Gen 22, 1-8`                        | `Genesi 22, 1-18`           | a misprint; Years A and B print 1-18                  |
| Easter Vigil (B), third reading          | `Es 14, 15 - 5, 1`                   | `Esodo 14, 15 - 15, 1`      | a misprint                                            |
| Easter Day (C), alternative 2nd reading  | `1 Cor 5, 6-8`                       | `1 Corinzi 5, 6b-8`         | Years A and B print 6b-8                              |
| Pentecost vigil, psalm                   | a psalm after each reading           | `Salmo 103 (104)`           | one field; the book allows it after every reading     |

## English: filled from the *Ordo lectionum Missae* and the CEI lectionaries

The `en` fields that were empty were filled from `it`, which then held the CEI books' citations, and every filled citation was checked against the
*Ordo lectionum Missae* (editio typica altera, 1981):

- the book name and chapter come from `it`, written in the form the `en` corpus already uses;
- every psalm verse list comes from the OLM, since `it` psalm fields carry no verses;
- where another year's `en` value already existed for the same reading, it was copied.

Every gospel acclamation is the one the OLM names, with `Cf.` only where the OLM prints it. Only saints who are not in the
1981 OLM keep the acclamation the corpus had.

The fields the CEI books leave empty are mostly empty in `en` too: the acclamations printed without a citation and the
memorials that name only a Common.

**`en` follows the OLM and the CEI books, not a national English lectionary.** Where an English edition reads or
numbers a passage differently, the difference belongs in that conference's own lectionary file, which records only
what differs (#1126). Fields most likely to differ in English Bibles:

- Sirach, whose numbering varies between editions (the USCCB prints `Sir 36:1, 4-5a, 10-17` where the OLM has
  36, 1-2a.5-6.13-19);
- Joel 3 and Isaiah 9, which the OLM numbers as the Hebrew Bible does;
- Hosea 2;
- the acclamation from Mark 9, which the OLM numbers 9, 6 by the Vulgate and English Bibles number 9:7 (recorded
  as 9:7, as `it` records it).

`LectionaryEnglishCitationFormTest` pins one form for every `en` citation. The fill normalized the variants the
corpus held (`1:1,26-31a`, spaced dashes in chapter spans, `Matthew 5,3`) to that form.

## United States: what the USCCB prints, in `en_US`

`overrides/en_US.json` holds 42 citations where the readings on the USCCB's site (bible.usccb.org) cover other verses than the
OLM. Each was copied from a USCCB page when `en` was first filled from that site (#1072). `en` had kept those values, and now has
the OLM's. Three are inferred: the gospels of Tuesday of week 1, Thursday of week 9 and Monday of week 10 are the same in Year II
as in Year I, where the page was read.

- **Verses**: for example `Luke 6:12-16` for Sts Simon and Jude, where the OLM reads to verse 19.
- **Parts of verses**: `Mark 12:28-34`, where the OLM has `12:28b-34`.
- **A short form** of the second reading of the 21st Sunday, Year B, and of the Holy Family (`Colossians 3:12-17`), all years.
- **The Second Sunday of Lent**: the acclamation is cited (`Cf. Matthew 17:5`) and the OLM prints it without a citation.

These are not recorded as differences:

- **`Cf.` and verse letters in acclamations.** The site is not consistent: John 4:42 has *Cf.* in 2024 and not in 2025.
- **Sirach's verse numbers.** The USCCB numbers it as other English Bibles do, so `en` has that numbering too.
- **Psalms and canticles.** `en` already has the verses the USCCB prints, where they are known.
- **Short forms a page leaves out**, since the printed lectionary may have them.

The list is not complete. Part of `en` was in the corpus before the USCCB pages were read, so a difference there has no known
source and is left as it was. It should be checked against the printed *Lectionary for Mass* for the United States.

## Latin: the *Ordo lectionum Missae*

`la.json` holds the citations of the *Ordo lectionum Missae* (editio typica altera, 1981). They were converted from `it.json`,
which holds the same citations, and then checked against the OLM celebration by celebration. The form is the OLM's
punctuation (`3, 1-4.6`) with the book's name in full, as the lectionary announces it: the gospels and the letters in the
accusative (`Matthæum`, `I Corinthios`), the others as the title of the book gives them (`Isaiæ`, `I Regum`, `Siracidæ`, `Qohelet`).
`LectionaryLatinCorpusTest` checks the form and the coverage.

- Where the OLM numbers the verses in two ways, Latin has the number it prints first: `Genesis 32, 22-32` (Hebrew 23-33),
  `Siracidæ 48, 1-15` (Greek 1-14), `Sapientiæ 9, 13-19` (Greek 13-18b) and `Cf. Marcum 9, 6`, which is verse 7 in modern Bibles.
- An acclamation stays empty where the OLM prints the text without a citation, as in the other languages.
- The 22 celebrations added by the Missal of 2002 and its 2008 reprint, and those added by later decrees, are not in the OLM.
  They have no Latin citations until a Latin source for them is consulted.

## French and Dutch: the *Ordo lectionum Missae*

`fr.json` and `nl.json` hold the citations of the OLM too, converted from `it.json` in the same way as Latin, with the OLM's
punctuation and the psalm form of each language. `LectionaryFrenchDutchCorpusTest` compares every citation with `it`.

- **Book names.** French uses the usual names (`Siracide`, where the AELF announces "Ben Sira le Sage"), and `Qohèleth` as the
  AELF spells it. Dutch uses the spelling of the Dutch lectionary (`Matteüs`, `1 Korintiërs`, `1 Tessalonicenzen`, `Sirach`),
  as printed on the site cited in the psalm table above. Dutch had Latin book names until then (#1117).
- **Verse numbers** are those of modern Bibles, as in `it`: `Genèse 32, 23-33`, where Latin has `Genesis 32, 22-32`.
- **Psalm 147** has its verses in every Dutch entry, because the bare number would not say which half of the Hebrew psalm is meant.
- The celebrations added after 1981 are empty, as in Latin.
- The French and Dutch lectionaries themselves have not been compared. Where they print another citation than the OLM, it
  belongs in `overrides/` (for example `fr_FR.json`).
