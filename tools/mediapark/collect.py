"""Сборщик цен mediapark.uz: phones.json, tablets.json, laptops.json.

Запуск: python collect.py [папка_для_json]
Только чтение, пауза 2 секунды, robots.txt соблюдается. При 401/403/429/503 или challenge
работа прекращается. Неполные данные не перезаписывают старый файл, код выхода 1.
"""
import collections
import datetime
import json
import math
import os
import pathlib
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

SITE = "https://mediapark.uz"
UA = "Arzonbek (+https://arzonbek.uz)"
PAUSE = 2
PER_PAGE = 24
# Сайт время от времени отдаёт 200 с пустым списком, каждый раз на разных страницах.
# Пустота держится до десятка минут.
RETRY_ROUNDS = 15
RETRY_WAIT = 120
MIN_SHARE = 0.95
# Опечатки в ценах магазина (id: цена). Как только цену исправят, товар вернётся сам.
TYPOS = {"10688": 129000, "7463": 223000, "7997": 420000}

GROUPS = {
    "phones": {
        "kind": r"Смартфон\b",
        "sections": ["telefony-17/smartfony-40"],
    },
    "tablets": {
        "kind": r"(?:Детский )?планшет\b",
        # Родительский раздел показывает только подборку, поэтому нужны и подразделы.
        "sections": ["planshety-21/planshety-apple-79", "planshety-21/planshety-samsung-650",
                     "planshety-21/planshety-na-android-78", "apple-658/ipad-air-258", "planshety-21"],
    },
    "laptops": {
        # Часть ноутбуков на сайте записана без слова "Ноутбук", сразу с бренда.
        "kind": r"(?:Игровой )?(?:Ноутбук|Noutbuk)\b|(?=(?:Lenovo|Acer|Asus|HP|Dell|MSI|Gigabyte|Huawei|Apple MacBook)\b)",
        "sections": ["noutbuki-i-ultrabuki-22/noutbuki-313"],
    },
}


class Blocked(Exception):
    pass


# ---------- сеть ----------

def robots_rules(text):
    """Правила группы User-agent: * (urllib.robotparser не понимает * внутри путей)."""
    rules, agents, in_rules = [], [], False
    for line in text.splitlines():
        key, _, value = line.split("#", 1)[0].partition(":")
        key, value = key.strip().lower(), value.strip()
        if key == "user-agent":
            if in_rules:
                agents, in_rules = [], False
            agents.append(value)
        elif key in ("allow", "disallow"):
            in_rules = True
            if "*" in agents and value:
                rules.append((key == "allow", value))
    return rules


def allowed(rules, url):
    parts = urllib.parse.urlsplit(url)
    path = parts.path + ("?" + parts.query if parts.query else "")
    best = (0, True)
    for allow, pattern in rules:
        rx = re.escape(pattern.rstrip("$")).replace(r"\*", ".*") + ("$" if pattern.endswith("$") else "")
        if re.match(rx, path):
            best = max(best, (len(pattern), allow))
    return best[1]


class Client:
    def __init__(self):
        self.last = 0
        self.rules = []
        self.rules = robots_rules(self.get("/robots.txt"))

    def get(self, path):
        url = SITE + path
        if not allowed(self.rules, url):
            raise Blocked(f"robots.txt запрещает {url}")
        for attempt in range(3):
            time.sleep(max(0, self.last + PAUSE - time.monotonic()))
            try:
                req = urllib.request.Request(url, headers={"User-Agent": UA})
                with urllib.request.urlopen(req, timeout=60) as r:
                    if r.headers.get("cf-mitigated"):
                        raise Blocked(f"challenge на {url}")
                    if urllib.parse.urlsplit(r.geturl()).hostname != "mediapark.uz":
                        raise Blocked(f"{url} увёл на {r.geturl()}")
                    return r.read().decode("utf-8")
            except urllib.error.HTTPError as e:
                if e.code in (401, 403, 429, 503) or e.headers.get("cf-mitigated"):
                    raise Blocked(f"HTTP {e.code} на {url}") from e
                if e.code < 500 or attempt == 2:
                    raise
            except (urllib.error.URLError, TimeoutError, ConnectionError):
                if attempt == 2:
                    raise
            finally:
                self.last = time.monotonic()


# ---------- разбор страниц ----------

def json_ld(html):
    for raw in re.findall(r"<script[^>]*ld\+json[^>]*>(.*?)</script>", html, re.S):
        yield from json.loads(raw).get("@graph", [])


def flight(html):
    """Данные Next.js, вшитые в страницу кусками self.__next_f.push."""
    return "".join(json.loads(f'"{x}"') for x in re.findall(
        r'self\.__next_f\.push\(\[1,"(.*?)"\]\)</script>', html, re.S))


def parse_list(html):
    """(обещанное число товаров, товары страницы)."""
    for node in json_ld(html):
        if node.get("@type") == "ItemList":
            return node["numberOfItems"], [x["item"] for x in node["itemListElement"]]
    return 0, []


def brand_counts(html):
    text = flight(html)
    start = text.find('"brands":[{')
    if start < 0:
        return {}
    rows, _ = json.JSONDecoder().raw_decode(text, start + len('"brands":'))
    return {fix_brand(r["name"]["ru"]): r["count"] for r in rows}


def page_memory(html, attribute):
    """Объём в ГБ из характеристик на странице товара, None если его там нет."""
    # У характеристик товара есть "link"; у фильтров с тем же названием вместо него "count".
    for choices in re.findall(rf'"ru":"{attribute}"}},"choices":\[(.*?)\]', flight(html)):
        m = re.search(r'"ru":"(\d+)\s*(ГБ|Гб|GB|Gb|ТБ|Тб|TB)"', choices)
        if m and '"link"' in choices:
            return int(m[1]) * (1024 if m[2][0] in "ТT" else 1)
    return None


# ---------- разбор названия ----------

BRANDS = {b.lower(): b for b in (
    "Samsung", "Xiaomi", "HONOR", "Huawei", "Vivo", "Apple", "OPPO", "Realme", "ZTE", "TECNO", "POCO",
    "Google", "Asus", "Acer", "Lenovo", "HP", "Dell", "MSI", "Gigabyte", "Keetab", "Blackview",
    "Novey", "NODIZZ", "JEPK")}
BRANDS.update({"google pixel": "Google", "redmi": "Xiaomi"})

COLORS = set("""black white blue green gray grey silver gold purple violet pink red orange yellow brown
graphite lavender sage midnight starlight burgundy glacier teal mint beige cream bronze titanium
blueberry platinum navy indigo lilac coral olive cyan""".split())
SHADES = set("""space dark light deep sky cosmic cloud star rose jet titanium midnight steel baby ice
eclipse mist misty mica storm natural desert glacier satin velvet""".split())
RAM_SIZES = {1, 2, 3, 4, 6, 8, 12, 16, 18, 20, 24, 32, 36, 40, 48, 64, 96, 128}
DISK_SIZES = {8, 16, 32, 64, 128, 256, 512, 1000, 1024, 2048, 4096}

PAIR = re.compile(r"(?<![\w.-])(\d{1,3})\s*(?:GB)?\s*[/+]\s*(\d{1,4})\s*(GB|TB)?(?![\w.])", re.I)
SIZE = re.compile(r"(?<![\w.])(\d{1,4})\s*(GB|TB)\b", re.I)
GPU = re.compile(r"\b(RTX|GTX|RX)\s*-?(\d{4})(\s*Ti\b)?", re.I)


def fix_brand(name):
    return BRANDS.get(name.strip().lower(), name.strip())


def brand_of(model):
    first = model.split()[0]
    return "Xiaomi" if first == "POCO" else first  # так же считает сам сайт


def drop_last_paren(text):
    before, _, after = text.rpartition("(")
    return f"{before} {after}"


def clean(name):
    name = name.replace("\u00a0", " ").replace("\u2011", "-").replace("\u2013", "-")
    name = re.sub(r"[”“″\"]|['‘’]{2}", " ", name)
    name = re.sub(r"(?<=\d)\s*(?:ГБ|Гб|гб)", "GB", name)
    name = re.sub(r"(?<=\d)\s*(?:ТБ|Тб|тб)", "TB", name)
    name = re.sub(r"(?<=PRO) \+(?= 5G)", "+", name, flags=re.I)
    if name.count("(") > name.count(")"):
        name = drop_last_paren(name)
    return re.sub(r"\s+(?=,)|(?<=\s)\s+", "", name).strip()


def find_memory(name):
    """(ОЗУ, накопитель, начало, конец) из очищенного названия."""
    pos = 0
    while m := PAIR.search(name, pos):
        ram, disk = int(m[1]), int(m[2]) * (1024 if (m[3] or "").upper() == "TB" else 1)
        if ram in RAM_SIZES and disk in DISK_SIZES and disk > ram:
            return ram, disk, m.start(), m.end()
        pos = m.start() + 1
    ram = disk = None
    spans = []
    for m in SIZE.finditer(name):
        # Память видеокарты: "4GB GeForce RTX3050", "RTX 4060 8GB".
        if re.match(r"\s*(?:GF\b|GeForce|RTX|GTX|GDDR)", name[m.end():], re.I) or \
                re.search(r"(?:RTX|GTX|RX)\s*-?\d{4}\w?(?:\s*Ti)?[\s/,]*$", name[:m.start()], re.I):
            continue
        size = int(m[1]) * (1024 if m[2].upper() == "TB" else 1)
        if ram is None and disk is None and size in RAM_SIZES and size < 128:
            ram = size
        elif disk is None and size in DISK_SIZES and size > (ram or 0):
            disk = 1024 if size == 1000 else size
        else:
            continue
        spans.append(m.span())
    if not spans:
        return None, None, len(name), len(name)
    return ram, disk, spans[0][0], spans[-1][1]


def strip_tail(text):
    """Убирает хвостовые знаки, слова о памяти и цвет."""
    while True:
        new = re.sub(r"[\s/,(+-]+$", "", text)
        new = re.sub(r"[\s/,](?:L?P?DDR\d?X?|SSD|RAM|NVMe)$", "", new, flags=re.I)
        if new == text:
            break
        text = new
    words = text.split()
    if words and words[-1].lower() in COLORS:
        words.pop()
        while words and words[-1].lower() in SHADES:
            words.pop()
    return " ".join(words)


def split_name(raw, kind):
    """Название без типа товара и цвета + ОЗУ + накопитель. Память в название не входит."""
    name = re.sub(rf"^(?:{GROUPS[kind]['kind']})\s*", "", clean(raw), flags=re.I)
    name = re.split(r"\+\s*(?:Смарт|Чехол|Наушник)", name)[0]
    ram, disk, start, end = find_memory(name)
    model, tail = strip_tail(name[:start]), name[end:]
    if model.count("(") > model.count(")"):
        model = " ".join(drop_last_paren(model).split())
    elif m := re.fullmatch(r"(.+?) (\([^()]*\))", model):  # цвет перед артикулом в скобках
        model = f"{strip_tail(m[1])} {m[2]}"
    extra = []
    if kind == "laptops":
        if (m := GPU.search(tail)) and not GPU.search(model):
            extra.append(f"{m[1].upper()} {m[2]}" + (" Ti" if m[3] else ""))
    else:
        # Слова после памяти, которые отличают модель, а не цвет.
        words = r"\b(Flip|Fold|5G|4G|LTE)\b" if kind == "phones" else r"(Wi-?Fi(?: ?\+ ?Cellular)?|\bLTE\b|\b5G\b|\bSIM\b)"
        extra = [w for w in re.findall(words, tail, re.I) if w.lower() not in model.lower()]
    first, _, rest = " ".join([model, *extra]).partition(" ")
    # У части iPad бренд стоит первым, а дальше "11-inch iPad Air": это нормально.
    return f"{fix_brand(first)} {rest}".strip(), ram, disk


def full_name(model, ram, disk):
    memory = f"{ram}/{disk}GB" if ram and disk else f"{disk}GB" if disk else ""
    return f"{model} {memory}".strip()


def refusal(raw):
    """Почему товар нельзя брать, None если можно."""
    if re.search(r"\bб/у\b|уцен|refurb|витрин", raw["name"], re.I):
        return "б/у или уценка"
    offer, parts = raw.get("offers") or {}, urllib.parse.urlsplit(raw["url"])  # у снятых с продажи цены нет
    if parts.scheme != "https" or parts.hostname != "mediapark.uz":
        return f"чужая ссылка {raw['url']}"
    price = offer.get("price")
    if type(price) is not int or price <= 0 or offer.get("priceCurrency") != "UZS":
        return f"нет цены: {price!r}"
    if TYPOS.get(str(raw["sku"])) == price:
        return f"опечатка в цене: {price}"
    return None


def make_item(raw, kind, load_page=None, known=(None, None)):
    """(товар, None) или (None, причина отказа).

    Если в названии нет памяти, берём known (из прошлого файла), затем страницу товара.
    """
    name = raw["name"]
    if not re.match(GROUPS[kind]["kind"], clean(name), re.I):
        return None, "другой тип товара"
    if reason := refusal(raw):
        return None, reason
    offer, url = raw["offers"], raw["url"]
    price, parts = offer["price"], urllib.parse.urlsplit(url)
    model, ram, disk = split_name(name, kind)
    ram, disk = ram or known[0], disk or known[1]
    apple_mobile = kind != "laptops" and model.startswith("Apple ")
    if load_page and (disk is None or (ram is None and not apple_mobile)):
        html = load_page(parts.path)
        ram = ram or (None if apple_mobile else page_memory(html, "Оперативная память"))
        disk = disk or page_memory(html, "Встроенная память")
    if apple_mobile:
        ram = None  # Apple не публикует ОЗУ, а в характеристиках сайта она бывает неверной
    elif kind != "laptops" and ram is None:
        return None, "Android без ОЗУ на сайте"
    return {
        "id": str(raw["sku"]),
        "name": full_name(model, ram, disk),
        "brand": brand_of(model),
        "url": url,
        "price": price,
        "available": offer.get("availability", "").endswith("/InStock"),
        "image": raw.get("image"),
        "ram_gb": ram,
        "storage_gb": disk,
    }, None


# ---------- сбор ----------

def read_section(client, slug, raw):
    """Складывает товары раздела в raw. Возвращает (обещано, получено, число товаров по брендам)."""
    ids, total, brands, pending = set(), 0, {}, [1]
    for attempt in range(RETRY_ROUNDS + 1):
        if attempt:
            print(f"  {slug}: пустые страницы {pending}, повтор через {RETRY_WAIT} с", flush=True)
            time.sleep(RETRY_WAIT)
        queue, pending = pending, []
        while queue:
            page = queue.pop(0)
            html = client.get(f"/products/category/{slug}" + (f"?page={page}" if page > 1 else ""))
            count, items = parse_list(html)
            if not items:
                pending.append(page)
                continue
            if not total:
                brands = brand_counts(html)
                queue += range(2, math.ceil(count / PER_PAGE) + 1)
            total = count
            ids |= {x["sku"] for x in items}
            raw.update({x["sku"]: x for x in items})
            if len(ids) >= total:
                queue, pending = [], []  # маленькие разделы отдаются одной страницей
        if not pending:
            break
    print(f"  {slug}: {len(ids)} из {total}", flush=True)
    return total, len(ids), brands


def collect(client, kind, known):
    raw, problems, promised, brands = {}, [], 0, {}
    for slug in GROUPS[kind]["sections"]:
        total, got, brands = read_section(client, slug, raw)
        promised = max(promised, total)
        if not total or got < total * MIN_SHARE:
            problems.append(f"{slug}: получено {got} из {total}")

    items, skipped = [], []
    for row in raw.values():
        item, reason = make_item(row, kind, client.get, known.get(str(row["sku"]), (None, None)))
        if item:
            items.append(item)
        else:
            skipped.append((reason, row["sku"], row["name"]))
    names = {}  # "NOVA 12S" и "Nova 12S" - одна модель
    for item in items:
        item["name"] = names.setdefault(item["name"].lower(), item["name"])
    if not items:
        problems.append("нет ни одного подходящего товара")
    print(f"  ИТОГО {kind}: в самом большом разделе {promised}, получено {len(raw)}, "
          f"записей {len(items)}, в наличии {sum(x['available'] for x in items)}")
    for reason, sku, name in skipped:
        print(f"  пропущен {sku} {name.strip()}: {reason}")
    if len(GROUPS[kind]["sections"]) == 1:
        have = collections.Counter(brand_of(split_name(x["name"], kind)[0]) for x in raw.values())
        for brand in sorted(brands.keys() | have.keys()):
            if brands.get(brand, 0) != have[brand]:
                print(f"  расхождение {brand}: на сайте {brands.get(brand, 0)}, получено {have[brand]}")
    return items, problems


def known_memory(path):
    """Память по ID из прошлого файла: страницы товаров иногда приходят без характеристик."""
    if not path.exists():
        return {}
    return {x["id"]: (x["ram_gb"], x["storage_gb"]) for x in json.loads(path.read_text("utf-8"))["items"]}


def keep_sold_out(path, items):
    """В разделах сайта всё помечено "в наличии", поэтому "нет в наличии" держится до ночного чтения остатков."""
    if path.exists():
        sold = {x["id"] for x in json.loads(path.read_text("utf-8"))["items"] if not x["available"]}
        for item in items:
            item["available"] = item["available"] and item["id"] not in sold
    return items


def save(path, items):
    now = datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=5)))
    data = {"shop": "mediapark", "generated_at": now.isoformat(timespec="seconds"), "items": items}
    tmp = path.with_suffix(".tmp")
    tmp.write_text(json.dumps(data, ensure_ascii=False, indent=1), "utf-8")
    os.replace(tmp, path)


def main():
    out = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else pathlib.Path(__file__).parent)
    failed = False
    try:
        client = Client()
        for kind in GROUPS:
            print(kind, flush=True)
            items, problems = collect(client, kind, known_memory(out / f"{kind}.json"))
            if problems:
                failed = True
                print(f"  ОШИБКА, {kind}.json не обновлён: " + "; ".join(problems))
            else:
                save(out / f"{kind}.json", keep_sold_out(out / f"{kind}.json", items))
    except Blocked as e:
        sys.exit(f"СТОП, сайт не пускает: {e}")
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()
