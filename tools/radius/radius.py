"""Цены Radius с компьютера: radius.uz отвечает ошибкой 500 серверу сайта, а отсюда открывается.

Запуск: python radius.py [файл.json]. Читает страницы из urls.json и пишет товары каждой страницы
(разбор тот же, что Shop::parseRadius). Только чтение, пауза 2 секунды, robots.txt соблюдается.
При сбоях или если товаров заметно меньше прежнего, старый файл не трогается, код выхода 1.
"""
import datetime
import html as htmllib
import json
import pathlib
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

TOOLS = pathlib.Path(__file__).resolve().parent
sys.path.insert(0, str(TOOLS.parent / "mediapark"))
from collect import allowed, robots_rules  # noqa: E402

SITE = "https://radius.uz"
UA = "Arzonbek (+https://arzonbek.uz)"
PAUSE = 2
TITLE = re.compile(r'<a[^>]+href="(/(?:ru/)?product/(\d+)-[a-z0-9-]{3,200})"[^>]*><p[^>]*>([^<]{5,300})</p></a>')
PRICE = re.compile(r">\s*(\d[\d\s]{4,})\s*(?:</span>\s*<span[^>]*>\s*)?[cс]ум(/мес)?")
IMAGE = re.compile(r'url=(https%3A%2F%2Fnew\.api\.radius\.uz%2F[^&"]+)')


def parse(page):
    found = list(TITLE.finditer(page))
    out = []
    for i, m in enumerate(found):
        end = found[i + 1].start() if i + 1 < len(found) else len(page)
        card = re.sub(r"<!--.*?-->", "", page[m.end():min(end, m.end() + 5000)], flags=re.S)
        prices = [int(re.sub(r"\D", "", p[1])) for p in PRICE.finditer(card) if not p[2]]
        prices = [p for p in prices if p > 0]
        if not prices:
            continue
        before = page[max(0, m.start() - 5000):m.start()]
        images = IMAGE.findall(before)
        out.append({
            "name": re.sub(r"\s+", " ", htmllib.unescape(m[3])).strip(), "category": "", "sku": m[2],
            "url": SITE + m[1], "price": min(prices),
            "avail": not re.search("Нет в наличии|Mavjud emas|Под заказ", before[-1500:]),
            "image": urllib.parse.unquote(images[-1]) if images else None,
        })
    return out


def get(url):
    """Текст страницы, None если её нет (404)."""
    for attempt in range(3):
        time.sleep(PAUSE)
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": UA}), timeout=60) as r:
                return r.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            if e.code == 404:
                return None
            if e.code in (401, 403, 429) or e.code < 500 or attempt == 2:
                raise
        except (urllib.error.URLError, TimeoutError, ConnectionError):
            if attempt == 2:
                raise


def collect(lists, fetch, rules):
    pages, failed = {}, 0
    for base, max_pages in lists.items():
        last = None
        for n in range(1, max_pages + 1):
            url = base + (f"?page={n}" if n > 1 else "")
            if not allowed(rules, url):
                break
            try:
                page = fetch(url)
            except urllib.error.HTTPError as e:
                if e.code in (401, 403, 429):  # сайт просит перестать
                    raise
                failed += 1
                print(f"{url}: {e}")
                break
            except Exception as e:
                failed += 1
                print(f"{url}: {e}")
                break
            offers = parse(page) if page else []
            urls = [o["url"] for o in offers]
            if not offers or urls == last:
                break
            last, pages[url] = urls, offers
    return pages, failed


def main(out):
    lists = json.loads((TOOLS / "urls.json").read_text(encoding="utf-8"))
    pages, failed = collect(lists, get, robots_rules(get(SITE + "/robots.txt") or ""))
    count = sum(map(len, pages.values()))
    old = json.loads(out.read_text(encoding="utf-8"))["pages"] if out.exists() else {}
    before = sum(map(len, old.values()))
    print(f"Radius: страниц {len(pages)}, товаров {count} (было {before}), сбоев {failed}")
    if not count or failed > len(lists) * 0.1 or count < before * 0.7:
        print("Неполный сбор, прежний файл не тронут")
        return 1
    out.parent.mkdir(exist_ok=True)
    now = datetime.datetime.now().astimezone().isoformat(timespec="seconds")
    out.write_text(json.dumps({"generated_at": now, "pages": pages}, ensure_ascii=False, separators=(",", ":")) + "\n",
                   encoding="utf-8")
    return 0


if __name__ == "__main__":
    sys.exit(main(pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else TOOLS.parents[1] / "radius" / "pages.json"))
