# arzonbek.uz

Placeholder for Arzonbek: an AI helper that will compare prices of smartphones and electronics across stores in Uzbekistan. Uzbek at `/`, Russian at `/ru/`.

Plain PHP 8.3, no framework, no build. Same layout as kurstoday.uz.

- `index.php`: front controller, security headers, 404 guard
- `app/page.php`, `app/404.php`, `app/i18n.php`, `app/mascot.php` (the Arzonbek character as SVG)
- `assets/`: style, demo animation, fonts, icons, og images (cached for a year on the server: files are linked with `?v=filemtime`)
- Push to `main` deploys via `.github/workflows/deploy.yml`

Local: `php -S 127.0.0.1:8099 router.php`, tests: `php tests/run.php`.

## Design preview

`/preview/` and `/ru/preview/`: the "showroom" design (home, phones, product, compare) with demo data and `noindex`.
Code: `app/preview/`, `assets/preview.css`, `assets/preview.js`, `assets/preview/`.
Store names are fictitious on purpose: do not put real store names next to made-up prices.
To go live: connect real data, route `/` and `/ru/` to these pages, drop `noindex`.
