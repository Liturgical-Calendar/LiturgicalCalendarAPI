# US Sacramentary editions (1974, 1985) — design

Issue: #1331. Follows #1325 (each Missal edition applies from the day it is in force).

## Why

Before 27 November 2011, when `US_2011` comes into force, a US calendar has no US proper celebrations. The 1974
_Sacramentary_ and its 1985 revision carried the US proper during those years. Their translation of the Missal was
superseded, but their Proper of Saints is the calendar the US actually used, so it should be part of the data.

## Goals

- Two new national editions, `US_1974` and `US_1985`, each with its own sanctorale of the US proper celebrations as
  printed, in force between the dates below.
- US calendars from 1974 to 2011 show those celebrations, and nothing of `US_2011` before its day.

Non-goals, which stay on #1331:

- the celebrations added between 1985 and 2011 by their own decrees (Drexel, Damien, Serra, Duchesne, Pro);
- the years 1970–1974, before the first US edition;
- the Day of Prayer for the Unborn;
- the English names of the General Roman Calendar's own celebrations as each edition printed them.

## Approaches

1. **Sanctorale editions (chosen).** Add `US_1974` and `US_1985` to `RomanMissal`, with in-force days and sanctorale
   files, as for Italy's `IT_1983` → `IT_2020`. The data matches the books, one file each, and the in-force machinery
   of #1325 sorts out the overlapping years.
2. **Rows of `US.json`** with `since_year`/`until_year`. This needs no new editions, but it spreads one book over many
   rows, and the rows would be dated by year instead of by the edition's in-force day.

## Design

**In force** (decided on #1331: from publication, dated by the latest date the copyright page prints):

| Edition   | From       | Until (exclusive) | `year_limits` | Name                                   |
| --------- | ---------- | ----------------- | ------------- | -------------------------------------- |
| `US_1974` | 1974-02-04 | 1985-03-01        | 1974 – 1986   | `1974 Sacramentary issued by the NCCB` |
| `US_1985` | 1985-03-01 | 2011-11-27        | 1985 – 2012   | `1985 Sacramentary issued by the NCCB` |

`US.json` lists `US_1974`, `US_1985` and `US_2011`. Each edition has a sanctorale file and `i18n/en_US.json`, and no
lectionary folder.

**Sanctorale rows**, reusing the `US_2011` keys (ranks as printed in the US proper calendar; Memorial = 3, optional
memorial = 2):

| Key                  | Day    | `US_1974` | `US_1985` | Note                                                                            |
| -------------------- | ------ | --------- | --------- | ------------------------------------------------------------------------------- |
| `StElizabethSeton`   | 4 Jan  | 3         | 3         |                                                                                 |
| `StJohnNeumann`      | 5 Jan  | 3         | 3         |                                                                                 |
| `StAndreBessette`    | 6 Jan  | —         | 2         |                                                                                 |
| `StIsidoreFarmer`    | 15 May | 2         | 2         |                                                                                 |
| `IndependenceDay`    | 4 Jul  | 2         | 2         | shares the day with St Elizabeth of Portugal                                    |
| `KateriTekakwitha`   | 14 Jul | —         | 3         | St Camillus stays on 14 July and gives way to it                                |
| `StPeterClaver`      | 9 Sep  | 3         | 3         |                                                                                 |
| `MarieDurocher`      | 6 Oct  | —         | 2         |                                                                                 |
| `StFrancesXCabrini`  | 13 Nov | 3         | 3         |                                                                                 |
| `OurLadyOfGuadalupe` | 12 Dec | 3         | 3         | `US_1985` row `until_year` 1999: from 1999 the Americas region makes it a Feast |

Jogues and Brébeuf (19 October) and Thanksgiving Day are already rows of `US.json` from 1970, so they are not
repeated here.

**Row `until_year`.** A sanctorale row can already have a `since_year`. It also gains an optional `until_year`
(exclusive, as in every layer), in the `PropriumDeSanctis` schema and in `PropriumDeSanctisEvent::appliesTo()`. The
Guadalupe row needs it.

**Moves of 2011.** Both Sacramentaries keep St Paul of the Cross on 19 October and St Camillus on 14 July. The
`US.json` `moveEvent` rows that put them on 20 October and 18 July now start in 2012, not 1970, like the
St Elizabeth of Portugal move: both days fall before `US_2011` comes into force on 27 November 2011.

**Names** (decided): in the API's English style, as `US_2011` and the General Roman Calendar write them (`Saint
Peter Claver, Priest`, `Saint Isidore`), keeping the status each edition prints: `Blessed` where the book has it
(`Blessed Elizabeth Ann Seton` and `Blessed John Neumann, Bishop` in 1974; `Blessed André Bessette`, `Blessed Kateri
Tekakwitha` and `Blessed Marie Rose Durocher` in 1985), as `US_2011` keeps `Blessed Kateri Tekakwitha` though she was
canonized in 2012. The book does not say "Saint"; the style does, so that the US rows read like the celebrations around
them.

**Also updated:** the `MissalID`, `MissalName` and `MissalFileName` enums (`CommonDef.json`, `openapi.json`),
`docs/missal-editions.md`, the CHANGELOG, the tests that list the editions, and the golden masters. A separate CLBDR
PR adds the `US_1974`/`US_1985` aliases to the two editions.

## Left to the builder

The colours and commons of each row, taken from the Proper of Saints pages; the tests that pin a year in each
period.
