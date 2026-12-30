import pathlib
import unittest

import radius

PAGE = (pathlib.Path(__file__).resolve().parents[2] / "tests" / "fixtures" / "radius-cards.html").read_text(encoding="utf-8")


class Radius(unittest.TestCase):
    def test_parse(self):
        offers = radius.parse(PAGE)
        self.assertEqual(len(offers), 3)
        self.assertEqual(offers[0]["price"], 1599000)
        self.assertTrue(offers[0]["url"].startswith("https://radius.uz/ru/product/"))

    def test_pages_stop_when_repeated(self):
        pages, failed = radius.collect({"https://radius.uz/ru/category/1-x": 5}, lambda url: PAGE, [])
        self.assertEqual((list(pages), failed), (["https://radius.uz/ru/category/1-x"], 0))


if __name__ == "__main__":
    unittest.main()
