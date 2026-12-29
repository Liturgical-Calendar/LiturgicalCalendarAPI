# National Missal editions: names and curator notes

A national calendar lists its Missal editions in `metadata.missals`, oldest first (Italy: `IT_1983`, `IT_2020`). Each
edition is in use from `RomanMissal::getInUseFrom()` until the next one is: the day listed in `RomanMissal::$inUseFrom`
(the Messale Romano 2020 from 4 April 2021, Easter, the day CEI Prot. 551/19 made it obligatory), or else 1 January of its
`since_year`. The
first edition listed also covers the years before it.

The United States lists `US_1974`, `US_1985` and `US_2011` (#1331). The two _Sacramentaries_ print no day they enter
into use, so each is in force from its publication, dated by the latest day its copyright page prints: the 1974 edition
from 4 February 1974 (the confirmation of the Congregation for Divine Worship, Prot. 1762/73), the 1985 revision from
1 March 1985, each until the next edition starts. Each has its own sanctorale: the US proper of its printed calendar,
named in the API's style with the status the edition prints ("Blessed Elizabeth Ann Seton" in 1974). Our Lady of
Guadalupe, a US memorial in both, ends in the 1985 edition with an `until_year` of 1999, when the Americas region makes
her a Feast.

Weblate holds the current wording of every name. Two files, kept in the edition's folder
(`jsondata/sourcedata/rite/roman/missal_editions/<EDITION>/`, outside the missals tree, whose folders each hold a
sanctorale) and never sent to Weblate, record what an
edition says otherwise. A nation's Missal of one period concerns no other language.

## `name_overrides/<locale>.json`

The names a previous edition prints differently from the current wording (#1262), validated by
`jsondata/schemas/MissalNameOverrides.json`:

```json
{
    "StsPaulMiki": "San Paolo Miki e compagni, martiri",
    "StExample": { "name": "Beato …", "until": "1984-05-06" }
}
```

- Only differences are recorded, and only for a previous edition: the current one has no overrides.
- An object entry stops at `until` (the first day the current name applies), for a change within the edition's period.
  A canonization is not such a change by itself: a celebration enters the calendar by its insertion decree (#1306).
- They apply to the sanctorale of national and diocesan calendars, on the date each celebration is kept, so a liturgical
  year can switch editions in Advent, and a celebration transferred past an `until` or an edition's first day takes the
  name in force on its new date (#1309). Decrees and the wider-region, national and diocesan rows are applied afterwards
  and win.
- Titles that a later step adds are left out: a doctor title conferred by decree (`makeDoctor`, e.g. St Teresa of Jesus)
  and a patron title from the national, wider-region or diocesan rows (e.g. St Catherine of Siena, patroness of Italy).
  A doctor title that the name carries in its own right ("San Girolamo, sacerdote e dottore della Chiesa") is recorded.

The Italian 1983 file was read from the second edition (2015 reprint). Celebrations added on reprint insert pages
(numbered like `585/2`) are not 1983 text.

## `notes/<locale>.json`

Curator notes of an edition (#1270), validated by `jsondata/schemas/MissalNotes.json`: where the API departs from the
edition as printed, and what it follows instead.

```json
[
    {
        "event_key": "StsPaulMiki",
        "kind": "name_differs_from_missal",
        "printed": "Santi Paolo Miki, presbitero, e compagni, martiri",
        "text": "Il Messale Romano (2020) stampa …",
        "source": { "label": "Notitiae 5 (1969), n. 47, p. 303", "register_id": "N1969-047-p89-1" }
    }
]
```

Once every layer is applied, each celebration dated within the edition's period carries its notes: a `notes` list in
JSON and YAML, `<Notes><Note>` in XML, and the note text at the end of the ICS `DESCRIPTION` and `X-ALT-DESC`. The
`register_id` names the entry in `docs/decrees/notitiae-register.json`; `printed` stays in the source file for curators
and is not served.
