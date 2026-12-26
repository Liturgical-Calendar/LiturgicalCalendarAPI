# National Missal editions: names and curator notes

A national calendar lists its Missal editions in `metadata.missals`, oldest first (Italy: `IT_1983`, `IT_2020`). Each
edition is in use from `RomanMissal::getInUseFrom()` until the next one is: the day listed in `RomanMissal::$inUseFrom`
(the Messale Romano 2020 from the First Sunday of Advent, 29 November 2020), or else 1 January of its `since_year`. The
first edition listed also covers the years before it.

Weblate holds the current wording of every name. Two files, kept in the edition's folder
(`jsondata/sourcedata/rite/roman/missals/propriumdesanctis_<EDITION>/`) and never sent to Weblate, record what an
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
- They apply to the sanctorale of national and diocesan calendars, on each celebration's own date, so a liturgical year
  can switch editions in Advent. Decrees and the wider-region, national and diocesan rows are applied afterwards and win.
- Patron and doctor titles are left out: the calendar rows and the decrees add them.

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
