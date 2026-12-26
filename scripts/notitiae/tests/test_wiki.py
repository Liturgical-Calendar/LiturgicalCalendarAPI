import json
import tempfile
import unittest
from pathlib import Path

import notitiae
from notitiae.issues import REGISTER
from notitiae.tests.test_merge import entry
from notitiae.wiki import MAIN_PAGE, line, mark, render_wiki, write_pages

COUNTRY_NAMES = Path(notitiae.__file__).with_name("country_names.json")


class CountryNamesTest(unittest.TestCase):
    def test_every_register_nation_has_a_name(self):
        entries = json.loads(REGISTER.read_text(encoding="utf-8"))
        names = json.loads(COUNTRY_NAMES.read_text(encoding="utf-8"))
        nations = {e["target"]["nation"] for e in entries if e["target"].get("nation")}
        self.assertEqual(sorted(nations - names.keys()), [])
        for code, name in names.items():
            self.assertIsInstance(name, str, code)
            self.assertTrue(name.strip(), code)



def implemented(e):
    e["api"]["calendar_implemented"] = True
    return e


class RenderWikiTest(unittest.TestCase):
    def test_marks(self):
        applied = implemented(entry("N1", "P 1", "1976-01-01"))
        applied["api"]["status"] = "applied"
        self.assertEqual(mark(applied), "✅")
        self.assertEqual(mark(implemented(entry("N2", "P 2", "1976-01-01"))), "⬜")
        self.assertEqual(mark(entry("N3", "P 3", "1976-01-01")), "➖")
        outside = entry("N4", "P 4", "1976-01-01")
        outside["api"]["status"] = "applied"
        self.assertEqual(mark(outside), "✅")

    def test_line_layout(self):
        e = entry("N1976-1-76", "CD 1/76", "1976-01-01")
        e["needs_review"] = True
        e["api"].update(status="applied", applied_in="decrees.json")
        self.assertEqual(
            line(e),
            "- ✅ 1976-01-01 · CD 1/76 · s ([Notitiae 1976 p. ?](https://x/y.pdf#page=5))"
            " — followed in decrees.json ⚠ summary not yet checked against the source",
        )

    def test_a_not_applicable_act_is_marked_and_says_why(self):
        e = implemented(entry("N1966-1-66", "SCR 1/66", "1966-05-13"))
        e["api"].update(status="not_applicable", note="a ruling for 1967, before the API's first year")
        self.assertEqual(mark(e), "⚪")
        outside = entry("N1966-2-66", "SCR 2/66", "1966-05-14")
        outside["api"].update(status="not_applicable", note="procedural")
        self.assertEqual(mark(outside), "⚪")
        self.assertEqual(
            line(e),
            "- ⚪ 1966-05-13 · SCR 1/66 · s ([Notitiae 1976 p. ?](https://x/y.pdf#page=5))"
            " — not applicable: a ruling for 1967, before the API's first year",
        )

    def test_an_applied_act_shows_its_note(self):
        e = implemented(entry("N1976-1-76", "CD 1/76", "1976-01-01"))
        e["api"].update(status="applied", applied_in="nations/IT/IT.json", note="from 1977")
        self.assertTrue(line(e).endswith(" — followed in nations/IT/IT.json (from 1977)"))

    def test_main_page_counts_and_explains_the_not_applicable_mark(self):
        e = implemented(entry("N1966-1-66", "SCR 1/66", "1966-05-13", level="general", nation=None))
        e["api"].update(status="not_applicable", note="procedural")
        main = render_wiki([e], {}, {})[MAIN_PAGE]
        self.assertIn("- ⚪ the act cannot be followed by a calendar API; the line says why", main)
        self.assertIn("not applicable: 1.", main)

    def test_main_page_holds_implemented_and_index(self):
        g = implemented(entry("N-GEN", "P 1", "1970-01-01", level="general", nation=None))
        it = entry("N-IT", "P 2", "1971-01-01", nation="IT")
        pages = render_wiki([g, it], {}, {"IT": "Italy"})
        main = pages[MAIN_PAGE]
        self.assertIn("## General Roman Calendar", main)
        self.assertNotIn("N-IT", main)
        self.assertNotIn("1971-01-01", main)
        row = next(row for row in main.splitlines() if "[Italy](Decrees-and-responsa-IT)" in row)
        self.assertEqual([c.strip() for c in row.strip().strip("|").split("|")][1], "1")
        self.assertIn("Decrees-and-responsa-IT.md", pages)

    def test_country_page_sections(self):
        nat = entry("N-NAT", "P 1", "1970-01-01", nation="IT")
        dio = entry("N-DIO", "P 2", "1970-01-01", level="diocesan", nation="IT")
        dio["target"]["diocese"] = "Adriensis"
        oth = entry("N-OTH", "P 3", "1970-01-01", level="other", nation="IT")
        page = render_wiki([oth, dio, nat], {}, {"IT": "Italy"})["Decrees-and-responsa-IT.md"]
        self.assertTrue(page.startswith("<!-- markdownlint-disable MD013"))
        self.assertIn("# Italy", page)
        a = page.index("## National calendar")
        b = page.index("## Adriensis")
        c = page.index("## Towns, parishes and shrines")
        self.assertLess(a, b)
        self.assertLess(b, c)

    def test_unimplemented_diocese_of_implemented_nation_goes_to_country_page(self):
        us = implemented(entry("N-USN", "P 1", "1970-01-01", nation="US"))
        dio = entry("N-USD", "P 2", "1972-02-02", level="diocesan", nation="US")
        pages = render_wiki([us, dio], {}, {"US": "United States"})
        self.assertIn("1972-02-02", pages["Decrees-and-responsa-US.md"])
        self.assertNotIn("1972-02-02", pages[MAIN_PAGE])

    def test_religious_act_naming_a_country(self):
        e = entry("N-SJ", "P 1", "1973-03-03", level="religious", nation="IT")
        e["target"]["institute"] = "Societas Iesu"
        pages = render_wiki([e], {}, {"IT": "Italy"})
        page = pages["Decrees-and-responsa-religious-institutes.md"]
        self.assertIn("## Societas Iesu", page)
        self.assertIn("1973-03-03", page)
        self.assertNotIn("Decrees-and-responsa-IT.md", pages)

    def test_sub_page_has_the_legend(self):
        page = render_wiki([entry("N-L", "P 1", "1970-01-01", nation="FR")], {}, {"FR": "France"})["Decrees-and-responsa-FR.md"]
        self.assertIn("- ➖ the calendar the act concerns is not in the API yet", page)

    def test_diocese_headings_are_said_to_be_printed_spellings(self):
        dio = entry("N-D", "P 1", "1970-01-01", level="diocesan", nation="IT")
        dio["target"]["diocese"] = "Aquensis"
        page = render_wiki([dio], {}, {"IT": "Italy"})["Decrees-and-responsa-IT.md"]
        self.assertIn("as *Notitiae* prints them", page)

    def test_a_nation_the_api_has_is_named_as_such_on_its_sub_page_and_in_the_index(self):
        nat = implemented(entry("N-USN", "P 1", "1970-01-01", nation="US"))
        dio = entry("N-USD", "P 2", "1972-02-02", level="diocesan", nation="US")
        fr = entry("N-FR", "P 3", "1973-03-03", nation="FR")
        pages = render_wiki([nat, dio, fr], {}, {"US": "United States", "FR": "France"})
        self.assertIn("The national calendar of United States is in the API", pages["Decrees-and-responsa-US.md"])
        self.assertNotIn("is in the API", pages["Decrees-and-responsa-FR.md"])
        main = pages[MAIN_PAGE]
        self.assertIn("## Acts on calendars not yet in the API, by country", main)
        self.assertNotIn("## Calendars not yet in the API", main)
        row = next(row for row in main.splitlines() if "(Decrees-and-responsa-US)" in row)
        self.assertIn("dioceses and places", row)

    def test_no_country_page(self):
        e = entry("N-X", "P 1", "1974-04-04", level="other", nation=None)
        self.assertIn("1974-04-04", render_wiki([e], {}, {})["Decrees-and-responsa-other.md"])

    def test_unknown_country_code(self):
        e = entry("N-ZZ", "P 1", "1975-05-05", nation="ZZ")
        page = render_wiki([e], {}, {})["Decrees-and-responsa-ZZ.md"]
        self.assertIn("# ZZ", page)

    def test_undated_sorted_last(self):
        undated = entry("N-A", "P 1", None, nation="IT")
        dated = entry("N-B", "P 2", "1980-01-01", nation="IT")
        page = render_wiki([undated, dated], {}, {"IT": "Italy"})["Decrees-and-responsa-IT.md"]
        self.assertIn("????-??-??", page)
        self.assertLess(page.index("1980-01-01"), page.index("????-??-??"))

    def test_write_pages_removes_stale_pages(self):
        with tempfile.TemporaryDirectory() as tmp:
            out = Path(tmp)
            (out / "Decrees-and-responsa-FR.md").write_text("old", encoding="utf-8")
            (out / "unrelated.txt").write_text("keep", encoding="utf-8")
            write_pages({MAIN_PAGE: "x"}, out)
            self.assertFalse((out / "Decrees-and-responsa-FR.md").exists())
            self.assertTrue((out / "unrelated.txt").exists())
            self.assertEqual((out / MAIN_PAGE).read_text(encoding="utf-8").strip(), "x")


if __name__ == "__main__":
    unittest.main()
