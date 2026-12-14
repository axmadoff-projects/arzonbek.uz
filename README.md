# arzonbek.uz

Placeholder for Arzonbek: an AI helper that will compare prices of smartphones and electronics across stores in Uzbekistan. Uzbek at `/`, Russian at `/ru/`.

Plain PHP 8.3, no framework, no build. Same layout as kurstoday.uz.

- `index.php`: front controller, security headers, 404 guard
- `app/page.php`, `app/404.php`, `app/i18n.php`, `app/mascot.php` (the Arzonbek character as SVG)
- `assets/`: style, demo animation, fonts, icons, og images (cached for a year on the server: files are linked with `?v=filemtime`)
- Push to `main` deploys via `.github/workflows/deploy.yml`

Local: `php -S 127.0.0.1:8099 router.php`, tests: `php tests/run.php`.
