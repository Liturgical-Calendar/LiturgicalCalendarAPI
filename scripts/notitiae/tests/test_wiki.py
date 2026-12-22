import json
import unittest
from pathlib import Path

import notitiae
from notitiae.issues import REGISTER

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


if __name__ == "__main__":
    unittest.main()
