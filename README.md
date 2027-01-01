# arzonbek.uz

Arzonbek: phone price comparison for Uzbekistan with an AI character in a doppi. Uzbek at `/`, Russian at `/ru/`. Nothing is sold on the site: offers link to the stores.

Plain PHP 8.3, no framework, no build. Same layout as kurstoday.uz.

- `index.php`: front controller, security headers, routes, `/go/<store>/<model>/` outbound redirect (catalog URLs only), honest 404
- `app/Shop.php`: parsers (sitemap, schema.org ItemList/Product) and phone model keys; `app/Catalog.php`: merging stores, best offer, price history
- `app/Web.php`, `app/views.php`, `app/layout.php`: pages; `assets/site.css`, `assets/site.js`
- `cron/update.php`: reads stores from `app/config.php` (robots.txt respected, plain User-Agent, pauses), writes `storage/phones.json`, `storage/history.json`, thumbnails in `media/p/`
- Deploy: push to `main` -> `.github/workflows/deploy.yml` (tests, rsync, cron `# arzonbek-prices` every hour)

Stores: Texnomart (category pages, JSON-LD). Asaxiy, Mediapark, Olcha answer with a Cloudflare challenge: not read, a partner feed is needed. Uzum prices come as files too (uzum-api/<section>.json, made by tools/uzum/update.py). Mediapark phones come from a price file the owner provides (mediapark/<section>.json, e.g. mediapark/tv.json).

Local: `php -S 127.0.0.1:8099 router.php`, `php cron/update.php --limit=5`, tests: `php tests/run.php`.
