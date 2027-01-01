#!/usr/bin/env python3
"""Остальные разделы uzum.uz. Запуск: python uzum_sections.py tablets

API и общие правила берутся из uzum_smartphones.py (должен лежать рядом).
"""
import collections
import datetime
import json
import os
import re
import statistics
import sys

from uzum_smartphones import (CHEAP, MIN_RATING, MIN_REVIEWS, TASHKENT, USED, Client, _only, _values,
                              best_per_seller, is_used, memory, save)

NOT_NEW = re.compile(r"refurbished|renewed|open[\s\-]*box|восстановленн\w+\s+(?:устройств|техник)|уцен[её]н", re.I)
NO_NAME = ("отсутствует бренд", "no brand", "нет бренда", "без бренда", "")


def find_brand(text, brands):
    """Первый известный производитель в названии."""
    found = [(m.start(), name) for name in brands
             for m in [re.search(rf"(?i)(?<![a-zа-я]){re.escape(name)}(?![a-zа-я])", text)] if m]
    return min(found)[1] if found else None


# ---------- планшеты ----------

TABLET_BRANDS = ("Apple", "iPad", "Samsung", "Xiaomi", "Redmi", "Poco", "Honor", "Huawei", "Lenovo", "OPPO", "OnePlus",
                 "realme", "Infinix", "Tecno", "Blackview", "Oscal", "AGM", "Motorola", "CHUWI", "Teclast", "Doogee",
                 "Black Shark", "LUNNEN", "Nokia", "TCL", "Alcatel", "Google", "Amazon", "Ulefone", "Umidigi", "HOTWAV",
                 "Oukitel", "Itel", "Vivo", "iQOO", "ZTE", "Nubia", "Acer", "ASUS", "Microsoft", "HTC", "BQ")
IPAD_STORAGE = {"iPad 9": (64, 256), "iPad 10": (64, 256), "iPad 11": (128, 256, 512), "iPad mini 6": (64, 256),
                "iPad mini 7": (128, 256, 512), "iPad Air": (128, 256, 512, 1024), "iPad Pro": (256, 512, 1024, 2048)}
TAB_STOP = re.compile(r"(?i)^(android\w*|snapdragon|helio|unisoc|mediatek|dimensity|ips|amoled|oled|lcd|tft|wifi|wi|lte|4g|5g|"
                      r"sim|esim|gb|ram|rom|fhd\+?|qhd|2k|2\.5k|3k|3\.2k|4k|hz|mah|mp|global|version|with|hyperos|"
                      r"\d{1,2}[.,]\d+.*|\d+(gb|гб|tb|g|hz|mah|mp)|\d+[/+]\d+.*|\d{4,}|20\d\d)$")


def apple_tablet(text):
    text = re.sub(r"[()\"″”]", " ", text)
    chip = re.search(r"(?i)\b(M[1-5]|A1[6-8](?:\s*Pro)?)\b", text)
    chip = chip[1].upper().replace("PRO", "Pro") if chip else None
    size = re.search(r"(?<![\d./])(8[.,]3|10[.,]9|11|12[.,]9|13)(?![\d/]|\s*(?:gb|гб))", text)
    size = size[1].replace(",", ".") if size else None
    kind = re.search(r"(?i)\bipad\s*(pro|air|mini)\b", text)
    if kind:
        kind = kind[1].lower()
        if kind == "mini":
            number = re.search(r"(?i)mini\s*\(?\s*([67])\b", text)
            number = number[1] if number else {"A17 Pro": "7", "A17": "7"}.get(chip)
            return number and f"iPad mini {number}"
        if not chip:
            return None
        return " ".join(filter(None, ("iPad", kind.capitalize(), size, chip)))
    number = re.search(r"(?i)\bipad\s*(9|10|11)(?![\d.,])", text)
    number = number[1] if number else {"A16": "11"}.get(chip)
    return number and f"iPad {number}"


def generic_tablet(title, brand):
    """Слова после бренда до первой характеристики."""
    text = re.sub(r"(?i)(?<=\d)(?=(?:fe|pro|plus|ultra|lite)\b)", " ", re.sub(r"[®™]", " ", title))
    start = re.search(rf"(?i)(?<![a-z]){brand}(?![a-z])", text)
    parts = []
    for word in re.findall(r"[^\s,|()\[\]\"″”“'’]+|[,|()\[\]\"″”“]", text[start.end():] if start else ""):
        if re.fullmatch(r"[,|()\[\]\"″”“]", word) or re.search(r"[а-яё]", word, re.I) or TAB_STOP.match(word.strip(".:-")):
            if parts:
                if word.lower() in ("4g", "5g", "lte", "wifi", "wi"):
                    continue
                break
            if re.search(r"[а-яё]", word, re.I):
                continue
            break
        word = word.strip(".:-")
        # "Pad 7 11" — второе число подряд это диагональ
        if parts and re.fullmatch(r"\d{1,2}", word) and re.search(r"\d", parts[-1]):
            break
        if word and word.lower() != brand.lower():
            parts.append(word)
        if len(parts) == 6:
            break
    name = " ".join(parts)
    if not re.search(r"(?i)pad|tab", name):
        return None
    if re.fullmatch(r"(?i)(galaxy )?(tab|pad|moto tab)", name):
        return None
    known = {w.lower(): w for w in "Galaxy Tab Pad SE FE Pro Plus Ultra Lite Max Mini MatePad Moto Kids Xiaoxin Redmi Poco Air".split()}
    name = re.sub(r"(?<=\d)\+", " Plus", name)
    return " ".join(known.get(p.lower(), p[0].upper() + p[1:]) for p in name.split())


def tablet(product, sku, values):
    title = " ".join(product["title"].split())
    joined = " ; ".join(values)
    brand = find_brand(title, TABLET_BRANDS)
    if not brand:
        return "бренд не из списка известных производителей"
    rams, storages, _ = memory(joined)
    title_rams, title_storages, pairs = memory(title)
    storage = _only(storages) if storages else _only(title_storages)
    if not storage:
        return "память не определена однозначно"
    ram = None
    if brand in ("Apple", "iPad"):
        brand = "Apple"
        model = apple_tablet(f"{title} {joined}" if re.search(r"(?i)\bM[1-5]\b|\bA1\d", joined) else title)
        if not model:
            return "модель не распознана"
        family = next((k for k in IPAD_STORAGE if model.startswith(k)), None)
        if family and storage not in IPAD_STORAGE[family]:
            return "такой памяти производитель не выпускает"
    else:
        matching = {r for r, s in pairs if s == storage}
        ram = _only(rams) if rams else _only(matching or title_rams)
        if not ram:
            return "память не определена однозначно"
        if brand in ("Redmi", "Poco"):
            model = generic_tablet(title, brand)
            model = model and f"{brand} {model}"
            brand = "Xiaomi" if brand == "Redmi" else brand
        else:
            model = generic_tablet(title, brand)
        if not model:
            return "модель не распознана"
        if model.startswith("Redmi Pad") and re.search(r"(?<!\d)(8[.,]7|9[.,]7)", f"{title} {joined}"):
            model += " " + re.search(r"(?<!\d)(8[.,]7|9[.,]7)", f"{title} {joined}")[1].replace(",", ".")
    # связь: сначала из варианта, потом из названия; если названы оба вида, не пишем
    link = None
    for text in (joined, title):
        cellular = re.search(r"(?i)\b(lte|[45]g|sim|сим)|\dсим", text) and not re.search(r"(?i)no[\s\-]*sim|без\s*(?:sim|сим)", text)
        wifi = re.search(r"(?i)wi[\s\-]?fi|no[\s\-]*sim|без\s*(?:sim|сим)", text)
        if cellular or wifi:
            link = "LTE" if cellular else "Wi-Fi"
            break
    size = f"{ram}/{storage}GB" if ram else f"{storage}GB"
    brand_name = model if model.startswith(("Redmi", "Poco")) and brand in ("Xiaomi", "Poco") else f"{brand} {model}"
    if brand_name.startswith("Redmi"):
        brand_name = "Xiaomi " + brand_name
    name = " ".join(filter(None, (brand_name, size, link)))
    extra = {"storage_gb": storage}
    if ram:
        extra["ram_gb"] = ram
    return brand, name, extra


def tablet_unconfirmed(items):
    """Не Apple: конфигурацию должны продавать хотя бы два продавца (как у смартфонов)."""
    def key(i):
        return (re.sub(r" (LTE|Wi-Fi)$", "", i["name"]).lower())
    sellers = collections.defaultdict(set)
    for item in items:
        sellers[key(item)].add(item["seller_id"])
    return {i["id"] for i in items if i["brand"] != "Apple" and len(sellers[key(i)]) < 2}


# ---------- бытовая техника и телевизоры ----------

APPLIANCE_BRANDS = ("LG", "Samsung", "Hofmann", "Premier", "AIWA", "Loretto", "Ziffler", "Hisense", "Avalon", "Immer",
                    "Artel", "Atlant", "Goodwell", "TCL", "Shivaki", "7Tech", "Vesta", "Bosch", "Haier", "Midea", "Beko",
                    "Indesit", "Candy", "Electrolux", "Vestel", "Toshiba", "Sharp", "Royal", "Roison", "Moonx", "Yasin",
                    "Bench", "Intimidea", "Xiaomi", "Mijia", "Sony", "Sokany", "Karcher", "Polaris", "Dreame", "BQ",
                    "Tefal", "Sonifer", "Arshia", "Dyson", "UAKEEN", "Magna", "AENO", "Ferre", "SEBO", "Thomas",
                    "Philips", "Redmond", "Vitek", "Deerma", "Roborock", "Ecovacs", "Black+Decker", "Makita",
                    "Gree", "Chigo", "AUX", "Welkin", "Ardesto", "Sanyo", "Panasonic", "Hitachi", "Daikin", "Gorenje")
LOOKALIKE = str.maketrans("АВЕКМНОРСТХаеорсх", "ABEKMHOPCTXaeopcx")
# это не код модели, а характеристика
SPEC = re.compile(r"(?i)^(\d+([.,]\d+)?[\-]?(кг|kg|л|l|вт|w|квт|kw|об|rpm|гц|hz|btu|бту|v|в|мл|ml|дюйм\w*|inch|k|к|мм|см|cm|м2|м²|"
                  r"gb|гб|tb|тб|мин|min|па|pa|kpa|кпа|мач|mah|дб|db|р|ти)|[248]k|(full)?hd\d*|1080p|2160p|720p|"
                  r"r\d{2,3}a?|dvb\-?[tsc]2?|[tsc]2|wi\-?fi\d?|ip\d\d|a\++|\d+в\d+|\d+in\d+|\d+х\d+|\d+x\d+|android\d+|"
                  r"h1[0-9]|hdr\d*\+?|(abstract|nature|natura|water|warter|city)\d+|usb\d*|hdmi\d*|3d|4g|5g|\d+(st|nd|rd|th))$")


def model_codes(title):
    """Коды моделей из названия: в них есть и буквы, и цифры ("SK-3378", "VCB 0316", "F4V5VG2S")."""
    words = re.findall(r"[^\s,;|()\[\]\"″”“«»]+", title)
    codes, skip = [], False
    for index, word in enumerate(words):
        if skip:
            skip = False
            continue
        word = word.strip(".:*-–/\\")
        if re.search(r"[A-Za-z0-9]", word):
            word = word.translate(LOOKALIKE)
        following = words[index + 1].strip(".:").translate(LOOKALIKE) if index + 1 < len(words) else ""
        # "VCB 0316", "HD 455": буквы и число отдельными словами
        if (re.fullmatch(r"[A-Z]{1,5}(-[A-Z]{1,3})?", word) and re.fullmatch(r"\d{2,5}[A-Z\-/\d]{0,8}", following)
                and not SPEC.match(following) and not re.fullmatch(r"(?i)tv|led|smart|qled|uhd|no|dc|city|water|sky|plus|pro|max|btu", word)
                and not re.match(r"(?i)\s*(кг|kg|л\b|вт|w\b|дюйм|литр|об|btu|бту)", words[index + 2] if index + 2 < len(words) else "")):
            code = f"{word} {following}"
            third = words[index + 2].strip(".:") if index + 2 < len(words) else ""
            if word == "HD" and re.fullmatch(r"[A-Z]{2,6}", third):  # Artel "HD 345 RND" и "HD 345 RN" — разные
                code += f" {third}"
            if word != "HD" or re.match(r"\d{3}", following):
                codes.append(code.upper())
            skip = True
            continue
        if (len(word) >= 4 and re.search(r"[A-Za-z]", word) and re.search(r"\d", word) and not re.search(r"[а-яё]", word, re.I)
                and "°" not in word and not SPEC.match(word) and not re.fullmatch(r"\d+([.,]\d+)?[\-/]?[а-яa-z]{0,2}", word, re.I)):
            codes.append(word.upper())
    return list(dict.fromkeys(codes))


def appliance_brand(product, sku, title):
    for prop in sku["properties"]:
        value = prop["name"].strip()
        if ((prop["filter"] or {}).get("title") == "Бренд" and value.lower() not in NO_NAME
                and find_brand(title, (value,))):
            return value
    return find_brand(title, APPLIANCE_BRANDS)


def appliance(wrong, extra_part=None, code_must=None):
    """Разбор для техники без памяти: бренд + код модели из названия или выбранного варианта."""
    def parse(product, sku, values):
        title = " ".join(product["title"].split())
        if re.search(wrong, title, re.I):
            return "аксессуар или другой тип товара"
        brand = appliance_brand(product, sku, title)
        if not brand:
            return "производитель не указан"
        if brand.islower():
            brand = brand.capitalize()
        joined = " ; ".join(values)
        codes = model_codes(joined)
        if not codes:
            # в одной карточке несколько разных вариантов, а код модели только в названии
            if len({" ".join(_values(other)) for other in product["skuList"]}) > 1:
                return "в карточке несколько вариантов, модель выбранного не указана"
            codes = model_codes(title)
        # "TCL 55T6D" → "55T6D"; просто число ("ROISON-12", "QLT 55") — не код модели
        codes = [re.sub(rf"(?i)^{re.escape(brand)}[\s\-_]+", "", c) for c in codes]
        # "ARTEL" и "Artel" — один производитель
        brand = next((b for b in APPLIANCE_BRANDS if b.lower() == brand.lower()), brand)
        codes = [c for c in codes if not c.isdigit() or brand.lower() == "volna"]
        if code_must:
            codes = [c for c in codes if re.search(code_must, c)]
        if not codes:
            return "код модели не указан"
        if len(codes) > 1:
            return "в названии несколько моделей"
        name = f"{brand} {codes[0]}"
        if extra_part:
            part = extra_part(joined, title)
            if part is None:
                return "характеристика названа неоднозначно"
            name = f"{name} {part}".strip()
        return brand, name, {}
    return parse


def diagonal(joined, title):
    """Диагональ телевизора; "" — не названа, None — названо несколько."""
    for text in (joined, title):
        sizes = set(re.findall(r"(?<![\d.])(24|28|32|39|40|42|43|48|49|50|55|58|60|65|70|75|77|83|85|86|98|100)"
                               r"\s*(?:\"|″|”|''|'|-?\s*(?:дюйм|д\b|dyuym|inch))", text, re.I))
        if sizes:
            return f'{sizes.pop()}"' if len(sizes) == 1 else None
    return ""


ACCESSORY_START = r"^\s*(чехол|шланг|фильтр|мешок|мешки|насадк|щ[её]тк|пульт|подставк|кронштейн|крепление|аккумулятор)"
SECTIONS = {
    "tablets": {"categories": ("12696",), "parse": tablet, "unconfirmed": tablet_unconfirmed},
    "tv": {"categories": ("12601",), "parse": appliance(ACCESSORY_START, diagonal)},
    "fridges": {"categories": ("82",), "parse": appliance(ACCESSORY_START + r"|^(?!.*олодильник).*морозил")},
    "washers": {"categories": ("15",), "parse": appliance(ACCESSORY_START)},
    # в коде кондиционера должна быть мощность (09, 12, 18...), иначе это только серия
    "air_conditioners": {"categories": ("14373", "13401", "14725"),
                         "parse": appliance(ACCESSORY_START + r"|фанкойл|тепловентилятор|тепловая завеса",
                                            code_must=r"07|09|12|18|24|30|36|48|60")},
    "vacuums": {"categories": ("12894", "12465", "12684", "14232"), "parse": appliance(ACCESSORY_START)},
}


# ---------- общее ----------

def parse_sku(section, product, sku):
    if product.get("isBlockedOrArchived"):
        return "снят с продажи, страницы нет"
    page = f"{product.get('title')} {product.get('attributes') or ''} {product.get('description') or ''}"
    # у техники "в отличном состоянии" — реклама, а не признак б/у: смотрим только явные слова
    used = is_used(product) if section == "tablets" else bool(USED.search(product.get("title") or ""))
    if used or NOT_NEW.search(page):
        return "б/у или восстановленный"
    price = (sku["priceBlock"] or {}).get("sellPrice")
    if not price or not price["amount"]:
        return "нет цены"
    parsed = SECTIONS[section]["parse"](product, sku, _values(sku))
    if isinstance(parsed, str):
        return parsed
    brand, name, extra = parsed
    shop = product.get("shop")
    if not shop:
        return "продавец не указан"
    photos = sku.get("photos") or product.get("photos") or []
    if not photos:
        return "нет фото"
    item = {"id": str(sku["id"]), "name": name, "full_name": product["title"], "brand": brand,
            "url": f"https://uzum.uz/ru/product/{product['id']}?skuId={sku['id']}",
            "price": int(price["amount"]), "available": (sku["availableAmount"] or 0) > 0, "condition": "new",
            "seller": {"name": shop["title"], "rating": shop["rating"], "reviews": shop["feedbackQuantity"],
                       "official": bool(shop["official"])},
            "seller_id": shop["id"], **extra, "image": photos[0]["link"]["high"]}
    card = (sku["priceBlock"].get("finalPrice") or {}).get("amount")
    if card and card < price["amount"]:
        item["price_with_card"] = int(card)
    return item


def build(section, products):
    """Все товары раздела -> (записи, пропущенные варианты с причиной)."""
    items, skipped = [], []
    for product in products:
        for sku in product["skuList"]:
            item = parse_sku(section, product, sku)
            if isinstance(item, str):
                skipped.append({"reason": item, "title": product["title"],
                                "url": f"https://uzum.uz/ru/product/{product['id']}?skuId={sku['id']}"})
            else:
                items.append(item)

    def drop(item, reason):
        skipped.append({"reason": reason, "title": item["full_name"], "url": item["url"]})

    unconfirmed = SECTIONS[section].get("unconfirmed", lambda _: set())(items)
    # один и тот же код и у LG, и у Samsung ("PSR-433") — подделка под бренд
    owners = collections.defaultdict(set)
    for item in items:
        if section != "tablets":
            owners[item["name"].split(" ", 1)[1]].add(item["brand"].lower())
    # остальные совпадения кодов — обычное дело для заводов с несколькими марками (Artel и Shivaki)
    copies = {code for code, brands in owners.items() if {"lg", "samsung"} <= brands}
    kept = []
    for item in items:
        if section != "tablets" and item["name"].split(" ", 1)[1] in copies:
            drop(item, "копия: один код модели и у LG, и у Samsung")
        elif item["id"] in unconfirmed:
            drop(item, "память не подтверждена: такая конфигурация только у одного продавца")
        elif item["seller"]["rating"] < MIN_RATING or item["seller"]["reviews"] < MIN_REVIEWS:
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
    return best_per_seller(result), skipped


def write(section, items, skipped, collected_at):
    folder = os.path.dirname(os.path.abspath(__file__))
    save(items, os.path.join(folder, f"{section}.json"), collected_at)
    with open(os.path.join(folder, f"skipped_{section}.json"), "w", encoding="utf-8") as out:
        json.dump(skipped, out, ensure_ascii=False, indent=1)
    print(f"{section}: записей {len(items)}, в наличии {sum(i['available'] for i in items)}")
    print(f"пропущено вариантов: {dict(collections.Counter(s['reason'] for s in skipped))}")


def main(section):
    client, ids, products, gone = Client(), set(), [], 0
    collected_at = datetime.datetime.now(TASHKENT).isoformat(timespec="seconds")
    for category in SECTIONS[section]["categories"]:
        ids |= client.category_products(category)[0]
    print(f"товаров: {len(ids)}", flush=True)
    for number, product_id in enumerate(sorted(ids), 1):
        product = client.product(product_id)
        if product:
            products.append(product)
        else:
            gone += 1
        if number % 100 == 0:
            print(f"{number}/{len(ids)}", flush=True)
    if gone > len(ids) * 0.01:
        raise RuntimeError(f"не открылись {gone} страниц из {len(ids)}, файл не перезаписан")
    write(section, *build(section, products), collected_at)


if __name__ == "__main__":
    if len(sys.argv) != 2 or sys.argv[1] not in SECTIONS:
        sys.exit(f"укажите раздел: {', '.join(SECTIONS)}")
    try:
        main(sys.argv[1])
    except RuntimeError as error:
        sys.exit(f"ОШИБКА: {error}")
