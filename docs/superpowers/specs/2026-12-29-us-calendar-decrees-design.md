# The US calendar by its decrees, 1970–2011 (#1331)

## Intent

For every year from 1970 until the 2011 Missal, the US calendar should be the General Roman Calendar plus what the
decrees in force that year granted the US dioceses. Today the US celebrations come almost only from the three
Sacramentary/Missal editions (US_1974, US_1985, US_2011), so every celebration a decree granted before an edition
printed it is missing for those years, and some rows start in the wrong year.

The owner's rules:

- An edition with no stated effective date takes effect from its publication (already applied in #1333).
- No US Missal or Sacramentary exists before 1974, so before then the US calendar is the General Roman Calendar plus
  the decrees that applied.
- Every decree found goes in, not only the five saints the issue names.
- Names follow history: a saint is "Blessed" until canonized, "Saint" after.

## Goals

- Each decree below becomes rows of `US.json`, with its `since_year`, an `until_year` where a later decree or an
  edition takes over, a `reason`, and a `decree` object (the `RowDecree` definition, as in `americas.json`).
- A national row can name a celebration differently in different years (`name_key`, below).
- Tests pin the calendar of the years where something changes.

## Non-goals

- No change to the three editions' data files: they keep only what their books print.
- No national decrees file, nothing in `decrees.json` (which is the General Roman Calendar's).
- No other nation, and nothing after 2011 except where a row below already spans it.
- No changes to the frontend.

## Anti-goals

- A celebration in a year no decree or edition supports.
- Two copies of one celebration on a day, or a celebration the data drops in a year an edition takes effect
  partway through (1974-02-04, 1985-03-01, 2011-11-27).
- A guessed date presented as sourced: where a source is missing the row's `reason` says so.

## Approaches

- **A. Every decree as rows of `US.json` (chosen).** It matches the rule (the General Roman Calendar plus the decrees),
  covers 1972–73 when no edition is in force, and is the only place moves and changes of grade can live anyway. Each
  fact has one source. Cost: about twenty more rows.
- **B. Later rows of the editions** (the IT_1983 `since_year` pattern). Rejected: no printing of these books is known
  to have added them, and it would still need `US.json` for 1972–73 and for every move and grade change.
- **C. A national decrees file.** Rejected: a new mechanism giving the same calendar as A.

For names, the chosen way is a small engine change (below), over one fixed name per celebration (Drexel would stay
"Blessed" after 2000) or deferring names to a later issue.

## How it works today

`CalendarHandler::applyNationalCalendar()` first adds the rows of every US edition in force during the year
(`applyNationalMissals`, each row only from its edition's in-force date), then applies the wider regions' rows
(`americas.json`), then the rows of `US.json`. A `US.json` `createNew` for a celebration an edition already added
replaces it, without a duplicate. National rows honour `since_year` (inclusive) and `until_year` (exclusive).

Names of `US.json` rows come from `calendars/nations/US/i18n/en_US.json` (the US calendar's only locale), applied by
`NationalData::setNames()` through `nameKeyOf()`: by `event_key`, except for `makePatron`, whose optional `name_key`
(`LitCalItemMakePatron::nameKey()`) lets the row have a name of its own. Existing names there carry the prefix "`[ USA ]`" and a space;
the new ones carry no prefix (owner's decision: an application such as a voice assistant reads the name aloud, and the
nation should come from data when the Proper is printed). Removing the existing prefixes is a follow-up.

## The engine change: `name_key`

`createNew` (fixed and mobile) and `setProperty` with `property: name` rows of a national calendar accept an optional
`liturgical_event.name_key`, the i18n key of the row's name when it is not the `event_key`, exactly as `makePatron`
does today. Without it nothing changes.

- Models: the `LitCalItemCreateNewFixed`, `LitCalItemCreateNewMobile` and `LitCalItemSetPropertyName` classes gain
  `name_key` and `nameKey()`, and `nameKeyOf()` uses it.
- Schemas: `NationalCalendar.json` admits `name_key` on those rows (same definition as on `makePatron`). Check whether the
  wider-region and diocesan schemas share these definitions; if they do, the key is admitted there too, and the engine
  must honour it there or the schema must not offer it there (builder's call, with a test either way).
- The i18n lint, or whatever checks that each row's name exists, must look up `name_key` when present.
- The write path (`/data` PUT/PATCH) must keep `name_key` on these rows, as it does for `makePatron`.

A canonization then becomes a `setProperty` name row with `since_year` and a `name_key` such as
`StKatharineDrexel_Saint`, while the `createNew` row keeps the "Blessed" name under its `event_key`.

## The rows

Dates are the decrees' own, from the Holy See's _Notitiae_ ("Summarium decretorum"); `register_id` is the entry in
`docs/decrees/notitiae-register.json`. A row starts in the year after its decree, unless the decree came early enough
in the year to be kept that year (1989, 2001), as the table says. A decree row that an edition later prints runs to the
end of the year the edition takes effect, so the part of that year before the edition is in force is covered; in the
rest of that year the row and the edition add the same celebration, which is harmless.

### 1971 proper calendar (Prot. 2153/71, 1971-12-28, `N1971-2153-71`)

| Row                                             | Day   | Grade             | Years                | Name in that period                  |
| ----------------------------------------------- | ----- | ----------------- | -------------------- | ------------------------------------ |
| createNew StElizabethSeton                      | 1/4   | memorial          | 1972–1974            | Blessed Elizabeth Ann Seton          |
| createNew StJohnNeumann                         | 1/5   | memorial          | 1972–1974            | Blessed John Neumann, Bishop         |
| createNew StIsidoreFarmer                       | 5/15  | optional memorial | 1972–1974            | Saint Isidore                        |
| createNew StPeterClaver                         | 9/9   | memorial          | 1972–1974            | Saint Peter Claver, Priest           |
| createNew StFrancesXCabrini                     | 11/13 | memorial          | 1972–1974            | Saint Frances Xavier Cabrini, Virgin |
| createNew OurLadyOfGuadalupe                    | 12/12 | memorial          | 1972–1974            | Our Lady of Guadalupe                |
| setProperty grade StsJeanBrebeuf (existing row) | 10/19 | memorial          | from 1972 (was 1970) | unchanged                            |

"1972–1974" means `since_year` 1972, `until_year` 1975. Names match the US_1974 edition's. The list is the calendar's
own, as Canon Law Digest 7 (pp. 57–58) prints it from BCL Newsletter 7 (1971) no. 12: it has no Independence Day, which
first appears with the 1974 edition, and no Kateri.

### Kateri, Durocher, Bessette (Prot. CD 1208/82, 1982-12-29, `N1982-CD-1208-82`)

| Row                        | Day  | Grade             | Years     | Name                                |
| -------------------------- | ---- | ----------------- | --------- | ----------------------------------- |
| createNew StAndreBessette  | 1/6  | optional memorial | 1983–1985 | Blessed André Bessette, Religious   |
| createNew KateriTekakwitha | 7/14 | memorial          | 1983–1985 | Blessed Kateri Tekakwitha, Virgin   |
| createNew MarieDurocher    | 10/6 | optional memorial | 1983–1985 | Blessed Marie Rose Durocher, Virgin |

`until_year` 1986: US_1985 prints them from 1985-03-01, and 6 January 1985 needs this row.

### Guadalupe a feast (Prot. 1341/87, 1988-01-08, `N1988-1341-87`)

setProperty grade OurLadyOfGuadalupe to feast, 1988–1998 (`until_year` 1999, when `americas.json` makes it a feast for
the whole region).

### 1989 calendar changes (Prot. 1607/88, 1989-01-20, `N1989-1607-88`), from 1989

| Row                                           | Day   | Years     | Name                                                  |
| --------------------------------------------- | ----- | --------- | ----------------------------------------------------- |
| createNew StKatharineDrexel                   | 3/3   | 1989–2011 | Blessed Katharine Drexel, Virgin                      |
| setProperty name StKatharineDrexel (name_key) |       | 2001–2011 | Saint Katharine Drexel, Virgin (canonized 2000-10-01) |
| createNew StRoseDuchesne                      | 11/18 | 1989–2011 | Saint Rose Philippine Duchesne, Virgin                |
| createNew JuniperoSerra                       | 8/28  | 1989 only | Blessed Junípero Serra, Priest                        |
| moveEvent StJaneFrancesDeChantal 12/12 → 8/18 | 8/18  | 1989–2010 | (makes room for OurLadyOfGuadalupe)                   |

All optional memorials. "–2011" means `until_year` 2012. Serra's 28 August meets St Augustine's memorial, so in 1989
he is expected to be suppressed, with the engine's usual message.

Chantal stays on 18 August in the US after the 2002 edition moved her to 12 August for the whole Church: the USCCB
Sacramentary Supplement 2004 (<https://archive.org/details/sacramentarysupp0000cath>, p. 24, marked "In the dioceses of
the United States") still prints her on 18 August. The 2011 calendar has her on 12 August, so the row ends with
`until_year` 2011 (my call: the 2010 calendar decrees are the likeliest end, but no source dates it). From 2000 the
row moves her from 12 August, where `handleSaintJaneFrancesDeChantal` puts her, not from 12 December: the builder
checks how `moveEvent` finds the event and splits the row at 2000 if it needs the source date.

### Serra to 1 July (Prot. 1609/88, 1989-12-09, `N1989-1609-88`)

createNew JuniperoSerra, 7/1, optional memorial, 1990–2011, Blessed Junípero Serra, Priest.

### 1990 calendar changes (Prot. CD 885/90, 1990-12-20, `N1990-CD-885-90`), from 1991

| Row                                   | Day   | Years                | Name                                                          |
| ------------------------------------- | ----- | -------------------- | ------------------------------------------------------------- |
| moveEvent StPaulCross (existing row)  | 10/20 | from 1991 (was 2012) | unchanged; the decree replaces `missal` US_2011 as its source |
| createNew MiguelPro                   | 11/23 | 1991–2011            | Blessed Miguel Agustín Pro, Priest and Martyr                 |
| createNew JuanDiego                   | 12/9  | 1991–2007            | Blessed Juan Diego                                            |
| setProperty name JuanDiego (name_key) |       | 2002–2007            | Saint Juan Diego (canonized 2002-07-31)                       |

Optional memorials. Juan Diego enters the General Roman Calendar with the 2008 edition (`propriumdesanctis_2008`, in
force from 2008-11-01), so the US rows end with 2007 (`until_year` 2008). The builder checks the name the 2008 edition
gives him and whether the US name should differ.

### Damien (1999-12-20; transfer Prot. 2741/99/L, 2001-04-24, `N2001-2741-99-L`)

| Row                                         | Day  | Years     | Name                                                   |
| ------------------------------------------- | ---- | --------- | ------------------------------------------------------ |
| createNew StDamienVeuster                   | 4/15 | 2000 only | Blessed Damien de Veuster, Priest                      |
| createNew StDamienVeuster                   | 5/10 | 2001–2011 | Blessed Damien de Veuster, Priest                      |
| setProperty name StDamienVeuster (name_key) |      | 2010–2011 | Saint Damien de Veuster, Priest (canonized 2009-10-11) |

The 1999 grant has no known protocol number and is not in the register; its `decree` object cites the Hawaii Catholic
Herald (<https://hawaiicatholicherald.com/2013/04/26/st-damiens-feast-day-not-the-customary-date-of-death/>) as its
`url`, and the `reason` says the protocol is unknown. 15 April 2000 was a Lenten Saturday and 15 April 2001 Easter
Sunday, so the 2001 row may start in 2001 though the transfer came on 24 April.

### Day of Prayer, 22 January (Prot. 1381/01/L, 2002-04-17)

The US adaptation at GIRM no. 373, promulgated 2002-04-25 "effective immediately": first kept on 22 January 2003.
Source: May 2002 BCL Newsletter (<https://archive.ccwatershed.org/media/pdfs/12/03/06/10-13-20_0.pdf>).

| Row                                   | Years                | Name, color, Mass                                                                                                                                        |
| ------------------------------------- | -------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| createNew PrayerUnborn (name_key)     | 2003–2011            | Day of penance for violations to the dignity of the human person committed through acts of abortion; violet; "For the Preservation of Peace and Justice" |
| createNew PrayerUnborn (existing row) | from 2012 (was 2011) | unchanged                                                                                                                                                |

The 2003 row has the same Sunday rule (to 23 January) as the existing row, but not its grade: the USCCB 2011 calendar
(<https://www.usccb.org/resources/2011cal.pdf>) keeps 22 January as a weekday and lists both St Vincent and the day of
penance in brackets, its sign for optional memorials, with a violet Mass. So the 2003 row is an optional memorial
(grade 2) with a `grade_display` such as "Day of Penance", and St Vincent stays beside it. The new name and color come from the
2010 calendar decree (Prot. 578/10/L, 2010-07-24), which took effect with the 2011 Missal; the 2011 ordo still has
the penance text on 22 January, so the existing row starts in 2012. Its `decree` object cites 578/10/L with the
USCCB newsletter URL (<https://www.usccb.org/upload/divine-worship-newsletter-aug-sept-2010.pdf>). The exact title of
the 2003 row is the builder's to settle from the GIRM text, without a prefix.

### St Vincent (existing row)

The moveEvent to 23 January keeps `missal` US_2011 and changes `since_year` 2011 → 2012. In 2003–2011 St Vincent and
the day of penance share 22 January as two optional memorials, as the 2011 calendar shows; the tests assert both are
there.

### Rows that stay

- makePatron ImmaculateConception from 1970 (Pius IX, 1847).
- createNew ThanksgivingDay from 1970: its trial Mass was confirmed on 1 June 1969 (Canon Law Digest 7). Add a
  `decree` object (`dicastery`, date 1969-06-01) with a URL if one is found, else leave it without one and say so in
  the reason.
- moveEvent StElizabethPortugal (from 2012, US_2011).
- moveEvent StCamillusDeLellis to 18 July: see "St Camillus" below.

### St Camillus

The 1985 Sacramentary still prints St Camillus on 14 July, after Kateri's memorial, so in 1986–2010 her memorial
suppresses him, as the book implies. The USCCB 2011 calendar already has "[Saint Camillus de Lellis, priest]" on
18 July, and no decree for the move is in the register. By the owner's rule that an undated source counts from its
publication, the existing moveEvent changes `since_year` 2012 → 2011 (owner's decision). It keeps `missal` US_2011,
gains the 2011 calendar's URL (<https://www.usccb.org/resources/2011cal.pdf>), and its `reason` says that the move is
first attested by that calendar and that no decree was found.

### Canonizations of celebrations the editions name

The rule that names follow history covers the editions' rows too, within 1970–2011:

| Row                                          | Years     | Name                                                   |
| -------------------------------------------- | --------- | ------------------------------------------------------ |
| setProperty name StElizabethSeton (name_key) | 1976–1985 | Saint Elizabeth Ann Seton (canonized 1975-09-14)       |
| setProperty name StJohnNeumann (name_key)    | 1978–1985 | Saint John Neumann, Bishop (canonized 1977-06-19)      |
| setProperty name StAndreBessette (name_key)  | 2011 only | Saint André Bessette, Religious (canonized 2010-10-17) |

Each ends when the next edition, which prints the saint's name, takes over (`until_year` 1986 and 2012). Kateri
(canonized 2012) and Serra (2015) are still "Blessed" in the 2011 Missal's names: that is after 2011 and goes to a
follow-up issue.

### General Roman Calendar: St Pio of Pietrelcina (Prot. N. 887/02/L, 2002-06-26, `N2002-887-02-L`)

Owner's decision. The decree inscribed St Pio in the General Roman Calendar as an obligatory memorial on 23 September
(Notitiae 38, 2002, no. 435, p. 550), and the USCCB Sacramentary Supplement 2004 prints him as a memorial. The API
has him only with `propriumdesanctis_2008`. Add an item to `decrees.json`, after the pattern of
`StsLawrenceRuiz_Create`: `createNew` StPioPietrelcina, 9/23, grade 3, white, the 2008 edition's commons,
`since_year` 2002, `until_year` 2009, with `decree_protocol` "Prot. N. 887/02/L", `decree_date` 2002-06-26 and the
Notitiae URL. The 2008 edition takes effect on 2008-11-01, after 23 September, so the decree covers 2008 too. This
changes every calendar for 2002–2008, not only the US one. The builder also gives the item its names and readings in
`decrees/i18n` and `decrees/lectionary`, taken from the 2008 edition's, and sets the register entry's `applied_in`.

## Tests

- **Engine:** `name_key` on createNew and setProperty name: the name comes from the i18n entry under `name_key`;
  without it, from the `event_key`; a missing entry fails as today. The write path keeps it. The schema accepts it.
- **Calendar:** one test per year where something changes, asserting the date, grade and name of the celebrations
  concerned, at least: 1971 (none of the 1971 calendar), 1972, 4 January 1974 (Seton present, before the 1974
  edition), 1983, 6 January 1985, 1988 (Guadalupe a feast), 1989 (Drexel Blessed, Duchesne, Chantal 18 August,
  Serra 28 August suppressed by St Augustine), 1990 (Serra 1 July), 1991 (Pro, Juan Diego, Paul of the Cross
  20 October), 2000 (Damien 15 April), 2001 (Damien 10 May, Drexel Saint), 2002 (Juan Diego Saint), 2003
  (Day of Prayer, violet, its 2003 name), 2004 (Chantal 18 August, not 12 August), 2008 (Juan Diego from the General Roman Calendar only, once), 2010 (Damien
  Saint), 2011 (St Vincent on 22 January, Chantal 12 August), 2012 (St Vincent 23 January, the Day of Prayer's current name).
- **Beside the day of penance:** in 2003 and 2011, 22 January holds both St Vincent and the day of penance, each an
  optional memorial.
- **Canonizations:** Seton "Saint" in 1976 (and "Blessed" in 1975), Neumann "Saint" in 1978 (and "Blessed" in 1977),
  Bessette "Saint" in 2011 (and "Blessed" in 2010).
- **St Pio:** absent in 2001; a memorial on 23 September in 2002 and 2008, once, in the General Roman Calendar and
  in the US; once in 2009, from the 2008 edition.
- **St Camillus:** in 2010 he is not on 18 July and Kateri's memorial holds 14 July; in 2011 he is on 18 July.
- No duplicate on the days the editions take effect (1974, 1985, 2011).
- `composer test:quick`, `composer analyse`, `lint-missals`, `lint-diocesan-duplicates`, `lint-jsondata`; regenerate
  the golden masters and check that only the US years above change.

## Left to the builder

- Where in the engine and schemas `name_key` lives, and the exact `name_key` strings.
- The order of the new rows in `US.json` (chronological by decree is suggested).
- The wording of each `reason`, one sentence citing the decree.
- Whether a check in the lints or `DiocesanDuplicateCheck` needs to learn about the new rows.
