#!/usr/bin/env python3
"""Новые ноутбуки uzum.uz от проверенных продавцов -> laptops.json. Запуск: python uzum_laptops.py

Работа с API и общие правила берутся из uzum_smartphones.py (должен лежать рядом).
"""
import collections
import datetime
import json
import os
import re
import statistics
import sys

from uzum_smartphones import (CHEAP, MIN_RATING, MIN_REVIEWS, TASHKENT, Client, _only, _values,
                              best_per_seller, is_used, save)

CATEGORY = "15718"  # Ноутбуки (включая MacBook); сумки и аксессуары лежат в других категориях

BRANDS = {w.lower(): w for w in (
    "HP Lenovo ASUS Acer Dell Apple MSI Huawei Honor Microsoft CHUWI ASIJ Behpex KEETAB Ningmei BIKON ZETT "
    "BOYVACHCHA iTech Xiaomi Alienware Adreamer Samsung LG Gigabyte Thunderobot Infinix Tecno Maibenben IPASON ADELL Helper Evolve").split()}
REFURB = re.compile(r"refurbished|renewed|open[\s\-]*box|восстановленн\w+\s+(?:ноутбук|устройств|техник)", re.I)
RAMS = (2, 4, 6, 8, 12, 16, 18, 24, 32, 36, 48, 64, 96, 128)
STORAGES = (32, 64, 128, 256, 512, 1024, 2048, 4096)

CPUS = (  # (шаблон, как писать)
    (r"core\W{0,3}ultra\W{0,3}([3579x])\W{0,4}(\d{3}[a-z]{0,2})\b", "Core Ultra {0} {1}"),
    (r"\bultra\W{0,2}([3579])\W{1,3}(\d{3}[a-z]{0,2})\b", "Core Ultra {0} {1}"),
    (r"\bi([3579])[\s\-]{0,3}(\d{4,5}[a-z\d]{0,3}|n\d{3})\b", "Core i{0}-{1}"),
    (r"\bi([3579])[\s\-]{1,3}(\d{3}[uh])\b", "Core {0} {1}"),
    (r"\bcore\W{0,3}([3579])[\s\-]{1,3}(?:processor\s)?(\d{3}[a-z]{0,2})\b", "Core {0} {1}"),
    (r"\bryzen\W{0,2}ai\W{0,2}([3579])(?:\W{1,2}(?:hx\W)?(\d{3}))?\b", "Ryzen AI {0} {1}"),
    (r"\b(?:ryzen|r)[\s\-]{0,2}([3579])(?:\W{1,3}pro)?[\s\-]{1,3}(\d{4}[a-z]{0,2}|\d{2,3})\b", "Ryzen {0} {1}"),
    (r"\bathlon\W{0,3}(silver|gold)?\W{0,2}(\d{4}[a-z])", "Athlon {0} {1}"),
    (r"\b(celeron|pentium)\b[^,/|]{0,12}?\b([nj]\d{4}|\d{4}[uy])\b", "{0} {1}"),
    (r"\b()(n95|n100|n150|n200|n305|n350|n355|n4000|n4020|n4500|n5095|n5100|n5105|n6000)\b", "{1}"),
    (r"\bsnapdragon\W{0,2}(x\d?)\W{0,2}(elite|plus)?", "Snapdragon {0} {1}"),
    (r"\bcore\W{0,3}i([3579])()\b", "Core i{0}"),
    (r"\bryzen\W{0,2}([3579])()\b", "Ryzen {0}"),
)
GPU = re.compile(r"(?:rtx|gtx|radeon|geforce|\barc\b|\bmx)[\s™®\-]*(?:rtx\s*)?[a-z]{0,2}\d{3,4}[a-z]?(?:\s*ti)?"
                 r"(?:[\s\-/,(]*\d{1,2}\s*(?:gb|гб))?", re.I)
# на этом слове название модели заканчивается
STOP = re.compile(r"(?i)^(intel|amd|core|ryzen|r[3579]|i[3579]([\-\d].*)?|ultra\d?|athlon|celeron|pentium|atom|snapdragon|n\d{2,4}|"
                  r"ram|ssd|ddr\d?\w*|lpddr\w*|windows|win\d*|w1[01]|dos|oled|ips|fhd|wuxga|wqxga|hd|uhd|2k|3k|2\.5k|4k|touch\w*|"
                  r"rtx|gtx|geforce|radeon|\d{1,4}(gb|tb|гб|тб|hz|гц)|umb|silver|gray|grey|black|white|blue|pink|luna|quiet|"
                  r"cosmic|arctic|platinum|natural|for|with|laptop-\w+)$")


def cpu(text):
    text = re.sub(r"[®™]|\((?:r|tm)\)", " ", text.lower())
    for pattern, shape in CPUS:
        found = re.search(pattern, text)
        if found:
            parts = [(g or "").upper() if re.search(r"\d", g or "") else (g or "").capitalize() for g in found.groups()]
            return " ".join(shape.format(*parts).split())
    return None


def _size(number, unit):
    return int(number) * 1024 if unit and unit.lower() in ("tb", "тб") else int(number)


def memory(text):
    """(множество ОЗУ, множество накопителя) из названия или значения варианта, ГБ."""
    text = GPU.sub(" ", text)
    text = re.sub(r"(?i)\b(?:tf|microsd|sd[- ]карт\w*)\s*(?:до\s*)?\d+\s*(?:gb|гб|tb|тб)", " ", text)
    rams, storages = set(), set()
    unit = r"(?:gb|гб|g\b|г\b)"

    def pair(match):
        ram, storage = int(match[1]), _size(match[2], match[3])
        if ram in RAMS and storage in STORAGES and storage > ram:
            rams.add(ram)
            storages.add(storage)
            return " "
        return match[0]

    text = re.sub(rf"(?i)(?<![\d.\-])(\d{{1,2}})\s*{unit}?\s*(?:ram|озу)?\s*(?:l?p?ddr\w*)?\s*[/+|,]\s*(?:ssd\W{{0,3}})?"
                  rf"(\d{{3,4}}|[124](?=\s*(?:tb|тб)))(?:\s*(tb|тб)|\s*{unit})?(?![\d.])", pair, text)
    for number, size_unit in re.findall(r"(?i)(?<![\d.])(\d{1,4})\s*(gb|гб|tb|тб)", text):
        value = _size(number, size_unit)
        if value in RAMS and value < 128:
            rams.add(value)
        elif value in STORAGES and value >= 128:
            storages.add(value)
    # "SSD 512" без единицы; "256/512 ГБ"
    for a, b in re.findall(r"(?i)\bssd\W{0,3}(128|256|512)\b|(?<![\d.])(128|256|512)\s*(?:ssd\b|(?=/\s*(?:256|512)\s*(?:gb|гб)))", text):
        storages.add(int(a or b))
    return rams, storages


def model(title, brand):
    """Название модели после бренда (или после серии); None, если его нет."""
    text = re.sub(r"[®™]", " ", title)
    text = re.sub(r"(?i)\b(ideapad)(?=\d)", r"\1 ", text)
    text = re.sub(r"(?i)-(?=(?:amd|intel)\b)|\\", " / ", text)
    start = re.search(rf"(?i)\b{brand}\b", text)
    if not start:
        return None
    parts = []
    for word in re.findall(r"[^\s,/|()\[\]\"″”“]+|[,/|()\[\]]", text[start.end():]):
        if re.fullmatch(r"[,/|()\[\]]", word) or re.search(r"[а-яё]", word, re.I) or STOP.match(word):
            if parts:
                break
            if re.search(r"[а-яё]", word, re.I) or re.match(r"(?i)intel|amd", word):
                continue
            break
        if re.fullmatch(r"1[1-8][.,]\d|\d{1,2}[.,]\d+.*", word) or word.lower() == brand.lower():
            break
        parts.append(word.strip(".-:"))
        if len(parts) == 6:
            break
    parts = [p for p in parts if p]
    while parts and parts[-1].lower() in ("gaming", "ai", "-"):
        parts.pop()
    names = {w.lower(): w for w in ("IdeaPad OmniBook VivoBook Vivobook ZenBook Zenbook ThinkPad ThinkBook ExpertBook EliteBook "
             "ProBook Victus OMEN Pavilion Aspire Nitro Predator Extensa Swift Spin Inspiron Latitude Vostro XPS LOQ Legion "
             "Yoga MacBook Slim Flip Go Lite Pro Air Neo Laptop Gaming Helios Vero ROG TUF Strix").split()}
    names["vivobook"], names["zenbook"] = "Vivobook", "Zenbook"
    return " ".join(names.get(p.lower(), p.upper() if re.search(r"\d", p) and len(p) > 3 else p) for p in parts) or None


def apple_model(title, values):
    if re.search(r"(?i)pro\s*/\s*max|1[3-6][\"″”']*\s*/\s*1[3-6]", title):
        return None  # на одной странице несколько моделей
    kind = re.search(r"(?i)macbook\s*(air|pro|neo)", title)
    if not kind:
        return None
    kind = kind[1].capitalize()
    size = re.search(r"(?<![\d./])(13|14|15|16)(?![\d/]|\s*(?:gb|гб))", title)
    pattern = r"(?i)\b(M[1-6])\b(?:\s*(Pro|Max)\b)?|\b(A18 Pro)\b"
    chip = re.search(pattern, " ".join(values))  # чип выбранного варианта важнее названия
    if not chip:
        if len({c.upper() for c in re.findall(r"(?i)\bM[1-6]\b", title)}) > 1:
            return None  # "M1, M2, M3": какой чип в варианте, неизвестно
        chip = re.search(pattern, title)
    if kind == "Neo":
        return "MacBook Neo 13 A18 Pro"
    if not chip:
        return None
    chip = chip[3] or " ".join(filter(None, (chip[1].upper(), chip[2] and chip[2].capitalize())))
    return " ".join(filter(None, ("MacBook", kind, size and size[1], chip)))


def apple_makes(name, ram, storage):
    """False — такой памяти Apple не выпускает; True — выпускает (MacBook Pro проверяется только по ОЗУ)."""
    if "Neo" in name:
        return ram == 8 and storage in (256, 512)
    chip = re.search(r"M\d", name)[0]
    if "MacBook Air" in name:
        rams = {"M1": (8, 16), "M2": (8, 16, 24), "M3": (8, 16, 24)}.get(chip, (16, 24, 32))
        low = 512 if chip == "M5" else 256
        return ram in rams and low <= storage <= (4096 if chip == "M5" else 2048)
    if name.endswith(" Max"):
        return ram in (32, 36, 48, 64, 96, 128) and storage >= 512
    if name.endswith(" Pro") and re.search(r"M\d Pro$", name):
        return ram in (16, 18, 24, 36, 48, 64) and storage >= 512
    return ram in (8, 16, 24, 32) and storage >= 256


def parse_sku(product, sku):
    """Запись одного варианта или строка с причиной пропуска."""
    title = " ".join(product["title"].split())
    if product.get("isBlockedOrArchived"):
        return "снят с продажи, страницы нет"
    page_text = re.sub(r"<[^>]+>", " ", f"{product.get('attributes') or ''} {product.get('description') or ''}")
    if is_used(product) or REFURB.search(f"{title} {page_text}"):
        return "б/у или восстановленный"
    price = (sku["priceBlock"] or {}).get("sellPrice")
    if not price or not price["amount"]:
        return "нет цены"
    values = _values(sku)
    joined = " ; ".join(values)

    found = re.findall(r"[A-Za-z]+", title)
    brand = next((BRANDS[w.lower()] for w in found if w.lower() in BRANDS), None)
    if not brand and re.search(r"(?i)\bmacbook\b", title):
        brand = "Apple"
    if not brand:
        return "бренд в названии не указан"

    sku_ram, sku_storage = memory(joined)
    title_ram, title_storage = memory(title)
    ram = _only(sku_ram) if sku_ram else _only(title_ram)
    storage = _only(sku_storage) if sku_storage else _only(title_storage)
    if not ram or not storage:
        return "память не определена однозначно"

    # в названии одна конфигурация, а выбрать на странице можно только другую
    if len({" ".join(_values(other)) for other in product["skuList"]}) == 1 and (
            (title_storage and storage not in title_storage) or (title_ram and ram not in title_ram)):
        return "память в названии не совпадает с вариантом"
    if brand != "Apple" and not cpu(joined) and re.search(r"(?i)\bi[3579](?:[\s\-]*\d{3,5}\w*)?\s*/\s*i[3579]|\bi[3579]\s*/\s*[3579]\b", title):
        return "модель не распознана"  # "Core i7/i5/i3": какой процессор в варианте, неизвестно

    if brand == "Apple":
        name = apple_model(title, values)
        if not name:
            return "модель не распознана"
        if not apple_makes(name, ram, storage):
            return "такой памяти производитель не выпускает"
        name = f"Apple {name}"
    else:
        series = model(title, brand)
        processor = cpu(joined) or cpu(title)
        # без кода модели и без процессора ноутбуки не отличить друг от друга
        if not series or not (processor or re.search(r"\d{3}|\d[A-Z]{2}", series)):
            return "модель не распознана"
        name = " ".join(filter(None, (brand, series, processor)))

    shop = product.get("shop")
    if not shop:
        return "продавец не указан"
    photos = sku.get("photos") or product.get("photos") or []
    if not photos:
        return "нет фото"
    item = {
        "id": str(sku["id"]),
        "name": f"{name} {ram}/{storage}GB",
        "full_name": product["title"],
        "brand": brand,
        "url": f"https://uzum.uz/ru/product/{product['id']}?skuId={sku['id']}",
        "price": int(price["amount"]),
        "available": (sku["availableAmount"] or 0) > 0,
        "condition": "new",
        "seller": {"name": shop["title"], "rating": shop["rating"], "reviews": shop["feedbackQuantity"],
                   "official": bool(shop["official"])},
        "seller_id": shop["id"],
        "ram_gb": ram,
        "storage_gb": storage,
        "image": photos[0]["link"]["high"],
    }
    card = (sku["priceBlock"].get("finalPrice") or {}).get("amount")
    if card and card < price["amount"]:
        item["price_with_card"] = int(card)
    return item


def select(items):
    """Слабые продавцы и подозрительно дешёвые предложения: (записи, пропущенные)."""
    kept, skipped = [], []

    def drop(item, reason):
        skipped.append({"reason": reason, "title": item["full_name"], "url": item["url"]})

    for item in items:
        if item["seller"]["rating"] < MIN_RATING or item["seller"]["reviews"] < MIN_REVIEWS:
            drop(item, "рейтинг продавца ниже 4,5 или меньше 20 отзывов")
        else:
            kept.append(item)
    prices = collections.defaultdict(list)
    for item in kept:
        prices[item["name"].lower()].append(item["price"])
    result = []
    for item in kept:
        same = prices[item["name"].lower()]
        if item["price"] < CHEAP * statistics.median_low(same):
            drop(item, "цена на 30% и более ниже средней по модели")
        else:
            result.append(item)
    return result, skipped


def parse_product(product):
    items, skipped = [], []
    for sku in product["skuList"]:
        item = parse_sku(product, sku)
        if isinstance(item, str):
            skipped.append({"reason": item, "title": product["title"],
                            "url": f"https://uzum.uz/ru/product/{product['id']}?skuId={sku['id']}"})
        else:
            items.append(item)
    return items, skipped  # цвета объединяет best_per_seller


def main():
    folder = os.path.dirname(os.path.abspath(__file__))
    client = Client()
    collected_at = datetime.datetime.now(TASHKENT).isoformat(timespec="seconds")
    ids = client.category_products(CATEGORY)[0]
    print(f"товаров: {len(ids)}", flush=True)
    items, skipped, gone = [], [], 0
    for number, product_id in enumerate(sorted(ids), 1):
        product = client.product(product_id)
        if not product:
            gone += 1
        else:
            new, why = parse_product(product)
            items += new
            skipped += why
        if number % 100 == 0:
            print(f"{number}/{len(ids)}", flush=True)
    if gone > len(ids) * 0.01:
        raise RuntimeError(f"не открылись {gone} страниц из {len(ids)}, файл не перезаписан")
    items, rejected = select(items)
    skipped += rejected
    items = best_per_seller(items)
    save(items, os.path.join(folder, "laptops.json"), collected_at)
    with open(os.path.join(folder, "skipped_laptops.json"), "w", encoding="utf-8") as out:
        json.dump(skipped, out, ensure_ascii=False, indent=1)
    print(f"записей: {len(items)}, в наличии: {sum(i['available'] for i in items)}")
    print(f"пропущено вариантов: {dict(collections.Counter(s['reason'] for s in skipped))}; страниц исчезло: {gone}")


if __name__ == "__main__":
    try:
        main()
    except RuntimeError as error:
        sys.exit(f"ОШИБКА: {error}")
