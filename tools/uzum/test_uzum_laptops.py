"""Проверка разбора ноутбука без сети. Запуск: python -B test_uzum_laptops.py"""
import unittest

from uzum_laptops import apple_model, parse_product


def product(title, values):
    return {
        "id": 10, "title": title, "description": "", "attributes": [], "isBlockedOrArchived": False, "photos": [],
        "shop": {"id": 1, "title": "Shop", "rating": 4.9, "feedbackQuantity": 100, "official": False},
        "skuList": [{"id": 20, "availableAmount": 3, "properties": [],
                     "characteristicValues": [{"title": v, "value": None, "characteristic": {"title": "Память"}}
                                              for v in values],
                     "priceBlock": {"sellPrice": {"amount": 9000000}, "finalPrice": None},
                     "photos": [{"link": {"high": "https://images.uzum.uz/a.jpg"}}]}],
    }


class Laptops(unittest.TestCase):
    def test_one_laptop(self):
        items, skipped = parse_product(product(
            "Ноутбук HP Victus 15, Intel Core i5-13420H, RTX 3050 6GB, 8/512 ГБ, 15.6 FHD", []))
        self.assertEqual(skipped, [])
        self.assertEqual((items[0]["name"], items[0]["ram_gb"], items[0]["storage_gb"]),
                         ("HP Victus 15 Core i5-13420H 8/512GB", 8, 512))

    def test_chip_comes_from_variant(self):
        title = "Ноутбук MacBook Air 13, M1, M2, M3, 8, 16, 256 ГБ"
        self.assertEqual(apple_model(title, ["Air 13 M3/16GB/256GB"]), "MacBook Air 13 M3")
        self.assertIsNone(apple_model(title, []))


if __name__ == "__main__":
    unittest.main()
