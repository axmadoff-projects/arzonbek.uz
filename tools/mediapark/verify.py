"""Сверка случайных товаров из JSON со страницами товаров: python verify.py [папка_с_json] [сколько на файл]"""
import json
import pathlib
import random
import sys

import collect

sys.stdout.reconfigure(encoding="utf-8")
folder = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else pathlib.Path(__file__).parent)
count = int(sys.argv[2]) if len(sys.argv) > 2 else 10
client, bad = collect.Client(), 0
for kind in collect.GROUPS:
    path = folder / f"{kind}.json"
    if not path.exists():
        print(kind, "нет файла")
        continue
    items = json.loads(path.read_text("utf-8"))["items"]
    sample = random.sample(items, min(count, len(items)))
    sample += [x for x in items if x["id"] in ("32411", "32417", "28520") and x not in sample]
    for x in sample:
        html = client.get(x["url"].removeprefix(collect.SITE))
        offer = next((n["offers"] for n in collect.json_ld(html) if n.get("@type") == "Product" and n.get("offers")), {})
        stock = offer.get("availability", "").endswith("/InStock")
        # В списках сайт отбрасывает сотни сумов: 2270520 -> 2270000.
        same = 0 <= (offer.get("price") or -1) - x["price"] < 1000 and stock == x["available"]
        bad += not same
        print("OK " if same else "НЕТ", x["id"], x["name"], x["price"], "| на странице:", offer.get("price"), stock,
              collect.page_memory(html, "Оперативная память"), collect.page_memory(html, "Встроенная память"), flush=True)
print("расхождений:", bad)
