"""Тест разбора товара без сети: python test_collect.py"""
import json
import pathlib
import tempfile
import unittest
from unittest import mock

import catalog
import collect


def row(name, **offer):
    return {"sku": "28520", "name": name, "image": "https://cdn.mediapark.uz/imgs/a.webp",
            "url": "https://mediapark.uz/products/view/x-28520",
            "offers": {"price": 15208000, "priceCurrency": "UZS",
                       "availability": "https://schema.org/InStock", **offer}}


class ParseTest(unittest.TestCase):
    def test_one_product(self):
        ld = {"@graph": [{"@type": "ItemList", "numberOfItems": 1, "itemListElement": [
            {"item": row("Смартфон Samsung Galaxy S25 Ultra (12/256) Titanium Gray ")}]}]}
        html = f'<script type="application/ld+json">{json.dumps(ld)}</script>'
        total, items = collect.parse_list(html)
        self.assertEqual(total, 1)
        self.assertEqual(collect.make_item(items[0], "phones")[0], {
            "id": "28520", "name": "Samsung Galaxy S25 Ultra 12/256GB", "brand": "Samsung",
            "url": "https://mediapark.uz/products/view/x-28520", "price": 15208000, "available": True,
            "image": "https://cdn.mediapark.uz/imgs/a.webp", "ram_gb": 12, "storage_gb": 256})

    def test_names(self):
        for kind, raw, want in [
            ("phones", "Смартфон Apple iPhone 17 Pro Max 256 GB Cosmic Orange", "Apple iPhone 17 Pro Max 256GB"),
            ("phones", "Смартфон Samsung Galaxy Z Flip 7 Black 12/256", "Samsung Galaxy Z Flip 7 12/256GB"),
            ("phones", "Смартфон Xiaomi MIX 12GB+512GB Flip Purple", "Xiaomi MIX Flip 12/512GB"),
            ("phones", "Смартфон Realme C85 4G, 6 ГБ/128 ГБ, Blue", "Realme C85 4G 6/128GB"),
            ("phones", "Смартфон VIVO Y31D (8/256) Grey", "Vivo Y31D 8/256GB"),
            ("tablets", "Планшет Samsung Galaxy Tab S11 Ultra 5G Silver 12GB / 256GB (SM-X936B)",
             "Samsung Galaxy Tab S11 Ultra 5G 12/256GB"),
            ("tablets", "Планшет Apple iPad Pro 13” M5 2TB Wi-Fi Space Black", "Apple iPad Pro 13 M5 Wi-Fi 2048GB"),
            ("laptops", "Ноутбук ACER A325-42 R7-7730U/16GB RAM/512GB SSD/15.6 FHD/D", "Acer A325-42 R7-7730U 16/512GB"),
            ("laptops", "Ноутбук ASUS TUF Gaming Intel Core i5-12500H/16GB /512GB/ 15.6 FHD/4GB GeForce RTX3050",
             "Asus TUF Gaming Intel Core i5-12500H RTX 3050 16/512GB"),
            ("laptops", "Ноутбук MSI Cyborg 15A12V I7-12650H 8GB RAM 512GB SSD RTX 4060 8Gb 15.6 Fhd",
             "MSI Cyborg 15A12V I7-12650H RTX 4060 8/512GB"),
            ("laptops", "Ноутбук Apple MacBook Air 13 M2/16/512GB Midnight (2022)", "Apple MacBook Air 13 M2 16/512GB"),
            ("phones", "Смартфон XIAOMI REDMI NOTE 14 PRO + 5G (8/256) Lavender Purple", "Xiaomi REDMI NOTE 14 PRO+ 5G 8/256GB"),
            ("laptops", "Ноутбук Lenovo Legion Pro7 U9-275HX/32GB/1TB/RTX5070Ti", "Lenovo Legion Pro7 U9-275HX RTX 5070 Ti 32/1024GB"),
            ("laptops", "Ноутбук HP 250R G10 (Intel Core 5-120U/ DDR4 8GB/ SSD 512GB) Silver", "HP 250R G10 Intel Core 5-120U 8/512GB"),
            ("laptops", "Ноутбук HP Omen MAX 16-ah0028ci (4L4) (Intel Core Ultra 9-275HX/ DDR5 32GB/ SSD 1TB/ 8GB RTX5060) Black",
             "HP Omen MAX 16-ah0028ci (4L4) Intel Core Ultra 9-275HX RTX 5060 32/1024GB"),
            ("laptops", "Ноутбук ASUS ROG Strix G18 Eclipse Gray (G814PM-S9027 / 90NR0L28)", "Asus ROG Strix G18 (G814PM-S9027 / 90NR0L28)"),
            ("tablets", "Планшет Apple iPad 11 (A16) Wi-Fi 128GB Blue", "Apple iPad 11 (A16) Wi-Fi 128GB"),
            ("laptops", "Игровой ноутбук HP Victus 15-FA2246NW i5-13420H/12GB RAM/512GB SSD/RTX 3050 6GB/15.6 144Hz Mica Silver",
             "HP Victus 15-FA2246NW i5-13420H RTX 3050 12/512GB"),
            ("laptops", "Lenovo Legion 5 16IAH7H (Intel Core i7-12700H/ DDR5 16GB/ SSD 1TB / 16” WQXGA IPS 165Hz/ 6GB GF RTX3060",
             "Lenovo Legion 5 16IAH7H Intel Core i7-12700H RTX 3060 16/1024GB"),
        ]:
            with self.subTest(raw):
                self.assertEqual(collect.full_name(*collect.split_name(raw, kind)), want)

    def test_rejects(self):
        for raw in (row("Чехол для Samsung Galaxy S25"), row("Смартфон Samsung S25 8/256 б/у"),
                    row("Смартфон Samsung Galaxy S25 8/256", price=None),
                    row("Смартфон Samsung Galaxy S25 8/256") | {"offers": None},
                    row("Смартфон Samsung Galaxy A57 256 GB Gray"),
                    row("Смартфон Samsung S25 8/256") | {"url": "https://example.com/x"}):
            self.assertIsNone(collect.make_item(raw, "phones")[0], raw)
        sold = row("Смартфон Samsung S25 8/256", availability="https://schema.org/OutOfStock")
        self.assertFalse(collect.make_item(sold, "phones")[0]["available"])

    def test_known_memory_is_reused(self):
        item, _ = collect.make_item(row("Смартфон Samsung Galaxy A57 256 GB Gray"), "phones", known=(8, 256))
        self.assertEqual(item["name"], "Samsung Galaxy A57 8/256GB")

    def test_empty_pages_are_retried(self):
        def page(*skus):
            ld = {"@graph": [{"@type": "ItemList", "numberOfItems": 30, "itemListElement": [
                {"item": {"sku": s}} for s in skus]}]} if skus else {}
            return f'<script type="application/ld+json">{json.dumps(ld)}</script>'

        class Fake:
            answers = [page(*range(24)), page(), page(*range(24, 30))]

            def get(self, path):
                return self.answers.pop(0)

        raw = {}
        with mock.patch.object(collect, "RETRY_WAIT", 0):
            self.assertEqual(collect.read_section(Fake(), "x", raw)[:2], (30, 30))
        self.assertEqual(len(raw), 30)

    def test_catalog_kinds(self):
        for name, kind, want in [
            ("Холодильник LG GC-B459FNPW", "fridge", True), ("Панель для холодильника LG", "fridge", False),
            ("Установка кондиционер 9-12-18", "ac", False), ("Кондиционер Artel ART-12", "ac", True),
            ("Сварочный аппарат Ресанта САИ-190", "hob", False), ("Газовая варочная панель Bosch PCP6", "hob", True),
            ("Клавиатура и мышь Logitech MK220", "mouse", False), ("Беспроводная мышь Logitech M185", "mouse", True),
            ("Фен технический Bosch GHG 20", "hairdryer", False), ("Ремешок для Apple Watch", "watch", False),
            ("Набор Panasonic: электрический термопот + погружной блендер", "blender", False),
            ("Набор шуруповерт и угловая шлифовальная машина INGCO", "grinder", False),
        ]:
            with self.subTest(name):
                self.assertEqual(catalog.is_kind(name, kind), want)

    def test_catalog_build(self):
        fridge = row("Холодильник LG  GC-B459FNPW", availability="https://schema.org/OutOfStock") | {
            "brand": {"name": "LG"}}
        items, problems = catalog.build("fridge", {
            "x/holodilniki-62": (1, {"28520": fridge}), "x/pylesosy-71": (9, {})})
        self.assertEqual((items[0]["name"], items[0]["brand"], items[0]["available"], problems),
                         ("Холодильник LG GC-B459FNPW", "LG", False, []))
        self.assertTrue(catalog.build("fridge", {"x/holodilniki-62": (30, {"28520": fridge})})[1])

    def test_catalog_retries_only_missing_pages(self):
        def page(count, *skus):
            ld = {"@graph": [{"@type": "ItemList", "numberOfItems": count, "itemListElement": [
                {"item": {"sku": s}} for s in skus]}]}
            return f'<script type="application/ld+json">{json.dumps(ld)}</script>'

        asked = []

        class Fake:
            def get(self, path):
                asked.append(path)
                if "empty" in path or asked.count(path) == 1 and "page=2" in path:
                    return ""
                return page(30, *range(24, 30)) if "page=2" in path else page(30, *range(24))

        with mock.patch.object(collect, "RETRY_WAIT", 0):
            got = catalog.read_all(Fake(), ["a", "empty"])
        self.assertEqual((got["a"][0], len(got["a"][1]), got["empty"]), (30, 30, (0, {})))
        self.assertEqual(asked.count("/products/category/a"), 1)
        self.assertEqual(asked.count("/products/category/empty"), catalog.EMPTY_ROUNDS)

    def test_stock(self):
        def item(sku, available):
            return {"id": sku, "url": f"{collect.SITE}/products/view/x-{sku}", "available": available}

        class Fake:
            blocked = False

            def get(self, path):
                sku = path.rpartition("-")[2]
                if sku == "3" and self.blocked:
                    raise collect.Blocked("429")
                text = json.dumps(f'{{"available_count":{sku}}}' if sku != "3" else "")[1:-1]
                return f'<script>self.__next_f.push([1,"{text}"])</script>'

        with tempfile.TemporaryDirectory() as tmp, mock.patch("time.sleep"), mock.patch("builtins.print"):
            path = pathlib.Path(tmp, "tv.json")
            for Fake.blocked in (False, True):
                # остаток 0, остаток 5, остаток неизвестен: прежнее значение
                collect.save(path, [item("0", True), item("5", False), item("3", False)])
                self.assertFalse(catalog.mark_stock(Fake(), path.parent))
                self.assertEqual([x["available"] for x in json.loads(path.read_text("utf-8"))["items"]],
                                 [False, True, False])
            fresh = collect.keep_sold_out(path, [item("0", True), item("5", True), item("9", True)])
            self.assertEqual([x["available"] for x in fresh], [False, True, True])

    def test_price_typo(self):
        self.assertIsNotNone(collect.refusal(row("Мясорубка") | {"sku": 10688, "offers": {
            "price": 129000, "priceCurrency": "UZS"}}))
        self.assertIsNone(collect.refusal(row("Мясорубка") | {"sku": 10688, "offers": {
            "price": 2209000, "priceCurrency": "UZS"}}))

    def test_robots(self):
        rules = collect.robots_rules("User-agent: *\nAllow: /_next/\nDisallow: /basket\nDisallow: /*?*&*&*\n"
                                     "User-agent: BadBot\nDisallow: /\n")
        self.assertTrue(collect.allowed(rules, collect.SITE + "/products/category/a?page=2"))
        self.assertFalse(collect.allowed(rules, collect.SITE + "/products?a=1&b=2&c=3"))
        self.assertFalse(collect.allowed(rules, collect.SITE + "/basket"))


if __name__ == "__main__":
    unittest.main()
