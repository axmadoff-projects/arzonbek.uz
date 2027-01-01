#!/usr/bin/env python3
"""Новые смартфоны uzum.uz от проверенных продавцов -> smartphones.json (только стандартная библиотека).

API восстановлен по запросам самого сайта. Запуск: python uzum_smartphones.py
Одна запись = один продавец + модель + память + тип SIM (цвета объединены: берётся самый
дешёвый из тех, что есть в наличии). Всё, что не вошло, с причиной пишется в skipped.json.
"""
import collections
import datetime
import http.cookiejar
import json
import os
import re
import statistics
import sys
import time
import urllib.error
import urllib.request
import uuid

# 15271 Android, 15272 Apple, 15273 другие ОС. 17523 (восстановленные) не берём.
CATEGORIES = ("15271", "15272", "15273")
# Выдача сдвигается во время обхода, поэтому добираем пропуски другими сортировками.
SORTS = ("BY_DATE_ADDED_DESC", "BY_PRICE_ASC", "BY_PRICE_DESC", "BY_ORDERS_NUMBER_DESC",
         "BY_RATING_DESC", "BY_RELEVANCE_DESC")
PAGE = 100  # максимум, который принимает поиск
PAUSE = 0.5

LIST_QUERY = """query S($q: MakeSearchQueryInput!) { makeSearch(query: $q) { total items { catalogCard {
 discovery { ... on DiscoverySkuGroupCard { id productId } ... on DiscoverySkuCard { id productId }
 ... on DiscoveryProductCard { id } } } } } }"""

PRODUCT_QUERY = """query P($id: Int!) { productPage(id: $id) { product {
 id title description attributes isBlockedOrArchived
 shop { id title rating feedbackQuantity official }
 category { id parentList { id } }
 characteristics { title values { title value } }
 photos { link(trans: PRODUCT_540) { high } }
 skuList { id availableAmount
  characteristicValues { title value characteristic { title } }
  priceBlock: requiredPriceBlock { sellPrice { amount } finalPrice { amount description } }
  photos { link(trans: PRODUCT_540) { high } }
  properties { name filter { title } } } } } }"""


class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.iid = str(uuid.uuid4())
        self.token = None

    def _post(self, url, body):
        headers = {
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64)",
            "Accept-Language": "ru-RU", "Content-Type": "application/json",
            "Origin": "https://uzum.uz", "Referer": "https://uzum.uz/",
            "X-Request-Id": str(uuid.uuid4()), "x-iid": self.iid, "x-context": "null",
            "city-id": "1", "city-latitude": "41.379112", "city-longitude": "69.29944",  # Ташкент
            "x-client-platform-name": "WEB", "x-client-platform-version": "1.388.0",
            "apollographql-client-name": "web-customers", "apollographql-client-version": "1.34.6",
        }
        if self.token:
            headers["Authorization"] = "Bearer " + self.token
        request = urllib.request.Request(url, data=body, headers=headers, method="POST")
        with self.opener.open(request, timeout=40) as response:
            return response.read()

    def login(self):
        """Гостевой токен, как у любого посетителя без входа в аккаунт."""
        self.token = None
        self._post("https://id.uzum.uz/api/auth/token", b"")
        self.token = next(c.value for c in self.jar if c.name == "access_token")

    def gql(self, query, variables):
        body = json.dumps({"query": query, "variables": variables}).encode()
        error = None
        for attempt in range(8):
            time.sleep(PAUSE)
            try:
                if not self.token:
                    self.login()
                answer = json.loads(self._post("https://graphql.uzum.uz/", body))
                if not answer.get("errors"):
                    return answer["data"]
                error = answer["errors"][0]["message"]
                if "'/productPage/product'" in error:  # страница удалена: повторять бесполезно
                    return {"productPage": None}
            except urllib.error.HTTPError as exc:
                error = f"HTTP {exc.code}"
                if exc.code == 401:
                    self.token = None
            except (OSError, ValueError, StopIteration) as exc:
                error = repr(exc)
            time.sleep(min(60, 3 * 2 ** attempt))
        raise RuntimeError(f"запрос не удался после 8 попыток: {error}")

    def _search(self, category, sort, offset, limit=PAGE, price=None):
        filters = [] if price is None else [{"id": "0", "filterType": "RANGE", "list": None,
                                             "range": {"min": price[0], "max": price[1]}}]
        return self.gql(LIST_QUERY, {"q": {
            "categoryId": category, "showAdultContent": "NONE", "filters": filters,
            "sort": sort, "correctQuery": False,
            "pagination": {"offset": offset, "limit": limit}}})["makeSearch"]

    def _slice(self, category, low, high, total):
        """Все карточки узкого диапазона цен. Ошибка, если их меньше, чем обещано."""
        cards = {}
        for sort in SORTS:
            offset = 0
            while offset < total:
                for item in self._search(category, sort, offset, price=(low, high))["items"]:
                    found = item["catalogCard"]["discovery"]
                    cards[found["id"]] = found.get("productId", found["id"])
                offset += PAGE
            if len(cards) >= total:
                return cards
        raise RuntimeError(f"категория {category}, цены {low}-{high}: получено {len(cards)} из {total}")

    def category_products(self, category, log=print):
        """ID товаров категории: (товары, получено карточек, счётчик сайта).

        Общий счётчик сайта приблизительный (обычно на несколько карточек больше, чем
        отдаёт любая выдача), поэтому категория делится на диапазоны цен не больше
        одной страницы: там счётчик точный и проверяется без допусков.
        """
        headline = self._search(category, SORTS[0], 0, 1)["total"]
        if not headline:
            raise RuntimeError(f"категория {category}: сайт вернул 0 товаров")
        cards, ranges = {}, [(0, 1_000_000_000)]
        while ranges:
            low, high = ranges.pop()
            total = self._search(category, SORTS[0], 0, 1, (low, high))["total"]
            if total > PAGE and low < high:
                middle = (low + high) // 2
                ranges += [(low, middle), (middle + 1, high)]
            elif total:
                cards.update(self._slice(category, low, high, total))
        log(f"категория {category}: получено {len(cards)} карточек, счётчик сайта {headline}")
        if len(cards) < headline * 0.99:  # страховка: такой разрыв счётчиком не объяснить
            raise RuntimeError(f"категория {category}: получено {len(cards)} карточек из {headline}")
        return set(cards.values()), len(cards), headline

    def product(self, product_id):
        page = self.gql(PRODUCT_QUERY, {"id": product_id})["productPage"]
        return page and page["product"]


# ---------- разбор ----------

SHOP = "uzum.uz"
TASHKENT = datetime.timezone(datetime.timedelta(hours=5))

# как бренд пишется в названии -> (brand, начало name)
BRANDS = {
    "apple": "Apple", "iphone": "Apple", "айфон": "Apple", "samsung": "Samsung", "galaxy": "Samsung",
    "xiaomi": "Xiaomi", "redmi": "Xiaomi", "poco": "Poco", "honor": "Honor", "infinix": "Infinix",
    "tecno": "Tecno", "oppo": "OPPO", "vivo": "vivo", "iqoo": "iQOO", "realme": "realme", "zte": "ZTE",
    "nubia": "Nubia", "tcl": "TCL", "itel": "itel", "nokia": "Nokia", "huawei": "Huawei",
    "oneplus": "OnePlus", "google": "Google", "pixel": "Google", "nothing": "Nothing",
    "motorola": "Motorola", "asus": "Asus", "htc": "HTC", "blackview": "Blackview", "doogee": "Doogee",
    "oukitel": "Oukitel", "ulefone": "Ulefone", "umidigi": "Umidigi", "cubot": "Cubot", "agm": "AGM",
    "novey": "Novey", "meizu": "Meizu", "sony": "Sony", "lenovo": "Lenovo", "7tech": "7Tech",
    "m-horse": "M-Horse", "coolpad": "Coolpad", "hotwav": "Hotwav", "rivco": "Rivco", "inoi": "Inoi", "bq": "BQ", "lava": "Lava", "wiko": "Wiko", "sharp": "Sharp", "lg": "LG",
}
SERIES = {w.lower(): w for w in (
    "Galaxy iPhone Redmi Note Poco Hot Smart Spark Camon Pova Pop Phantom Reno Find Blade Axon Nova Pura "
    "Mate Pixel Narzo Magic Play Choice Fold Flip Z Edge Air Duo Go Neo Super Curve Wave SE Zero GT ROG Phone Xperia Moto Phone").split()}
SUFFIXES = {w.lower(): w for w in (
    "Pro Pro+ Max ProMax Plus + Ultra FE Lite 5G Neo Play Prime Turbo Power Go Mini Edge Fold Flip "
    "Note Air GT SE e s i x T R C").split()}
NUMBER = re.compile(r"^[A-Za-z]{0,3}\d{1,4}[A-Za-z]{0,2}\+?$")
USED = re.compile(r"б/у|\bбу\b|восстановлен|уценен|уценён|витринн|refurb|\bused\b|ishlatilgan", re.I)
# продавцы б/у часто не пишут это прямо, но указывают износ аккумулятора или "состояние"
USED_PAGE = re.compile(r"состояни[ея]\s+(?:аккумулятора|акб|батареи)[^.%]{0,20}\d{2,3}\s*%"
                       r"|(?:идеальн|отличн|хорош)\w+\s+состоян|б\s*/\s*у\b|ishlatilgan", re.I)
BATTERY = re.compile(r"аккум|акк|батар|battery|batare", re.I)
ACCESSORY = re.compile(r"^\s*(чехол|стекло|защитн|плёнка|пленка|кабель|зарядн|наушник|держатель|муляж|корпус|дисплей|аккумулятор)", re.I)
RAM_SIZES = (1, 2, 3, 4, 6, 8, 12, 16, 18, 24)
STORAGE_SIZES = (8, 16, 32, 64, 128, 256, 512, 1024, 2048)
GB = r"(?:\s*(?:gb|гб|g\b|г\b))"
TB = r"(?:tb|тб|t\b)"


def _gb(number, unit=""):
    value = {1000: 1024, 2000: 2048}.get(int(number), int(number))
    return value * 1024 if re.fullmatch(TB, unit.strip(), re.I) else value


def memory(text):
    """(множество ОЗУ, множество встроенной, пары ОЗУ/встроенная) из куска текста, в ГБ."""
    rams, storages, pairs = set(), set(), set()
    text = text.replace("+/", "/")
    text = re.sub(r"(\d)\s*(?:ram|pam|озу)\b", r"\1 ram", text, flags=re.I)

    def pair(match):
        ram, storage = int(match[1]), _gb(match[2], match[3] or "")
        if ram in RAM_SIZES and storage in STORAGE_SIZES and storage > ram:
            rams.add(ram)
            storages.add(storage)
            pairs.add((ram, storage))
            return " "
        return match[0]

    # 8/256, 8+256, 8GB | 256GB, 4+8/128 (физическая ОЗУ первая), 12 ГБ + 1TB
    text = re.sub(rf"(?<![\d.])(\d{{1,2}}){GB}?(?:\s*\+\s*\d{{1,2}}{GB}?(?=\s*[/|]))?\s*(?:[/+|\\]|\sI\s)\s*"
                  rf"(\d{{1,4}})(\s*{TB}|{GB})?(?![\d.])", pair, text, flags=re.I)

    # "4GB 128GB" через пробел
    text = re.sub(rf"(?<![\d.])(\d{{1,2}}){GB}\s+(\d{{2,4}})(\s*{TB}|{GB})", pair, text, flags=re.I)

    def ram_word(match):
        value = int(match[1] or match[2])
        if value in RAM_SIZES:
            rams.add(value)
            return " "
        return match[0]

    text = re.sub(rf"(?:\bram|озу|оперативн\w*(?: памят\w*)?)\s*[:\-–—]?\s*(\d{{1,2}}){GB}?(?!\d)"
                  rf"|(?<!\d)(\d{{1,2}}){GB}?\s*(?:ram\b|озу|оперативн)", ram_word, text, flags=re.I)

    # 128GB, 128/256 ГБ, 1 ТБ; без единицы — только отдельное число 64…512
    for numbers, unit in re.findall(rf"((?:\d{{1,4}}\s*[/,]\s*)*(?<![\d.])\d{{1,4}})\s*({TB}|gb|гб)", text, re.I):
        for number in re.findall(r"\d+", numbers):
            value = _gb(number, unit)
            if value in STORAGE_SIZES and value >= 32:
                storages.add(value)
    for number in re.findall(r"(?<![\w.])(64|128|256|512|1024|2048)(?![\w.]|\s*(?:мп|mp|мач|mah|гц|hz))", text, re.I):
        storages.add(int(number))
    return rams, storages, pairs


def model(text, brand_hint=None):
    """(brand, "Бренд Модель" без цвета и памяти) или None, если не распознана или моделей несколько."""
    text = re.sub(r"(?i)pro\s*max", "Pro Max", text)
    text = re.sub(r"(?i)\biphone(?=\d)", "iPhone ", text)
    text = re.sub(r"(?i)(?<=\d)(?=(?:ultra|pro|plus|max)\b)", " ", text)  # S24Ultra
    text = re.sub(r"\s+\+(?![\w\d])", "+", text)
    text = re.sub(r"(?i)\b(redmi|reno)(?=[a-z]?\d)", r"\1 ", text)  # RedmiA3, Reno12
    words = re.findall(r"[\w+\-]+|[^\w\s]", text)
    found = [(i, BRANDS[w.lower()]) for i, w in enumerate(words) if w.lower() in BRANDS]
    brands = {b for _, b in found}
    if "Poco" in brands:
        brands.discard("Xiaomi")
    if len(brands) > 1:
        brands.discard("Sony")  # "камера Sony" в названии чужого телефона
    if len(brands) > 1 or not (brands or brand_hint):
        return None
    brand = brands.pop() if brands else brand_hint
    # бренд может стоять несколько раз ("Apple смартфон iPhone 17") — пробуем от каждого
    for start in [i for i, b in found if b in (brand, "Xiaomi")] or [0]:
        name = _model_from(words[start:], brand)
        if name is None:
            continue
        return name and (brand, name)
    return None


def _model_from(words, brand):
    """Название модели; None — здесь модели нет; False — моделей несколько."""
    parts, numbered = [], False
    for index, word in enumerate(words):
        word = word.rstrip("-") or word
        low = word.lower()
        following = words[index + 1].lower() if index + 1 < len(words) else ""
        if (low in BRANDS and low not in ("iphone", "galaxy", "redmi", "pixel", "poco")) or low == "poco":
            if parts:
                break
        elif low in SERIES:
            parts.append(SERIES[low])
        elif low in SUFFIXES and parts:
            parts.append(SUFFIXES[low])
        elif NUMBER.match(word) and low not in ("4g", "2g", "3g") and not re.match(r"\d+(gb|гб|tb|тб|g|г|mp|мп|mah)$", low):
            if following in ("gb", "гб", "tb", "тб", "мп", "mp", "мач", "mah", "гц", "hz", "ram") or (
                    word.isdigit() and int(word) >= 100 and not (brand == "Honor" and not numbered)):
                break
            if numbered and (following == "+" or (following == "/" and word.isdigit() and int(word) in RAM_SIZES)):
                break
            # "X9d 5G 6,7 дюйма": голое число после номера модели — уже не модель
            if word.isdigit() and numbered and parts[-1].lower() not in SERIES:
                break
            parts.append(word[0].upper() + word[1:])
            numbered = numbered or low != "5g"
        else:
            # "Pro/Pro Max", "A55 / A56" — в названии несколько моделей
            if low == "/" and (following in SUFFIXES or (NUMBER.match(following) and not following.isdigit())):
                return False
            break
    if brand == "Apple":
        parts = [p for p in parts if p != "5G"]
        if parts[:1] != ["iPhone"]:
            parts.insert(0, "iPhone")
        if not (len(parts) > 1 and (re.match(r"\d{1,2}[Ee]?$", parts[1]) or parts[1] in ("Air", "Duo", "SE", "X", "XR", "XS"))):
            return None
        return "Apple " + re.sub(r"(\d)E\b", r"\1e", " ".join(parts))
    if not (numbered or parts[:2] == ["Spark", "Go"]):
        return None
    if brand == "Samsung":
        if parts[0] != "Galaxy":
            parts.insert(0, "Galaxy")
        if len(parts) > 1 and re.match(r"2[1-6]$", parts[1]):  # "Samsung 25 Ultra" = S25 Ultra
            parts[1] = "S" + parts[1]
    parts = [p for p in parts if not re.match(r"(X\d{4}[A-Z]?|KN\d[a-z]?)$", p)]  # заводские коды
    name = " ".join(parts).replace(" +", "+")
    if brand == "Samsung":
        name = re.sub(r"(S2\d) Plus", r"\1+", name)
    return f"{brand} {name}"


def _values(sku):
    """Значения характеристик варианта, кроме цвета."""
    return [f"{v['value'] or ''} {v['title'] or ''}".strip() if v["value"] is None else v["title"]
            for v in sku["characteristicValues"]
            if not re.search("цвет|rang", v["characteristic"]["title"], re.I)]


def _only(values):
    return next(iter(values)) if len(values) == 1 else None


def is_used(product):
    text = re.sub(r"<[^>]+>|&nbsp;", " ",
                  f"{product.get('title')} {product.get('attributes') or ''} {product.get('description') or ''}")
    wear = any("%" in (v["title"] or "") and BATTERY.search(v["characteristic"]["title"])
               for sku in product["skuList"] for v in sku["characteristicValues"])
    return bool(wear or USED.search(product["title"]) or USED_PAGE.search(text))


MIN_RATING, MIN_REVIEWS = 4.5, 20
CHEAP = 0.7  # дешевле 70% средней цены по модели — не включаем

# память, которую выпускает производитель: Apple — встроенная, Samsung — (ОЗУ, встроенная)
APPLE = {}
for _models, _sizes in (
        ("7", (32, 128, 256)), ("8|8 Plus|XR|11|SE|12|12 Mini", (64, 128, 256)), ("X", (64, 256)),
        ("XS|XS Max|11 Pro|11 Pro Max", (64, 256, 512)), ("12 Pro|12 Pro Max|13|13 Mini|14|14 Plus|15|15 Plus|16|16 Plus|16e", (128, 256, 512)),
        ("13 Pro|13 Pro Max|14 Pro|14 Pro Max|15 Pro|16 Pro", (128, 256, 512, 1024)),
        ("15 Pro Max|16 Pro Max|17 Pro|Air|17 Air", (256, 512, 1024)), ("17|17e", (256, 512)),
        ("17 Pro Max|18 Pro|18 Pro Max|Duo", (256, 512, 1024, 2048))):
    APPLE.update({f"Apple iPhone {m}": _sizes for m in _models.split("|")})
SAMSUNG = {}
for _models, _configs in (
        ("S23", "8/128 8/256 8/512"), ("S23+", "8/256 8/512"), ("S23 Ultra", "8/256 12/256 12/512 12/1024"),
        ("S23 FE", "8/128 8/256"), ("S24", "8/128 8/256 8/512 12/256"), ("S24+", "12/256 12/512"),
        ("S24 Ultra", "12/256 12/512 12/1024"), ("S24 FE|S25 FE", "8/128 8/256 8/512"),
        ("S25", "12/128 12/256 12/512"), ("S25+|S25 Edge|S26|S26+", "12/256 12/512"),
        ("S25 Ultra", "12/256 12/512 12/1024 16/1024"), ("S26 Ultra", "12/256 12/512 16/1024"),
        ("Z Fold 5|Z Fold 6", "12/256 12/512 12/1024"), ("Z Flip 5", "8/256 8/512"),
        ("Z Flip 6|Z Flip 7", "12/256 12/512"), ("Z Fold 7", "12/256 12/512 16/1024")):
    SAMSUNG.update({f"Samsung Galaxy {m}": {tuple(map(int, c.split("/"))) for c in _configs.split()}
                    for m in _models.split("|")})


def model_key(name):
    """Название модели без памяти и пометки 5G."""
    return re.sub(r" 5G\b", "", name.rsplit(" ", 1)[0])


def made_by_maker(item):
    """True/False по таблице производителя; None, если модели в таблице нет."""
    key = model_key(item["name"])
    if item["brand"] == "Apple":
        return item["storage_gb"] in APPLE[key] if key in APPLE else None
    if key in SAMSUNG:
        return (item["ram_gb"], item["storage_gb"]) in SAMSUNG[key]
    return None


def is_copy(item):
    """Безымянный бренд с названием под флагман Apple/Samsung: "M-Horse M18 Pro Max"."""
    return (item["brand"] in ("M-Horse", "Oukitel", "Hotwav", "Rivco", "Coolpad", "Blackview", "Inoi")
            and bool(re.search(r"1[4-9] ?Pro\b|S2\d ?Ultra", item["name"])))


def sim_of(text, apple):
    """"dual", "single", "esim" или None, если из текста не понять."""
    t = re.sub(r"[‑–]", "-", text.lower()).replace("е-sim", "esim").replace("e-sim", "esim").replace("nano-sim", "sim")
    if re.search(r"\bsim\s*(?:/|или)\s*esim|esim\s*(?:/|или)\s*sim\b", t):
        return None  # продавец перечислил оба варианта
    if re.search(r"dual[ -]?sim|(?<!\d)2[ -]?(?:sim|сим)|дв(?:е|ух|умя)[ -]?(?:sim|сим)|sim\s*\+\s*(?:e)?sim|esim\s*\+\s*sim\b", t):
        return "dual"
    if re.search(r"single[ -]?sim|(?<!\d)1[ -]?(?:sim|сим)", t):
        return "single"
    if re.search(r"esim\s*\+\s*esim", t) or (re.search(r"\besim\b", t) and not re.search(r"(?<![a-z])sim\b|сим", t)):
        return "esim"
    if apple and re.search(r"(?<![a-z])sim\b", t):
        return "dual"  # "SIM"-версия iPhone — это nano-SIM + eSIM
    return None


def page_sim(text):
    """Тип SIM из описания: только явные формулировки."""
    t = re.sub(r"[‑–]", "-", text.lower()).replace("&#43;", "+").replace("е-sim", "esim").replace("e-sim", "esim")
    t = re.sub(r"nano[- ]?sim", "sim", t)
    esim = re.search(r"esim(?:\s*[:\-]?\s*(?:да|есть))|sim\s*(?:/|\+|и)\s*esim", t)
    count = re.search(r"(?:количество\s+(?:sim|сим)[- ]?(?:карт\w*)?|\bsim)\s*[:*\-]?\s*([12])(?![\d.,])", t)
    if count:
        return "dual" if count[1] == "2" or esim else "single"
    if re.search(r"(?:дв[ае]|двух|двойн\w+|2\s*[x×х]?)\s*(?:nano[- ]?)?(?:sim|сим)|dual[ -]?(?:nano )?sim"
                 r"|sim\s*(?:\+|и|/)\s*esim", t):
        return "dual"
    return None


def sim_by_maker(name, apple):
    """Продавец про SIM молчит — берём по модели (для iPhone 17 и новее вариантов несколько: None)."""
    if not apple:
        return "dual"
    if " Air " in name:
        return "esim"
    return "dual" if re.search(r"iPhone (XS|XR|1[1-6])", name) else None


def sim_type(product, sku, values, apple, page_text):
    found = sim_of(" ; ".join(values), apple) or sim_of(product["title"], apple)
    if found:
        return found
    for prop in sku["properties"]:
        title = (prop["filter"] or {}).get("title") or ""
        if title.startswith("Количество слотов") and prop["name"] in ("1", "2"):
            return "dual" if prop["name"] == "2" else "single"
    return page_sim(page_text)


# сняты с производства: "новые" такие iPhone у продавцов нечем отличить от восстановленных
OLD_IPHONE = re.compile(r"^Apple iPhone (7|8|X|XR|XS|SE|11|12|13)\b")


def select(items):
    """Отбор, для которого нужны все предложения сразу: (записи, пропущенные)."""
    sellers = collections.defaultdict(set)
    for item in items:
        sellers[(model_key(item["name"]), item["ram_gb"], item["storage_gb"])].add(item["seller_id"])
    kept, skipped = [], []

    def drop(item, reason):
        skipped.append({"reason": reason, "title": item["full_name"], "url": item["url"]})

    for item in items:
        made = made_by_maker(item)
        seller = item["seller"]
        if OLD_IPHONE.match(item["name"]):
            drop(item, "iPhone 13 и старше: снят с производства, возможно восстановленный")
        elif is_copy(item):
            drop(item, "копия")
        elif made is False:
            drop(item, "такой памяти производитель не выпускает")
        elif made is None and len(sellers[(model_key(item["name"]), item["ram_gb"], item["storage_gb"])]) < 2:
            drop(item, "память не подтверждена: такая конфигурация только у одного продавца")
        elif seller["rating"] < MIN_RATING or seller["reviews"] < MIN_REVIEWS:
            drop(item, "рейтинг продавца ниже 4,5 или меньше 20 отзывов")
        else:
            kept.append(item)

    groups = collections.defaultdict(list)
    for item in kept:
        groups[(model_key(item["name"]), item["ram_gb"], item["storage_gb"])].append(item["price"])
    result = []
    for item in kept:
        prices = groups[(model_key(item["name"]), item["ram_gb"], item["storage_gb"])]
        # медиана, а не среднее: завышенные "заглушки" (30 млн за планшет) не должны топить нормальные цены
        if item["price"] < CHEAP * statistics.median_low(prices):
            drop(item, "цена на 30% и более ниже средней по модели")
        else:
            result.append(item)
    return result, skipped


def parse_sku(product, sku):
    """Запись одного варианта или строка с причиной пропуска."""
    title = " ".join(product["title"].split())
    if product.get("isBlockedOrArchived"):
        return "снят с продажи, страницы нет"
    if is_used(product):
        return "б/у или восстановленный"
    if ACCESSORY.search(title):
        return "аксессуар"
    price = (sku["priceBlock"] or {}).get("sellPrice")
    if not price or not price["amount"]:
        return "нет цены"
    values = _values(sku)

    # модель: сначала из названия, варианты вида "17 Pro Max 256 GB" уточняют её
    found = model(title)
    hint = found[0] if found else next((BRANDS[w] for w in re.findall(r"[\w\-]+", title.lower()) if w in BRANDS), None)
    for value in values:
        if re.match(r"\s*(?:(?:iphone|apple|samsung|galaxy)\s*)?[A-Za-z]{0,2}\d{1,2}\s*(?:pro|plus|max|ultra|fe|air|e\b)|\s*iphone\s*\d|\s*[SAZ]\d{2}(?:\+|\s|$)",
                    value, re.I) and hint:
            found = model(value, hint)
            break
    if not found:
        return "модель не распознана"
    brand, name = found

    sku_ram, sku_storage, _ = memory(" ; ".join(values))
    title_ram, title_storage, title_pairs = memory(title)
    page_text = re.sub(r"<[^>]+>", " ", f"{product.get('attributes') or ''} {product.get('description') or ''}")
    page_ram = memory(page_text)[0]
    storage = _only(sku_storage) if sku_storage else _only(title_storage)
    # из описания — только явная пара "8/256 ГБ": отдельное "1 ТБ" там обычно про карту памяти
    if not storage and not sku_storage and not title_storage and brand != "Apple":
        pairs = set(re.findall(r"(?<!\d)\d{1,2}(?:\s*(?:gb|гб))?\s*[/+]\s*(64|128|256|512)\s*(?:gb|гб)", page_text, re.I))
        storage = int(_only(pairs) or 0)
    if not storage and not sku_storage and not title_storage:  # или прямо названная "встроенная память"
        explicit = re.findall(r"встроенн\w*(?:\s+памят\w*)?\s*[:\-–—]?\s*(64|128|256|512)\s*(?:gb|гб)"
                              r"|(?<!\d)(64|128|256|512)\s*(?:gb|гб)\s+встроенн", page_text, re.I)
        storage = int(_only({a or b for a, b in explicit}) or 0)
    if not storage:
        return "встроенная память не определена"
    ram = None
    if brand != "Apple":
        # "4/128, 4/256, 8/256" + выбранные 128 ГБ -> ОЗУ 4
        matching = {r for r, st in title_pairs if st == storage}
        ram = _only(sku_ram) if sku_ram else _only(matching or title_ram)
        if not ram:  # страница товара: атрибуты и описание, только однозначное значение
            extra = " ; ".join([f"RAM {p['name']}" for p in sku["properties"]
                                if "Оперативная память" in ((p["filter"] or {}).get("title") or "")])
            ram = _only(memory(extra)[0]) or _only(page_ram)
        if not ram:
            return "ОЗУ не указано на странице"

    # в названии одна конфигурация, а выбрать на странице можно только другую
    if len({" ".join(_values(other)) for other in product["skuList"]}) == 1 and (
            (title_storage and storage not in title_storage) or (ram and title_ram and ram not in title_ram)):
        return "память в названии не совпадает с вариантом"
    apple = brand == "Apple"
    sim = sim_type(product, sku, values, apple, page_text) or sim_by_maker(f"{name} ", apple)
    if not sim:
        return "тип SIM не указан"
    shop = product.get("shop")
    if not shop:
        return "продавец не указан"
    photos = sku.get("photos") or product.get("photos") or []
    if not photos:
        return "нет фото"
    card = (sku["priceBlock"].get("finalPrice") or {}).get("amount")
    item = {
        "id": str(sku["id"]),
        "name": f"{name} {ram}/{storage}GB" if ram else f"{name} {storage}GB",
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
        "sim": sim,
        "image": photos[0]["link"]["high"],
    }
    if card and card < price["amount"]:
        item["price_with_card"] = int(card)
    return item


def parse_product(product):
    """(записи, пропущенные варианты: skuId -> причина, название, ссылка)."""
    best, skipped = {}, {}
    for sku in product["skuList"]:
        item = parse_sku(product, sku)
        if isinstance(item, str):
            skipped[sku["id"]] = {"reason": item, "title": product["title"],
                                  "url": f"https://uzum.uz/ru/product/{product['id']}?skuId={sku['id']}"}
            continue
        key = (item["name"], item["sim"])
        old = best.get(key)
        if not old or (not item["available"], item["price"]) < (not old["available"], old["price"]):
            best[key] = item
    return list(best.values()), list(skipped.values())


def best_per_seller(items):
    """Один продавец мог завести несколько страниц одной модели: оставляем лучшее предложение."""
    best = {}
    for item in items:
        key = (item["seller_id"], item["name"], item.get("sim"))
        old = best.get(key)
        if not old or (not item["available"], item["price"]) < (not old["available"], old["price"]):
            best[key] = item
    return [{k: v for k, v in item.items() if k != "seller_id"} for item in best.values()]


def save(items, path, collected_at):
    if not items:
        raise RuntimeError("0 товаров, файл не перезаписан")
    data = {"shop": SHOP, "generated_at": collected_at, "items": items}
    with open(path + ".tmp", "w", encoding="utf-8") as out:
        json.dump(data, out, ensure_ascii=False, indent=1)
    os.replace(path + ".tmp", path)


def main():
    path = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), "smartphones.json")
    client, ids = Client(), set()
    collected_at = datetime.datetime.now(TASHKENT).isoformat(timespec="seconds")
    for category in CATEGORIES:
        ids |= client.category_products(category)[0]
    print(f"товаров (страниц продавцов): {len(ids)}", flush=True)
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
    save(items, path, collected_at)
    with open(os.path.join(os.path.dirname(os.path.abspath(path)), "skipped.json"), "w", encoding="utf-8") as out:
        json.dump(skipped, out, ensure_ascii=False, indent=1)
    print(f"записей: {len(items)}, в наличии: {sum(i['available'] for i in items)} -> {path}")
    print(f"пропущено вариантов: {dict(collections.Counter(s['reason'] for s in skipped))} (список в skipped.json); страниц исчезло во время обхода: {gone}")


if __name__ == "__main__":
    try:
        main()
    except RuntimeError as error:
        sys.exit(f"ОШИБКА: {error}")
