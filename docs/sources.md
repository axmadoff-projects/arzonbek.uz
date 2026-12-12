# Источники цен (этап 1, проверено 2026-12-12)

| Магазин | robots.txt для товаров | Где данные | Решение |
|---|---|---|---|
| Texnomart | Разрешены `/ru/product/detail/<id>/` и `/ru/katalog/...`. Запрещены `*page*`, `*?sort=*`, `*search*`, `*?filter=*` | Каталог отдаётся сервером (Nuxt SSR), 20 товаров на странице, разметка `ItemList`; карточка: JSON-LD `Product`, `BreadcrumbList`. Sitemap с id товаров | **MVP**. Берём страницы категорий без пагинации (`smartfony-apple`, `smartfon-samsung`, ...), цену уточняем в карточке |
| Mediapark | Разрешено всё, кроме корзины, поиска с параметрами, `/*?*&*&*` | Next.js SSR; карточка: JSON-LD `Product` (sku, brand, color, category, offers). Sitemap `products-ru-N.xml`, в slug есть `smartfon-...` | **MVP**. Список смартфонов из sitemap, данные из JSON-LD карточки |
| Asaxiy | Разрешены `/ru/product/<slug>`; запрещены `/*price`, `/*sort`, `/*list`, `/ajax/*` | Карточка: JSON-LD `Product` с `offers.price` в UZS, `availability`. Sitemap `sitemap-goodsN.xml` | **MVP**. Список из sitemap, данные из JSON-LD |
| Uzum Market | `Disallow: /product/` и `/category/` для всех роботов | — | **Не парсим.** Только если будет официальный фид или партнёрская программа |
| Olcha | Товары разрешены, `/api/` запрещён | Sitemap содержит много устаревших адресов (404) | Позже, после MVP |
| Goodzone | Не проверено: у сайта просрочен SSL-сертификат | — | Позже |

Официальных публичных фидов или API для сравнения цен ни у одного магазина не нашёл. Партнёрские программы проверим перед монетизацией.

## Правила парсера
- Свой User-Agent `ArzonbekBot/1.0 (+https://arzonbek.uz/bot/)`, без маскировки под браузер.
- Перед каждым прогоном читаем robots.txt магазина и не идём по запрещённым путям.
- Один запрос в 4 секунды на магазин, кэш страниц 3 часа, полный прогон раз в 6–12 часов.
- Цену берём основную, без рассрочки.
