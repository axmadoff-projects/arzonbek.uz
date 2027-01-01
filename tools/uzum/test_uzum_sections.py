"""Проверка разбора остальных разделов без сети. Запуск: python -B test_uzum_sections.py"""
import unittest

from uzum_sections import build, model_codes


def product(title):
    return {
        "id": 10, "title": title, "description": "", "attributes": [], "isBlockedOrArchived": False, "photos": [],
        "shop": {"id": 1, "title": "Shop", "rating": 4.9, "feedbackQuantity": 100, "official": False},
        "skuList": [{"id": 20, "availableAmount": 3, "properties": [], "characteristicValues": [],
                     "priceBlock": {"sellPrice": {"amount": 5000000}, "finalPrice": None},
                     "photos": [{"link": {"high": "https://images.uzum.uz/a.jpg"}}]}],
    }


class Sections(unittest.TestCase):
    def test_one_tv(self):
        items, skipped = build("tv", [product("Телевизор TCL 55T6D QLED 4K, 55 дюймов, HDR10+")])
        self.assertEqual(skipped, [])
        self.assertEqual((items[0]["name"], items[0]["price"]), ('TCL 55T6D 55"', 5000000))

    def test_codes(self):
        self.assertEqual(model_codes("Холодильник Artel HD 345 RND, 265 л"), ["HD 345 RND"])
        self.assertEqual(model_codes("Кондиционер AUX 12000 BTU, R32, до 35 м²"), [])


if __name__ == "__main__":
    unittest.main()
