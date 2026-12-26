from pathlib import Path
import unittest

from notitiae.merge import is_implemented, merge, normalise_id

IMPL = {"nations": {"IT", "US"}, "dioceses": {"boston_us"}, "wider_regions": {"europe"}}


def entry(id_, protocol, date, level="national", nation="IT", diocese_id=None, page=5, issue="116", pdf="Notitiae-116-1976.pdf"):
    return {
        "id": id_, "protocol": protocol, "date": date, "kind": "particular_calendar_change",
        "source": {"volume": 12, "year": 1976, "issue": issue, "pdf": pdf, "pdf_pages": [page, page],
                   "printed_pages": [None, None], "url": "https://x/y.pdf"},
        "target": {"level": level, "nation": nation, "diocese": None, "diocese_id": diocese_id, "institute": None},
        "celebration": None, "summary_en": "s", "excerpt": "e",
        "api": {"calendar_implemented": False, "status": "recorded", "applied_in": None}, "needs_review": False,
    }


class IsImplementedTest(unittest.TestCase):
    def test_levels(self):
        self.assertTrue(is_implemented({"level": "general"}, IMPL))
        self.assertTrue(is_implemented({"level": "national", "nation": "IT"}, IMPL))
        self.assertFalse(is_implemented({"level": "national", "nation": "FR"}, IMPL))
        self.assertTrue(is_implemented({"level": "diocesan", "nation": "US", "diocese_id": "boston_us"}, IMPL))
        self.assertFalse(is_implemented({"level": "diocesan", "nation": "US", "diocese_id": None}, IMPL))
        self.assertTrue(is_implemented({"level": "wider_region", "wider_region": "Europe"}, IMPL))
        self.assertFalse(is_implemented({"level": "religious", "institute": "OFM"}, IMPL))


class MergeTest(unittest.TestCase):
    def test_sets_flag_and_sorts(self):
        out = merge([[entry("N1976-2-76", "CD 2/76", "1976-03-01"), entry("N1976-1-76", "CD 1/76", "1976-01-01", nation="FR")]], IMPL)
        self.assertEqual(["N1976-1-76", "N1976-2-76"], [e["id"] for e in out])
        self.assertFalse(out[0]["api"]["calendar_implemented"])
        self.assertTrue(out[1]["api"]["calendar_implemented"])

    def test_same_protocol_across_fragments_is_one_entry_with_also_in(self):
        a = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=5)
        b = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=40)
        out = merge([[a], [b]], IMPL)
        self.assertEqual(1, len(out))
        self.assertEqual([40, 40], out[0]["also_in"][0]["pdf_pages"])

    def test_null_dates_sort_last(self):
        out = merge([[entry("N1976-p9-1", None, None), entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL)
        self.assertEqual("N1976-116-p9-1", out[-1]["id"])

    def test_ids_are_normalised_before_dedupe(self):
        # The same protocol-less act, once per fragment, but written under two different spellings of the id.
        a = entry("N1976-p9-1", None, None, page=9)
        b = entry("N1976-116-p9-1", None, None, page=40)
        out = merge([[a], [b]], IMPL)
        self.assertEqual(["N1976-116-p9-1"], [e["id"] for e in out])
        self.assertEqual([[40, 40]], [s["pdf_pages"] for s in out[0]["also_in"]])

    def test_same_id_different_pdf_and_protocol_is_refused(self):
        a = entry("N1976-1-76", "CD 1/76", "1976-01-01", pdf="Notitiae-116-1976.pdf")
        b = entry("N1976-1-76", "CD 1/76 bis", "1976-01-01", pdf="Notitiae-117-1976.pdf")
        with self.assertRaises(ValueError) as cm:
            merge([[a], [b]], IMPL)
        self.assertIn("N1976-1-76", str(cm.exception))
        self.assertIn("Notitiae-116-1976.pdf", str(cm.exception))
        self.assertIn("Notitiae-117-1976.pdf", str(cm.exception))

    def test_same_id_different_pdf_null_protocol_is_refused(self):
        a = entry("N1976-p9-1", None, None, pdf="Notitiae-116-1976.pdf", issue="116")
        b = entry("N1976-p9-1", None, None, pdf="Notitiae-116-1976-bis.pdf", issue="116")
        with self.assertRaises(ValueError):
            merge([[a], [b]], IMPL)

    def test_same_id_different_pdf_same_protocol_folds(self):
        a = entry("N1976-1-76", "CD 1/76", "1976-01-01", pdf="Notitiae-116-1976.pdf")
        b = entry("N1976-1-76", "CD 1/76", "1976-01-01", pdf="Notitiae-117-1976.pdf")
        out = merge([[a], [b]], IMPL)
        self.assertEqual(1, len(out))
        self.assertEqual("Notitiae-117-1976.pdf", out[0]["also_in"][0]["pdf"])

    def test_remerge_of_previous_output_is_idempotent(self):
        # main() folds the previous register back in ahead of the fragments; a citation must never be appended twice,
        # and an entry's own source must never land in its also_in.
        a = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=5)
        b = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=40)
        first = merge([[a], [b]], IMPL)
        second = merge([first, [a], [b]], IMPL)
        self.assertEqual(first, second)
        self.assertEqual([[40, 40]], [s["pdf_pages"] for s in second[0]["also_in"]])

    def test_polluted_also_in_is_cleaned_on_intake(self):
        a = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=5)
        other = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=40)["source"]
        a["also_in"] = [a["source"], other, other]
        out = merge([[a]], IMPL)
        self.assertEqual([other], out[0]["also_in"])

    def test_same_id_same_pdf_different_protocol_folds(self):
        # Two printings in one volume (full text + Summarium) may spell the protocol differently; that is not a cross-volume fold.
        a = entry("N1976-1-76", "Prot. CD 1/76", "1976-01-01", page=5)
        b = entry("N1976-1-76", "CD 1/76", "1976-01-01", page=40)
        self.assertEqual(1, len(merge([[a], [b]], IMPL)))


class NormaliseIdTest(unittest.TestCase):
    def test_protocol_less_id_gets_issue_token(self):
        self.assertEqual("N1976-116-p9-1", normalise_id(entry("N1976-p9-1", None, None)))
        self.assertEqual("N1976-116-p9-1-2", normalise_id(entry("N1976-p9-1-2", None, None)))
        self.assertEqual("N2008-521-522-p51-1", normalise_id(entry("N2008-p51-1", None, None, issue="521-522")))
        self.assertEqual("N2016-593-NS-001-p38-1", normalise_id(entry("N2016-p38-1", None, None, issue="593-NS-001")))

    def test_wrong_issue_token_is_rebuilt_from_source_issue(self):
        # A protocol-less id whose token was written as printed ("36") rather than as the file spells it ("036").
        self.assertEqual("N1967-036-p27-1", normalise_id(entry("N1967-36-p27-1", None, None, issue="036", pdf="Notitiae-036-1967.pdf")))
        self.assertEqual("N1973-085-p21-1-2", normalise_id(entry("N1973-85-p21-1-2", None, None, issue="085", pdf="Notitiae-085-1973.pdf")))
        self.assertEqual("N2016-593-NS-001-p38-1", normalise_id(entry("N2016-593-p38-1", None, None, issue="593-NS-001")))

    def test_bare_n_token_is_dropped(self):
        self.assertEqual("N1969-833-69", normalise_id(entry("N1969-N-833-69", "Prot. N. 833/69", None)))

    def test_regular_ids_are_unchanged(self):
        for id_ in ("N1976-CD-1131-76", "N2016-257-16", "N2001-551-00-L", "N2002-444-02-L-2", "N1976-116-p9-1"):
            self.assertEqual(id_, normalise_id(entry(id_, "x", None)))

    def test_idempotent(self):
        e = entry("N1976-p9-1", None, None)
        once = normalise_id(e)
        e["id"] = once
        self.assertEqual(once, normalise_id(e))



class ReviewIdentityTest(unittest.TestCase):
    def setUp(self):
        self.e = entry("N1976-1-76", "CD 1/76", "1976-01-01")
        self.e["excerpt"] = "Prot. CD 1/76.  Decretum   de festo"

    def test_a_decision_must_name_the_start_of_its_act(self):
        with self.assertRaises(ValueError):
            merge([[self.e]], IMPL, {"N1976-1-76": {"status": "applied", "applied_in": "a.json"}})

    def test_a_decision_for_another_act_under_the_same_id_stops_the_merge(self):
        d = {"status": "applied", "applied_in": "a.json", "act": "Decretum de alio festo", "calendar": "national/IT"}
        with self.assertRaises(ValueError) as ctx:
            merge([[self.e]], IMPL, {"N1976-1-76": d})
        self.assertIn("N1976-1-76", str(ctx.exception))

    def test_a_decision_for_the_same_act_on_another_calendar_stops_the_merge(self):
        d = {"act": "Prot. CD 1/76.", "calendar": "national/PL", "status": "applied", "applied_in": "a.json"}
        with self.assertRaises(ValueError) as ctx:
            merge([[self.e]], IMPL, {"N1976-1-76": d})
        self.assertIn("national/IT", str(ctx.exception))

    def test_the_calendar_names_every_field_of_the_target(self):
        from notitiae.merge import calendar_of
        europe = {"level": "wider_region", "nation": None, "wider_region": "Europe", "diocese": None, "diocese_id": None, "institute": None}
        americas = dict(europe, wider_region="Americas")
        self.assertEqual("wider_region/Europe", calendar_of(europe))
        self.assertNotEqual(calendar_of(europe), calendar_of(americas))
        rome = {"level": "diocesan", "nation": "IT", "diocese": "Roma", "diocese_id": "romamo_it", "institute": None}
        self.assertEqual("diocesan/IT/romamo_it/Roma", calendar_of(rome))
        self.assertEqual("religious/X/new", calendar_of({"level": "religious", "institute": "X", "future_field": "new"}))

    def test_a_corrected_excerpt_says_to_update_the_quote(self):
        d = {"act": "Prot. CD 1/67.", "calendar": "national/IT", "status": "applied", "applied_in": "a.json"}
        with self.assertRaises(ValueError) as ctx:
            merge([[self.e]], IMPL, {"N1976-1-76": d})
        self.assertIn("update its act quote", str(ctx.exception))

    def test_the_act_is_matched_by_its_opening_words_whitespace_aside(self):
        d = {"status": "applied", "applied_in": "a.json", "act": "Prot. CD 1/76. Decretum", "calendar": "national/IT"}
        out = merge([[self.e]], IMPL, {"N1976-1-76": d})
        self.assertEqual("applied", out[0]["api"]["status"])


class LoadReviewTest(unittest.TestCase):
    def test_a_missing_review_file_is_an_error_not_an_empty_review(self):
        import tempfile
        from notitiae.merge import load_review
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(SystemExit) as ctx:
                load_review(Path(d) / "notitiae-review.json")
        self.assertIn("notitiae-review.json", str(ctx.exception))

    def test_a_review_file_that_is_not_an_object_is_an_error(self):
        import tempfile
        from notitiae.merge import load_review
        for text in ("null\n", "[]\n", "\"x\"\n"):
            with self.subTest(text=text), tempfile.TemporaryDirectory() as d:
                f = Path(d) / "notitiae-review.json"
                f.write_text(text, encoding="utf-8")
                with self.assertRaises(SystemExit):
                    load_review(f)

    def test_an_empty_review_file_is_an_intended_reset(self):
        import tempfile
        from notitiae.merge import load_review
        with tempfile.TemporaryDirectory() as d:
            f = Path(d) / "notitiae-review.json"
            f.write_text("{}\n", encoding="utf-8")
            self.assertEqual({}, load_review(f))

if __name__ == "__main__":
    unittest.main()


class ReviewTest(unittest.TestCase):
    def test_a_decision_sets_status_applied_in_and_note(self):
        review = {
            "N1976-1-76": {"act": "e", "calendar": "national/IT", "status": "applied", "applied_in": "nations/IT/IT.json", "note": "since 1977"},
            "N1976-2-76": {"act": "e", "calendar": "national/IT", "status": "not_applicable", "note": "before 1970"},
        }
        out = merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01"), entry("N1976-2-76", "CD 2/76", "1976-02-01")]], IMPL, review)
        self.assertEqual({"calendar_implemented": True, "status": "applied", "applied_in": "nations/IT/IT.json", "note": "since 1977"}, out[0]["api"])
        self.assertEqual({"calendar_implemented": True, "status": "not_applicable", "applied_in": None, "note": "before 1970"}, out[1]["api"])

    def test_an_act_whose_decision_is_removed_goes_back_to_recorded(self):
        e = entry("N1976-1-76", "CD 1/76", "1976-01-01")
        e["api"].update(status="applied", applied_in="decrees.json", note="n")
        out = merge([[e]], IMPL, {})
        self.assertEqual({"calendar_implemented": True, "status": "recorded", "applied_in": None}, out[0]["api"])

    def test_without_a_review_the_stored_status_is_kept(self):
        e = entry("N1976-1-76", "CD 1/76", "1976-01-01")
        e["api"].update(status="applied", applied_in="decrees.json")
        out = merge([[e]], IMPL)
        self.assertEqual(("applied", "decrees.json"), (out[0]["api"]["status"], out[0]["api"]["applied_in"]))

    def test_a_decision_for_an_unknown_id_is_refused(self):
        with self.assertRaises(ValueError) as cm:
            merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL, {"N1976-9-76": {"act": "e", "calendar": "national/IT", "status": "not_applicable", "note": "x"}})
        self.assertIn("N1976-9-76", str(cm.exception))

    def test_an_applied_decision_must_say_where(self):
        with self.assertRaises(ValueError):
            merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL, {"N1976-1-76": {"act": "e", "calendar": "national/IT", "status": "applied"}})

    def test_a_not_applicable_decision_must_say_why(self):
        with self.assertRaises(ValueError):
            merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL, {"N1976-1-76": {"act": "e", "calendar": "national/IT", "status": "not_applicable"}})

    def test_a_decision_back_to_recorded_clears_applied_in_and_note(self):
        e = entry("N1976-1-76", "CD 1/76", "1976-01-01")
        e["api"].update(status="applied", applied_in="decrees.json", note="n")
        out = merge([[e]], IMPL, {"N1976-1-76": {"act": "e", "calendar": "national/IT", "status": "recorded"}})
        self.assertEqual({"calendar_implemented": True, "status": "recorded", "applied_in": None}, out[0]["api"])

    def test_fields_of_the_wrong_type_are_refused(self):
        bad = [
            {"act": "e", "calendar": "national/IT", "status": "applied", "applied_in": 123},
            {"act": "e", "calendar": "national/IT", "status": "applied", "applied_in": "a.json", "note": True},
            {"act": "e", "calendar": "national/IT", "status": "not_applicable", "note": True},
            {"act": "e", "calendar": "national/IT", "status": "not_applicable", "note": "x", "applied_in": 5},
            {"act": "e", "calendar": "national/IT", "status": "recorded", "note": ""},
        ]
        for decision in bad:
            with self.subTest(decision=decision), self.assertRaises(ValueError):
                merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL, {"N1976-1-76": decision})

    def test_a_decision_that_is_not_an_object_is_refused(self):
        with self.assertRaises(ValueError):
            merge([[entry("N1976-1-76", "CD 1/76", "1976-01-01")]], IMPL, {"N1976-1-76": "applied"})
