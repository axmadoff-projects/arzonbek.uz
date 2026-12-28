"""Ночной сбор всего каталога mediapark.uz по страницам разделов, затем остатков со страниц товаров.

Запуск: python catalog.py <папка_каталога> <папка_разделов_сайта>
В первую папку пишется каждый раздел Mediapark, во вторую - <ключ>.json для разделов arzonbek.uz.
Остатки читаются для всех товаров из второй папки, включая файлы collect.py.
Правила сети те же, что в collect.py. Неполный раздел не перезаписывает старый файл, код выхода 1.
"""
import collections
import json
import math
import pathlib
import re
import sys
import time
import urllib.error

import collect

# Раздел, где товаров не было ни разу за столько кругов, считается пустым: таких на сайте сотни.
EMPTY_ROUNDS = 4
# Если товаров стало заметно меньше, чем в прошлом файле, это похоже на сбой, а не на распродажу.
MIN_KEPT = 0.8

# ключ раздела на arzonbek.uz: (адреса разделов Mediapark, тип товара в названии)
KINDS = {
    "tv": (r"televizor|smart-tv", r"телевизор"),
    "audio": (r"naushnik|mi-buds|airpods", r"наушник|гарнитур"),
    "speaker": (r"besprovodnaya-akustika|akusticheskie-sistemy|kolonki", r"колонка|акустика|акустическая система"),
    "watch": (r"chasy|watch|fitnes-braslet", r"(?:смарт|умные)[ -]*часы|фитнес[ -]браслет"),
    "ac": (r"konditsioner|split-sistem", r"кондиционер|сплит-систем"),
    "washer": (r"stiraln", r"стиральн"),
    "dryer": (r"sushilnye-mashiny", r"сушильная машина"),
    "fridge": (r"holodilnik", r"холодил"),
    "freezer": (r"moroziln", r"морозил"),
    "vacuum": (r"pylesos", r"пылесос"),
    "dishwasher": (r"posudomoech", r"посудомоеч"),
    "microwave": (r"mikrovolnov", r"микроволнов"),
    "stove": (r"plity|gazovaya-plita|elektroplit", r"плита"),
    "hob": (r"(?<!s)varochn|gazovye-paneli", r"(?<!с)варочн"),
    "oven": (r"duhov", r"духовой"),
    "minioven": (r"mini-pech", r"мини[ -]*печь"),
    "hood": (r"vytyazhk", r"вытяжк"),
    "heater": (r"obogrevatel|teploventil", r"обогреватель|конвектор|тепловентилятор"),
    "waterheater": (r"vodonagrev", r"водонагрев"),
    "humidifier": (r"uvlazhnitel|klimaticheskaya", r"увлажнител"),
    "purifier": (r"ochistitel[ai]?-vozduha|ochistiteli", r"очиститель воздуха"),
    "cooler": (r"kulery-dlya-vody", r"кулер"),
    "iron": (r"utyug|parogenerator|gladiln", r"утюг|парогенератор"),
    "steamer": (r"otpariv", r"отпариват"),
    "sewing": (r"shveyn|overlok", r"швейная|оверлок"),
    "kettle": (r"chaynik", r"электрочайник|электрический чайник"),
    "coffee": (r"kofevar|kofemash|dlya-kofe", r"кофеварк|кофемашин"),
    "blender": (r"blender", r"^(?!.*термопот).*блендер"),
    "mixer": (r"mikser", r"миксер"),
    "chopper": (r"izmelchit|kombayn", r"комбайн|измельчит"),
    "meatgrinder": (r"myasorub", r"мясорубк"),
    "multicooker": (r"multivark", r"мультиварк"),
    "juicer": (r"sokovyzh", r"соковыжим"),
    "toaster": (r"toster", r"тостер"),
    "waffle": (r"sendvich|toster|vafel", r"вафельниц|с[эе]ндвич"),
    "airfryer": (r"elektrogril|aerogril", r"аэрогрил|аэрофритюр"),
    "hairdryer": (r"feny-", r"\bфен\b"),
    "styler": (r"ployki|feny-", r"выпрямител|плойк|стайлер"),
    "trimmer": (r"elektrobritv|mashinki-dlya-strizhki|trimmery-rowenta|krasota", r"триммер|бритва|для стрижки"),
    "epilator": (r"epilyator", r"эпилятор"),
    "scales": (r"napolnye-vesy|vesy-napolnye", r"^[^A-Za-z]*весы"),
    "monitor": (r"monitor", r"монитор"),
    "printer": (r"printer|mfu", r"принтер|\bмфу\b"),
    "router": (r"router|setevoe", r"роутер|маршрутизатор"),
    "keyboard": (r"klaviatur", r"клавиатура"),
    "mouse": (r"mysh", r"\bмышь\b"),
    "webcam": (r"veb-kamer", r"веб[ -]*камера"),
    "powerbank": (r"vneshnie-akkum", r"внешний аккумулятор|портативный аккумулятор|power ?bank|повербанк"),
    "drill": (r"dreli|shurupovert", r"^(?!набор).*(?:дрель|шурупов[её]рт)"),
    "grinder": (r"shlifovalnye|bolgark", r"^(?!набор).*(?:углошлиф|угловая шлиф|болгарка)"),
    "perforator": (r"perforator", r"перфоратор"),
}
# Слова до первой латинской буквы, по которым видно: это не сам товар, а деталь, услуга или другой класс.
ACCESSORY = re.compile(
    r"чехол|ремеш|насадк|фильтр|кронштейн|креплен|подставк|установк|коврик|щ[её]тка для|чернил|картридж|тонер|запчаст"
    r"|сумк|кабел|пульт|средств|накладк|зарядн|автомобил|автохолод|витрин|плавающ|видеонаблюд|строительн"
    r"|для процессора|кухонн\w+ весы|весы кухонн|батаре|мешк|мешок|держател|сигнализац|панель для|технический|термопистолет", re.I)


def is_kind(name, kind):
    before_latin = re.split(r"[A-Za-z]", name, maxsplit=1)[0]
    if ACCESSORY.search(before_latin) or not re.search(KINDS[kind][1], name, re.I):
        return False
    both = re.search(r"клавиатур", name, re.I) and re.search(r"мыш", name, re.I)  # комплект - не раздел сайта
    return not (kind in ("keyboard", "mouse") and both)


def plain_item(raw):
    """(товар с названием как на сайте, None) или (None, причина отказа)."""
    if reason := collect.refusal(raw):
        return None, reason
    return {
        "id": str(raw["sku"]),
        "name": " ".join(raw["name"].split()),
        "brand": collect.fix_brand((raw.get("brand") or {}).get("name") or ""),
        "url": raw["url"],
        "price": raw["offers"]["price"],
        "available": raw["offers"].get("availability", "").endswith("/InStock"),
        "image": raw.get("image"),
        "ram_gb": None,
        "storage_gb": None,
    }, None


def section_slugs(client):
    xml = client.get("/sitemaps/categories-ru.xml")
    slugs = re.findall(r"<loc>https://mediapark\.uz/products/category/([\w/-]+)</loc>", xml)
    if not slugs:
        raise RuntimeError("в карте сайта нет разделов: сайт изменился")
    return sorted(set(slugs))


def read_all(client, slugs):
    """{раздел: (обещано, {id: товар})}. Пустые страницы перечитываются общими кругами в конце."""
    total, goods, pending = dict.fromkeys(slugs, 0), {s: {} for s in slugs}, [(s, 1) for s in slugs]
    for attempt in range(collect.RETRY_ROUNDS + 1):
        if attempt >= EMPTY_ROUNDS:
            pending = [(s, p) for s, p in pending if goods[s]]
        if not pending:
            break
        if attempt:
            print(f"круг {attempt}: повтор {len(pending)} страниц через {collect.RETRY_WAIT} с", flush=True)
            time.sleep(collect.RETRY_WAIT)
        queue, pending, done = collections.deque(pending), [], 0
        while queue:
            slug, page = queue.popleft()
            if total[slug] and len(goods[slug]) >= total[slug]:
                continue
            done += 1
            if done % 100 == 0:
                print(f"{time.strftime('%H:%M')} страниц {done}, в очереди {len(queue)}", flush=True)
            try:
                count, items = collect.parse_list(
                    client.get(f"/products/category/{slug}" + (f"?page={page}" if page > 1 else "")))
            except urllib.error.HTTPError as e:
                if e.code < 500:
                    print(f"  {slug}: HTTP {e.code}")
                    continue
                items = []
            except (OSError, ValueError) as e:  # обрыв связи или битая страница: перечитаем в следующем круге
                print(f"  {slug}, страница {page}: {e}")
                items = []
            if not items:
                pending.append((slug, page))
                continue
            if not total[slug]:
                queue.extendleft((slug, p) for p in range(math.ceil(count / collect.PER_PAGE), 1, -1))
            total[slug] = count
            goods[slug].update({x["sku"]: x for x in items})
    return {s: (total[s], goods[s]) for s in slugs}


def short(section):
    total, goods = section
    return len(goods) < total * collect.MIN_SHARE


def build(kind, sections):
    """(товары раздела сайта, проблемы)."""
    mine = {s: v for s, v in sections.items() if re.search(KINDS[kind][0], s)}
    problems = [f"{s}: получено {len(v[1])} из {v[0]}" for s, v in mine.items() if short(v)]
    raw = {}
    for _, goods in mine.values():
        raw.update(goods)
    items = [plain_item(x)[0] for x in raw.values() if is_kind(x["name"], kind)]
    return [x for x in items if x], problems


def read_stock(client, urls, stock):
    """Складывает в stock остаток {id: штук}. Что прочитано до блокировки, остаётся в stock."""
    pending = list(urls)
    for attempt in range(3):
        if attempt and pending:
            print(f"остатки: повтор {len(pending)} страниц через {collect.RETRY_WAIT} с", flush=True)
            time.sleep(collect.RETRY_WAIT)
        for sku in pending:
            try:
                html = client.get(urls[sku].removeprefix(collect.SITE))
            except urllib.error.HTTPError as e:
                if e.code in (404, 410):  # товар убрали с сайта
                    stock[sku] = 0
                continue
            except (OSError, ValueError):
                continue
            if m := re.search(r'"available_count":(\d+)', collect.flight(html)):
                stock[sku] = int(m[1])
        pending = [sku for sku in pending if sku not in stock]


def mark_stock(client, site):
    """Проставляет available по остатку. False, если остатки прочитаны не у всех."""
    files = {p: json.loads(p.read_text("utf-8")) for p in sorted(site.glob("*.json"))}
    urls, stock, blocked = {x["id"]: x["url"] for d in files.values() for x in d["items"]}, {}, None
    try:
        read_stock(client, urls, stock)
    except collect.Blocked as e:
        blocked = e
    for path, data in files.items():
        for item in data["items"]:
            if item["id"] in stock:
                item["available"] = stock[item["id"]] > 0
        path.write_text(json.dumps(data, ensure_ascii=False, indent=1), "utf-8")
        print(f"{path.stem}: {len(data['items'])}, в наличии {sum(x['available'] for x in data['items'])}")
    print(f"ОСТАТКИ: прочитано {len(stock)} из {len(urls)}" + (f". СТОП, сайт не пускает: {blocked}" if blocked else ""))
    return not blocked and len(stock) >= len(urls) * collect.MIN_SHARE


def previous_count(path):
    return len(json.loads(path.read_text("utf-8"))["items"]) if path.exists() else 0


def main():
    catalog, site = map(pathlib.Path, sys.argv[1:3])
    started = time.monotonic()
    try:
        client = collect.Client()
        sections = read_all(client, section_slugs(client))
    except collect.Blocked as e:
        sys.exit(f"СТОП, сайт не пускает: {e}")
    incomplete, unique = [], {}
    for slug, section in sections.items():
        unique.update(section[1])
        if short(section):
            incomplete.append(f"{slug}: {len(section[1])} из {section[0]}")
        elif items := [x for x in (plain_item(r)[0] for r in section[1].values()) if x]:
            path = catalog / f"{slug}.json"
            path.parent.mkdir(parents=True, exist_ok=True)
            collect.save(path, items)
    failed = bool(incomplete)
    for kind in KINDS:
        items, problems = build(kind, sections)
        path = site / f"{kind}.json"
        if len(items) < previous_count(path) * MIN_KEPT:
            problems.append(f"товаров {len(items)}, было {previous_count(path)}")
        if problems:
            failed = True
            print(f"ОШИБКА, {kind}.json не обновлён: " + "; ".join(problems))
        elif items:
            collect.save(path, collect.keep_sold_out(path, items))
        print(f"{kind}: {len(items)}")
    failed |= not mark_stock(client, site)
    print(f"ИТОГО: разделов {len(sections)}, с товарами {sum(bool(g) for _, g in sections.values())}, "
          f"неполных {len(incomplete)}, уникальных товаров {len(unique)}, минут {(time.monotonic() - started) / 60:.0f}")
    for line in incomplete:
        print("  неполный " + line)
    sys.exit(1 if failed else 0)


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    main()
