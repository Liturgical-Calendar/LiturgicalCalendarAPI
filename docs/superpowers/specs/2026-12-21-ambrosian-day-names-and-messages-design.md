# Ambrosian day names and precedence messages — design (#1221)

## Intent

The Ambrosian calendar (`/calendar/ambrosian`, and the Milan dioceses) supports Italian and Latin. Two things in it
do not meet the project's rule for liturgical text: names must correspond exactly to what the sources print (the
Ambrosian Missal, the Archdiocese of Milan's published ordo) and are never translated from the English; only
interface strings and messages are translated, through gettext.

1. **Day names.** `AmbrosianTemporale` composes its weekday and Sunday names from parts, and the parts do not match
   the sources. The Italian spells ordinals ("Lunedì della seconda settimana dopo Pentecoste") where the ordo prints a
   Roman numeral and names the week after its Sunday ("Lunedì della settimana della II Domenica dopo Pentecoste").
   The Latin puts a nominative ordinal beside a genitive ("Feria II hebdomadæ secundus post Pentecosten"). Several
   families are missing (Holy Week as the *Settimana autentica*, *in albis*, the *ferie prenatalizie*), and the Monday
   of Holy Week comes out as "the sixth week of Lent".
2. **Precedence messages.** The eleven messages `AmbrosianPrecedenceResolver` adds are English `sprintf()` formats
   that never reach gettext, so they are English in every locale. 565 of the 571 messages of the
   `diocese-milano-ambrosian-2025` golden master are of this kind.

## Goals

- Every Ambrosian weekday and Sunday name the engine **generates** equals, in Italian, the title the Milan ordo prints
  for that day, and in Latin, the form the 1981 Missale Ambrosianum prints, or a form derived by that book's own rule
  where it prints none.
- Composition from parts stays (the user's decision): the test is the output, not the method.
- The eleven message frames are translatable; names inside them appear as the sources print them.

## Non-goals

- Names that come from source data (the proper temporale events in `rite/ambrosian/missals/propriumdetempore/i18n/`,
  the sanctorale): not changed here. **The user's decision: the Missal wins for names in our data; the ordo governs
  the names the code generates.** Where the data disagrees with the ordo (e.g. `II Domenica di Quaresima (della
  Samaritana)` against the ordo's `II Domenica di Quaresima`, `Lunedì dell'ottava di Pasqua (in albis)` against
  `Lunedì in albis`, `Domenica di Pentecoste` against `Pentecoste`), the data is checked against the Missal in a
  separate issue filed with this PR, listing every mismatch the fixture comparison finds.
- Event keys: unchanged (my call). They are public identifiers, and `LitSeason` matching, the psalter-week tests and
  both golden masters depend on them. Each name computes its own week number from the date, so a weekday can be named
  after its Sunday whatever its key says (the Monday after the Baptism is key week 2 but named "della I Domenica dopo
  l'Epifania").
- The Christmas octave's precedence: on 26–28 December the ordo heads the day "II Giorno dell'Ottava…" and gives the
  saint in its summary, while the engine places the sanctorale feast on the day. That is a precedence question, filed
  as a separate issue; the fixture test leaves those days out, listed by date in the test.
- Translating the message frames into Italian and Latin: that happens on Weblate after the merge.
- The Roman rite's names and messages.

## Anti-goals

- A name produced by translating the English, or by a Latin grammar rule the sources do not follow.
- A test that pins the API's current output instead of the source's form (a golden master regenerated without
  looking at what changed in it does exactly that).

## Sources

| Language       | Authority                                                                                                       | Where                                                                                                                                                                                                          |
|----------------|-----------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Italian        | Archdiocese of Milan daily ordo, chiesadimilano.it/almanacco/letture-rito-ambrosiano/ (follows the 2024 Missal) | Snapshot of 520 day titles, 21 Jul 2025 – 21 Dec 2026, with URL and date each: `/tmp/claude-1000/s/670642105359/scratchpad/ordo/entries-2025-07_2026-12.json` (to be committed as a test fixture, see Testing) |
| Latin          | Missale Ambrosianum 1981                                                                                        | `/mnt/c/Users/johnr/Documents/LitCal/Ambrosian Missals/Missale Ambrosianum 1981.pdf` (+ `_djvu.txt` OCR; verify hits with `pdftotext -f N -l N -layout`)                                                       |
| Latin (future) | Missale Ambrosianum editio altera, 2026 (translates the 2024 Italian)                                           | Not available; forms derived here are provisional until checked against it                                                                                                                                     |

The 1981 Missal predates the 2024 reform: it prints the Sundays after Pentecost, after the Martyrdom (`post
Decollationem`) and after the Dedication, but its weekday Masses there are "per annum", and it names weekdays only in
Advent, Lent, Holy Week and Easter week.

### Years before 2024

The user's decision: years before the 2024 Missal get the 1981 names. Two further ordo snapshots, Jul 2021 – Jan 2024
(`entries-older.json`, 920 titles) and Jan 2024 – Jul 2025 (`entries-mid.json`, 560), same folder, show that the
ordo's Italian names were **the same before the reform** ("…della settimana della II Domenica dopo Pentecoste", "…dopo
il Martirio…", "…dopo la Dedicazione…" from 2021 on). What varies from year to year is editorial and does not follow
the reform: `Giorno dell'Ottava di Natale` (to 2024) / `…del Natale del Signore` (2025); `in Albis` (2022–23) /
`in albis`; `Giorno dell'Ottava di Pasqua` (2025 only) / `in albis` (2026); quotes around «dell'Accolto». So one set of
rules serves every year: Italian follows the ordo's current forms; Latin follows the 1981 Missal, which is the source
of the pre-2024 names, with the derived forms below marked provisional for 2024 on. No edition gate is needed. If the
2026 editio altera later differs, the gate goes in then.

## Name families

Italian forms are the ordo's (counts are occurrences in the snapshot). Latin forms marked **printed** are in the 1981
Missal; **derived** ones apply the Missal's own frame (weekday, *hebdomadæ*, Roman numeral, genitive) to the Sunday
title the Missal prints, mirroring the ordo's Italian structure.

| Family                                                         | Italian (ordo)                                                                                                                                               | Latin                                                                                                            |
|----------------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------|------------------------------------------------------------------------------------------------------------------|
| Advent Sundays                                                 | `V Domenica di Avvento`                                                                                                                                      | `Dominica V Adventus` (printed)                                                                                  |
| Advent weekdays                                                | `Martedì della V settimana di Avvento` (46)                                                                                                                  | `Feria III hebdomadæ V Adventus` (printed frame, e.g. `Sabbato hebdomadæ IV Adventus`)                           |
| Ferie before Christmas (17–23 Dec, counted without the Sunday) | `IV Feria prenatalizia «dell’Accolto»` (10)                                                                                                                  | derived from `de Exceptato`: `Feria IV de Exceptato` — check the 1981 OCR for the printed title before settling  |
| Christmas octave                                               | `V Giorno dell’Ottava del Natale del Signore`                                                                                                                | check the 1981 Missal                                                                                            |
| Christmas time / after Epiphany                                | `Lunedì del tempo di Natale`, `I feria dopo l’Epifania`, `Sabato dopo l’Epifania`                                                                            | check the 1981 Missal                                                                                            |
| Sundays after Epiphany                                         | `IV Domenica dopo l’Epifania`                                                                                                                                | `Dominica IV post Epiphaniam` (printed)                                                                          |
| Weekdays after Epiphany                                        | `Sabato della settimana della IV Domenica dopo l’Epifania` (23); before Lent `…della penultima Domenica…`, `…dell’ultima Domenica dopo l’Epifania`           | derived: `Sabbato hebdomadæ Dominicæ IV post Epiphaniam`                                                         |
| Lent Sundays                                                   | `V Domenica di Quaresima`                                                                                                                                    | `Dominica V Quadragesimæ` (printed frame)                                                                        |
| Lent weekdays                                                  | `Sabato della V settimana di Quaresima` (27)                                                                                                                 | `Sabbato hebdomadæ V Quadragesimæ` (printed)                                                                     |
| Holy Week                                                      | `Venerdì della Settimana autentica`                                                                                                                          | `Feria VI in Hebdomada Authentica` (printed)                                                                     |
| Easter week                                                    | `Venerdì in albis`, `Sabato in albis depositis`                                                                                                              | `in Albis`, `in albis depositis` (printed)                                                                       |
| Easter Sundays / weekdays                                      | `VI Domenica di Pasqua`, `Sabato della VII settimana di Pasqua` (31), `Sabato dopo l’Ascensione`                                                             | printed frame for Easter; `post Ascensionem` (printed)                                                           |
| After Pentecost                                                | `Sabato della settimana dopo Pentecoste` (first week), then `XII Domenica dopo Pentecoste`, `Sabato della settimana della XII Domenica dopo Pentecoste` (83) | `Dominica XII post Pentecosten` (printed); weekdays derived: `Sabbato hebdomadæ Dominicæ XII post Pentecosten`   |
| Before the Martyrdom                                           | `Mercoledì della settimana della Domenica che precede il Martirio di san Giovanni il Precursore`                                                             | derived                                                                                                          |
| After the Martyrdom                                            | `VII Domenica dopo il Martirio di san Giovanni il Precursore`; weekdays `…della settimana della VII Domenica dopo il Martirio…` (73)                         | `Dominica VII post Decollationem` (printed; **not** "post Martyrium", which the code uses now); weekdays derived |
| After the Dedication                                           | `II Domenica dopo la Dedicazione`; first week `Sabato della settimana dopo la Dedicazione`; then `…della settimana della II Domenica dopo la Dedicazione`    | `Dominica II post Dedicationem` (printed); weekdays derived                                                      |
| Last week                                                      | `Sabato dell’ultima settimana dell’anno liturgico` (9)                                                                                                       | derived                                                                                                          |

### Where the ordo is inconsistent (my calls)

The ordo varies its own spelling in places. Rulings, to be checked by the user:

- `Martirio` / `martirio`, `Domenica` / `domenica`: use the capitalised form, which matches the feast's own title
  ("Martirio di san Giovanni il Precursore", 29 August) and every Sunday title.
- `Settimana autentica` (4) / `settimana autentica` (1): capitalised.
- `settimana che precede il Martirio` (2) / `settimana della Domenica che precede il Martirio` (7): the latter.
- First week after the Dedication: `settimana della Dedicazione` (2025) / `settimana dopo la Dedicazione` (2026):
  the 2026 form, the more recent.
- A single `Lunedì della IV Domenica di Quaresima` (16 Mar 2026), against 27 entries in the regular Lent form: treated
  as a slip.

## Approaches

1. **Compose from source-checked parts** (chosen by the user). Keep `weekdayName()` and the Sunday-name helpers, but
   build each family from parts taken from the table above: Roman numerals, the week named after its Sunday where the
   ordo does so, Latin genitives, the special families. Small, readable, and the families are regular.
2. **A per-day name table in source data** (`i18n/it.json`, `la.json` keyed by event key, as the Roman temporale
   does). Every name is literally from the source, but hundreds of entries carry the same rule, and the keys the
   engine generates per year would all need entries. Kept in reserve for a family a rule cannot produce.
3. **Read names from the ordo at runtime.** Rejected: the API would depend on a third-party site, and the ordo covers
   only a few years.

## Messages

- Each of the eleven `$ctx->addMessage(sprintf(…))` frames in `AmbrosianPrecedenceResolver` goes through `_()`, with
  numbered placeholders (`%1$s`…) and a `/**translators: … */` comment naming every placeholder.
- Each celebration is shown as the Roman messages show it: the quoted name (as the sources print it) and the date
  formatted with the request's `localeDateFormatter->formatLocalizedDate()`. The event key in parentheses and the ISO
  date go (my call: no known consumer reads the key from the message text; the response carries keys elsewhere).
- Line 117, the resolver's own loop-cap diagnostic, goes to the log, not the response.
- The new msgids must reach `i18n/litcal.pot` (the template is regenerated by the existing workflow on merge).

## Testing

- **Ordo fixture:** commit the three snapshots as one file, `phpunit_tests/fixtures/ambrosian/ordo-titles-2021-2026.json`
  (date, title, URL; 2,000 titles). A test builds the Ambrosian calendar in Italian for 2022 to 2026 and, for every fixture day whose
  title is a generated family (the table above), asserts the engine's temporale name for that date equals the title,
  after the inconsistency rulings (the editorial variants between years
  are normalised to the current form, each listed in the test). Days whose title is a saint or a proper temporale event are skipped by family, not
  by date, so a wrongly skipped day is visible in the test's family list.
- **Latin:** a test per family pins one name to the 1981 Missal, citing the PDF page; derived forms are pinned too,
  with a comment saying "derived, provisional until the 2026 editio altera".
- **Messages:** a test that every frame goes through gettext (the msgid appears in a freshly extracted template) and
  that a message in `it` and `la` contains the source-printed name and a localized date, not an event key.
- Regenerate the two Ambrosian golden masters (`ambrosian-2025`, `diocese-milano-ambrosian-2025`) and review the diff
  family by family before committing it.

## Left to the builder

- How the week number of each family is computed (the Sunday a weekday belongs to): the fixture test decides.
- The Latin of the Christmas-time and prenatal families, after checking the 1981 Missal's printed titles.
- Exact wording of the English message frames, keeping their meaning.
