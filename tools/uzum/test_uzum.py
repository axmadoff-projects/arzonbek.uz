"""Тест разбора одного товара. Запуск: python test_uzum.py"""
import unittest

from uzum_smartphones import OLD_IPHONE, best_per_seller, parse_product, select


def sku(sku_id, memory, color, price, left):
    return {"id": sku_id, "availableAmount": left, "properties": [], "photos": [],
            "priceBlock": {"sellPrice": {"amount": price}, "finalPrice": None},
            "characteristicValues": [
                {"title": memory, "value": memory, "characteristic": {"title": "Память"}},
                {"title": color, "value": "#000", "characteristic": {"title": "Цвет"}}]}


TITLE = "Смартфон Samsung Galaxy S25 5G, 12+256ГБ, Dual SIM, Gray"


def product(**changes):
    base = {
        "id": 100, "title": TITLE, "description": "", "attributes": [], "isBlockedOrArchived": False,
        "shop": {"id": 7, "title": "Shop", "rating": 4.8, "feedbackQuantity": 100, "official": False},
        "photos": [{"link": {"high": "https://images.uzum.uz/a.jpg"}}],
        "skuList": [sku(1, "12GB | 256GB", "Серый", 9000000, 0),
                    sku(2, "12GB | 256GB", "Черный", 9100000, 3),
                    sku(3, "8GB | 256GB", "Черный", 8000000, 1)]}
    return {**base, **changes}


class ParseProduct(unittest.TestCase):
    def test_one_product(self):
        items, skipped = parse_product(product())
        self.assertEqual(skipped, [])
        items, rejected = select(items)
        self.assertEqual([r["reason"] for r in rejected], ["такой памяти производитель не выпускает"])
        item, = best_per_seller(items)
        self.assertEqual(
            (item["id"], item["name"], item["full_name"], item["price"], item["available"], item["sim"]),
            ("2", "Samsung Galaxy S25 5G 12/256GB", TITLE, 9100000, True, "dual"))
        self.assertEqual(item["url"], "https://uzum.uz/ru/product/100?skuId=2")
        self.assertEqual(item["seller"], {"name": "Shop", "rating": 4.8, "reviews": 100, "official": False})

    def test_used_and_weak_seller_are_left_out(self):
        self.assertEqual(parse_product(product(description="Состояние аккумулятора — 80–97%"))[0], [])
        weak = product(shop={"id": 8, "title": "New", "rating": 5.0, "feedbackQuantity": 4, "official": False})
        self.assertEqual(select(parse_product(weak)[0])[0], [])


class OldIphone(unittest.TestCase):
    def test_pattern(self):
        self.assertTrue(OLD_IPHONE.match("Apple iPhone 13 128GB"))
        self.assertFalse(OLD_IPHONE.match("Apple iPhone 17 Pro 256GB"))


if __name__ == "__main__":
    unittest.main()
