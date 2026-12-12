<?php
declare(strict_types=1);

namespace App;

use App\Http\Response;
use PDO;
use Throwable;

/** Admin panel (/admin/): store and parser status, matching queue, categories, SEO texts, ad places, stats. */
final class Admin
{
    /** @param array<string,mixed> $config */
    public function __construct(private PDO $db, private Auth $auth, private array $config)
    {
    }

    /** @param array<string,string> $get @param array<string,mixed> $post */
    public function handle(string $method, string $path, array $get, array $post, string $ip): Response
    {
        if ($path === '/admin/login/') {
            return $this->login($method, $post, $ip);
        }
        if (!$this->auth->loggedIn()) {
            return Response::redirect('/admin/login/', 302);
        }
        if ($method === 'POST' && !$this->auth->checkCsrf($post['csrf'] ?? null)) {
            return new Response(400, 'Bad CSRF token', ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        return match (true) {
            $path === '/admin/' => $method === 'POST' ? $this->storesPost($post) : $this->dashboard(),
            $path === '/admin/queue/' => $method === 'POST' ? $this->queuePost($post) : $this->queue($get),
            $path === '/admin/categories/' => $method === 'POST' ? $this->categoriesPost($post) : $this->categories(),
            $path === '/admin/seo/' => $method === 'POST' ? $this->seoPost($post) : $this->seo($get),
            $path === '/admin/ads/' => $method === 'POST' ? $this->adsPost($post) : $this->ads(),
            $path === '/admin/logout/' && $method === 'POST' => $this->logout(),
            default => new Response(404, $this->render('Не найдено', '<p>Нет такой страницы.</p>')),
        };
    }

    private function login(string $method, array $post, string $ip): Response
    {
        $error = '';
        if (!$this->auth->hasPassword()) {
            $error = 'Пароль ещё не задан. На сервере выполните: php8.3 cron/admin-password.php';
        } elseif ($method === 'POST') {
            $r = $this->auth->login((string) ($post['password'] ?? ''), $ip);
            if ($r === true) {
                return Response::redirect('/admin/', 303);
            }
            $error = $r;
        }
        $body = '<form method="post" class="adm-login"><h1>Вход в админку</h1>'
            . ($error ? '<p class="adm-err">' . e($error) . '</p>' : '')
            . '<label>Пароль <input type="password" name="password" autocomplete="current-password" required autofocus></label><button class="btn" type="submit">Войти</button></form>';
        return new Response(200, $this->render('Вход', $body, false));
    }

    private function logout(): Response
    {
        $this->auth->logout();
        return Response::redirect('/admin/login/', 303);
    }

    private function dashboard(): Response
    {
        $q = fn (string $sql, array $a = []) => $this->all($sql, $a);
        $since = static fn (int $d) => date('Y-m-d', strtotime("-$d days"));
        $metric = function (string $m, int $days) use ($since): int {
            $st = $this->db->prepare('SELECT COALESCE(SUM(value),0) FROM stats_daily WHERE metric = ? AND day >= ?');
            $st->execute([$m, $since($days - 1)]);
            return (int) $st->fetchColumn();
        };
        $uniq = function (int $days) use ($since): int {
            $st = $this->db->prepare('SELECT COUNT(*) FROM visitors_daily WHERE day >= ?');
            $st->execute([$since($days - 1)]);
            return (int) $st->fetchColumn();
        };
        $subs = (int) $this->db->query('SELECT COUNT(*) FROM bot_users WHERE blocked = 0')->fetchColumn();
        $subsModels = (int) $this->db->query('SELECT COUNT(*) FROM subscriptions')->fetchColumn();
        $pending = (int) $this->db->query("SELECT COUNT(*) FROM offers WHERE match_status = 'pending'")->fetchColumn();
        $rows = '';
        foreach ([1 => 'Сегодня', 7 => '7 дней', 30 => '30 дней'] as $d => $label) {
            $rows .= '<tr><th>' . $label . '</th><td class="num">' . number_format($metric('views', $d), 0, '', ' ') . '</td><td class="num">' . number_format($uniq($d), 0, '', ' ') . '</td><td class="num">' . number_format($metric('clicks', $d), 0, '', ' ') . '</td></tr>';
        }
        $html = '<h1>Сводка</h1><div class="adm-kpis">'
            . '<div><b>' . $subs . '</b><span>подписчиков бота</span></div>'
            . '<div><b>' . $subsModels . '</b><span>подписок на модели</span></div>'
            . '<div><b><a href="/admin/queue/">' . $pending . '</a></b><span>в очереди сопоставления</span></div>'
            . '<div><b>' . (int) $this->db->query('SELECT COUNT(*) FROM models WHERE offers_count > 0')->fetchColumn() . '</b><span>моделей в продаже</span></div></div>'
            . '<h2>Посетители и переходы</h2><table class="adm-t"><tr><th></th><th class="num">Просмотры</th><th class="num">Посетители</th><th class="num">Переходы в магазины</th></tr>' . $rows . '</table>';

        $clicks = $q('SELECT s.name, COUNT(c.id) n FROM stores s LEFT JOIN clicks c ON c.store_id = s.id AND c.created_at >= ? GROUP BY s.id ORDER BY n DESC', [$since(29)]);
        $html .= '<h2>Переходы по магазинам, 30 дней</h2><table class="adm-t">';
        foreach ($clicks as $c) {
            $html .= '<tr><th>' . e($c['name']) . '</th><td class="num">' . (int) $c['n'] . '</td></tr>';
        }
        $html .= '</table>';

        $html .= '<h2>Магазины и парсеры</h2><form method="post">' . $this->csrfField() . '<table class="adm-t"><tr><th>Магазин</th><th>Вкл.</th><th>Последний успех</th><th>Товаров в наличии</th><th>Ошибка</th></tr>';
        foreach ($q('SELECT * FROM stores ORDER BY sort') as $s) {
            $stale = !$s['last_ok_at'] || strtotime($s['last_ok_at']) < time() - 13 * 3600;
            $html .= '<tr><th>' . e($s['name']) . '</th><td><input type="checkbox" name="enabled[]" value="' . (int) $s['id'] . '"' . ($s['enabled'] ? ' checked' : '') . '></td>'
                . '<td class="' . ($stale ? 'adm-bad' : 'adm-ok') . '">' . e($s['last_ok_at'] ?? 'никогда') . '</td><td class="num">' . (int) $s['offers_count'] . '</td><td class="adm-small">' . e((string) $s['last_error']) . '</td></tr>';
        }
        $html .= '</table><button class="btn btn-small" type="submit">Сохранить</button></form>';

        $html .= '<h2>Последние прогоны</h2><table class="adm-t"><tr><th>Магазин</th><th>Начало</th><th>Итог</th><th class="num">Запросов</th><th>Сообщение</th></tr>';
        foreach ($q('SELECT r.*, s.name FROM fetch_runs r JOIN stores s ON s.id = r.store_id ORDER BY r.id DESC LIMIT 15') as $r) {
            $html .= '<tr><td>' . e($r['name']) . '</td><td>' . e($r['started_at']) . '</td><td class="' . ($r['ok'] ? 'adm-ok' : 'adm-bad') . '">' . ($r['ok'] ? 'OK' : ($r['finished_at'] ? 'Ошибка' : 'Идёт')) . '</td><td class="num">' . (int) $r['requests'] . '</td><td class="adm-small">' . e((string) $r['message']) . '</td></tr>';
        }
        $html .= '</table>';
        return new Response(200, $this->render('Сводка', $html));
    }

    private function storesPost(array $post): Response
    {
        $on = array_map('intval', (array) ($post['enabled'] ?? []));
        foreach ($this->all('SELECT id FROM stores') as $s) {
            $this->db->prepare('UPDATE stores SET enabled = ? WHERE id = ?')->execute([in_array((int) $s['id'], $on, true) ? 1 : 0, $s['id']]);
        }
        (new Catalog($this->db))->refresh();
        return Response::redirect('/admin/', 303);
    }

    private function queue(array $get): Response
    {
        $status = in_array($get['status'] ?? '', ['pending', 'rejected', 'auto', 'manual'], true) ? $get['status'] : 'pending';
        $rows = $this->all("SELECT o.id, o.title, o.price, o.url, o.match_note, o.match_status, o.model_id, s.name store, sm.name suggested, sm.id suggested_id, m.name model
            FROM offers o JOIN stores s ON s.id = o.store_id LEFT JOIN models sm ON sm.id = o.suggested_model_id LEFT JOIN models m ON m.id = o.model_id
            WHERE o.match_status = ? ORDER BY o.in_stock DESC, o.id DESC LIMIT 200", [$status]);
        $tabs = '';
        foreach (['pending' => 'Ждут решения', 'rejected' => 'Отклонённые', 'auto' => 'Авто', 'manual' => 'Ручные'] as $k => $label) {
            $n = (int) $this->one('SELECT COUNT(*) c FROM offers WHERE match_status = ?', [$k])['c'];
            $tabs .= '<a class="chip' . ($k === $status ? ' adm-on' : '') . '" href="/admin/queue/?status=' . $k . '">' . $label . ' <span>' . $n . '</span></a>';
        }
        $html = '<h1>Сопоставление товаров</h1><p class="muted">Парсер сам связывает товары с моделями. Сюда попадают те, что похожи на существующую модель, но отличаются (5G, NFC, память). Решения отсюда парсер не меняет.</p><nav class="chips">' . $tabs . '</nav>';
        $html .= '<datalist id="models">';
        foreach ($this->all('SELECT slug, name FROM models ORDER BY name') as $m) {
            $html .= '<option value="' . e($m['slug']) . '">' . e($m['name']) . '</option>';
        }
        $html .= '</datalist><table class="adm-t"><tr><th>Товар в магазине</th><th>Цена</th><th>Сейчас</th><th>Решение</th></tr>';
        foreach ($rows as $r) {
            $now = $r['model'] ? 'Модель: ' . e($r['model']) : e((string) $r['match_note']);
            $html .= '<tr><td><a href="' . e($r['url']) . '" target="_blank" rel="noopener noreferrer">' . e($r['title']) . '</a><div class="adm-small">' . e($r['store']) . '</div></td>'
                . '<td class="num">' . ($r['price'] ? number_format((int) $r['price'], 0, '', ' ') : '—') . '</td><td class="adm-small">' . $now . '</td><td><form method="post" class="adm-dec">' . $this->csrfField()
                . '<input type="hidden" name="offer" value="' . (int) $r['id'] . '">'
                . ($r['suggested_id'] ? '<button class="btn btn-small" name="act" value="suggested">Это ' . e($r['suggested']) . '</button>' : '')
                . '<button class="btn btn-small btn-ghost" name="act" value="new">Новая модель</button>'
                . '<button class="btn btn-small btn-ghost" name="act" value="reject">Не телефон</button>'
                . '<span class="adm-pick"><input name="slug" list="models" placeholder="slug модели"><button class="btn btn-small btn-ghost" name="act" value="slug">Привязать</button></span></form></td></tr>';
        }
        $html .= '</table>' . ($rows ? '' : '<p class="empty">Пусто.</p>');
        return new Response(200, $this->render('Очередь', $html));
    }

    private function queuePost(array $post): Response
    {
        $offer = (int) ($post['offer'] ?? 0);
        $cat = new Catalog($this->db);
        switch ($post['act'] ?? '') {
            case 'suggested':
                $s = $this->one('SELECT suggested_model_id m FROM offers WHERE id = ?', [$offer]);
                if ($s && $s['m']) {
                    $cat->decide($offer, (int) $s['m']);
                }
                break;
            case 'new':
                $cat->createFromOffer($offer);
                break;
            case 'reject':
                $cat->decide($offer, null);
                break;
            case 'slug':
                $m = $this->one('SELECT id FROM models WHERE slug = ?', [trim((string) ($post['slug'] ?? ''))]);
                if ($m) {
                    $cat->decide($offer, (int) $m['id']);
                }
                break;
        }
        $cat->refresh();
        return Response::redirect('/admin/queue/', 303);
    }

    private function categories(): Response
    {
        $html = '<h1>Категории</h1><p class="muted">Адреса (slug) лучше не менять после запуска: старые ссылки перестанут работать.</p><form method="post">' . $this->csrfField() . '<table class="adm-t"><tr><th>Вкл.</th><th>Название uz</th><th>Название ru</th><th>Адрес uz</th><th>Адрес ru</th><th>Порядок</th></tr>';
        foreach ($this->all('SELECT * FROM categories ORDER BY sort') as $c) {
            $id = (int) $c['id'];
            $html .= "<tr><td><input type=\"checkbox\" name=\"c[$id][enabled]\" value=\"1\"" . ($c['enabled'] ? ' checked' : '') . '></td>';
            foreach (['name_uz', 'name_ru', 'slug_uz', 'slug_ru'] as $f) {
                $html .= "<td><input name=\"c[$id][$f]\" value=\"" . e($c[$f]) . '" required' . (str_starts_with($f, 'slug') ? ' pattern="[a-z0-9-]+"' : '') . '></td>';
            }
            $html .= "<td><input type=\"number\" name=\"c[$id][sort]\" value=\"" . (int) $c['sort'] . '" style="width:70px"></td></tr>';
        }
        $html .= '</table><button class="btn btn-small" type="submit">Сохранить</button></form><p class="muted adm-small">Новые категории (ноутбуки, телевизоры) добавятся вместе с их парсерами.</p>';
        return new Response(200, $this->render('Категории', $html));
    }

    private function categoriesPost(array $post): Response
    {
        foreach ((array) ($post['c'] ?? []) as $id => $c) {
            $slugUz = preg_replace('~[^a-z0-9-]~', '', (string) ($c['slug_uz'] ?? ''));
            $slugRu = preg_replace('~[^a-z0-9-]~', '', (string) ($c['slug_ru'] ?? ''));
            if ($slugUz === '' || $slugRu === '') {
                continue;
            }
            try {
                $this->db->prepare('UPDATE categories SET enabled = ?, name_uz = ?, name_ru = ?, slug_uz = ?, slug_ru = ?, sort = ? WHERE id = ?')
                    ->execute([!empty($c['enabled']) ? 1 : 0, trim((string) $c['name_uz']), trim((string) $c['name_ru']), $slugUz, $slugRu, (int) ($c['sort'] ?? 0), (int) $id]);
            } catch (Throwable) {
                // duplicate slug: keep the old values
            }
        }
        return Response::redirect('/admin/categories/', 303);
    }

    private function seo(array $get): Response
    {
        $keys = ['home' => 'Главная', 'cheap' => 'Дешевле сегодня'];
        foreach ($this->all('SELECT id, name_ru FROM categories') as $c) {
            $keys['category:' . $c['id']] = 'Категория: ' . $c['name_ru'];
        }
        foreach ($this->all('SELECT DISTINCT b.slug, b.name FROM brands b JOIN models m ON m.brand_id = b.id ORDER BY b.name') as $b) {
            $keys['brand:' . $b['slug']] = 'Бренд: ' . $b['name'];
        }
        $key = (string) ($get['key'] ?? 'home');
        if (preg_match('~^model:(\d+)$~', $key, $mm) && ($m = $this->one('SELECT name FROM models WHERE id = ?', [(int) $mm[1]]))) {
            $keys[$key] = 'Модель: ' . $m['name'];
        }
        if (!isset($keys[$key])) {
            $key = 'home';
        }
        $html = '<h1>SEO-тексты</h1><p class="muted">Пустое поле значит «как сгенерировано автоматически». Для модели откройте /admin/seo/?key=model:ID. Текст внизу страницы можно писать в HTML (абзацы &lt;p&gt;).</p>';
        $html .= '<form method="get" class="adm-row"><select name="key" onchange="this.form.submit()">';
        foreach ($keys as $k => $label) {
            $html .= '<option value="' . e($k) . '"' . ($k === $key ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        $html .= '</select></form><form method="post">' . $this->csrfField() . '<input type="hidden" name="key" value="' . e($key) . '"><div class="adm-two">';
        foreach (['uz' => 'Узбекский', 'ru' => 'Русский'] as $lang => $label) {
            $t = $this->one('SELECT * FROM seo_texts WHERE page_key = ? AND lang = ?', [$key, $lang]) ?? [];
            $html .= "<fieldset><legend>$label</legend>"
                . "<label>Title <input name=\"{$lang}[title]\" maxlength=\"190\" value=\"" . e($t['title'] ?? '') . '"></label>'
                . "<label>Description <textarea name=\"{$lang}[description]\" maxlength=\"300\" rows=\"3\">" . e($t['description'] ?? '') . '</textarea></label>'
                . "<label>H1 <input name=\"{$lang}[h1]\" maxlength=\"190\" value=\"" . e($t['h1'] ?? '') . '"></label>'
                . "<label>Текст внизу страницы <textarea name=\"{$lang}[body]\" rows=\"10\">" . e($t['body'] ?? '') . '</textarea></label></fieldset>';
        }
        $html .= '</div><button class="btn btn-small" type="submit">Сохранить</button></form>';
        return new Response(200, $this->render('SEO', $html));
    }

    private function seoPost(array $post): Response
    {
        $key = mb_substr((string) ($post['key'] ?? ''), 0, 100);
        foreach (['uz', 'ru'] as $lang) {
            $d = (array) ($post[$lang] ?? []);
            $vals = array_map(static fn ($f) => trim((string) ($d[$f] ?? '')) ?: null, ['title', 'description', 'h1', 'body']);
            if ($vals[3] !== null) {
                $vals[3] = self::cleanHtml($vals[3]);
            }
            $this->db->prepare('INSERT INTO seo_texts (page_key, lang, title, description, h1, body, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description), h1 = VALUES(h1), body = VALUES(body), updated_at = NOW()')
                ->execute([$key, $lang, ...$vals]);
        }
        return Response::redirect('/admin/seo/?key=' . rawurlencode($key), 303);
    }

    /** Keeps simple formatting tags only, without attributes (links keep a safe href): SEO texts are shown on public pages. */
    public static function cleanHtml(string $html): string
    {
        $html = strip_tags($html, '<p><h2><h3><ul><ol><li><strong><em><b><i><a><br>');
        return preg_replace_callback('~<(/?)(\w+)([^>]*)>~', static function (array $m): string {
            if ($m[1] === '' && strtolower($m[2]) === 'a' && preg_match('~href\s*=\s*"((?:https?://|/)[^"<>]*)"~i', $m[3], $h)) {
                return '<a href="' . htmlspecialchars($h[1], ENT_QUOTES) . '">';
            }
            return '<' . $m[1] . strtolower($m[2]) . '>';
        }, $html) ?? '';
    }

    private function ads(): Response
    {
        $html = '<h1>Рекламные места</h1><p class="muted">Вставьте код блока AdSense или Яндекс Рекламы. Запрещённые категории (кредиты, микрозаймы, азартные игры) отключаются в кабинете рекламной сети: AdSense → Блокировка рекламы → Общие категории; Яндекс → Настройки площадки → Тематики. Рассрочку и кредиты сайт сам не продвигает.</p><form method="post">' . $this->csrfField();
        foreach ($this->all('SELECT * FROM ad_slots ORDER BY slot') as $a) {
            $s = e($a['slot']);
            $html .= '<fieldset><legend>' . e($a['title']) . " ($s)</legend><label><input type=\"checkbox\" name=\"a[$s][enabled]\" value=\"1\"" . ($a['enabled'] ? ' checked' : '') . '> показывать</label>'
                . "<div class=\"adm-two\"><label>Код (uz) <textarea name=\"a[$s][code_uz]\" rows=\"5\">" . e((string) $a['code_uz']) . '</textarea></label>'
                . "<label>Код (ru), если отличается <textarea name=\"a[$s][code_ru]\" rows=\"5\">" . e((string) $a['code_ru']) . '</textarea></label></div></fieldset>';
        }
        $adsTxt = $this->one("SELECT body FROM seo_texts WHERE page_key = 'ads.txt' AND lang = 'uz'", [])['body'] ?? '';
        $html .= '<fieldset><legend>ads.txt</legend><label>Строки из кабинета AdSense / Яндекса (например <code>google.com, pub-…, DIRECT, f08c47fec0942fa0</code>). Будет доступно по адресу /ads.txt<textarea name="ads_txt" rows="4">' . e((string) $adsTxt) . '</textarea></label></fieldset>';
        $html .= '<button class="btn btn-small" type="submit">Сохранить</button></form>';
        return new Response(200, $this->render('Реклама', $html));
    }

    private function adsPost(array $post): Response
    {
        foreach ((array) ($post['a'] ?? []) as $slot => $a) {
            $this->db->prepare('UPDATE ad_slots SET enabled = ?, code_uz = ?, code_ru = ?, updated_at = NOW() WHERE slot = ?')
                ->execute([!empty($a['enabled']) ? 1 : 0, trim((string) ($a['code_uz'] ?? '')) ?: null, trim((string) ($a['code_ru'] ?? '')) ?: null, (string) $slot]);
        }
        $txt = trim(strip_tags((string) ($post['ads_txt'] ?? '')));
        $this->db->prepare("INSERT INTO seo_texts (page_key, lang, body, updated_at) VALUES ('ads.txt', 'uz', ?, NOW()) ON DUPLICATE KEY UPDATE body = VALUES(body), updated_at = NOW()")->execute([$txt !== '' ? $txt : null]);
        return Response::redirect('/admin/ads/', 303);
    }

    private function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . e($this->auth->csrf()) . '">';
    }

    private function render(string $title, string $body, bool $nav = true): string
    {
        $css = (string) @filemtime(ROOT . '/assets/css/app.css');
        $menu = $nav ? '<nav class="adm-nav"><a href="/admin/">Сводка</a><a href="/admin/queue/">Очередь</a><a href="/admin/categories/">Категории</a><a href="/admin/seo/">SEO</a><a href="/admin/ads/">Реклама</a><a href="/" target="_blank">Сайт</a>'
            . '<form method="post" action="/admin/logout/">' . $this->csrfField() . '<button type="submit">Выйти</button></form></nav>' : '';
        return '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">'
            . '<title>' . e($title) . ' · Arzonbek admin</title><link rel="stylesheet" href="/assets/css/app.css?v=' . $css . '"><link rel="stylesheet" href="/assets/css/admin.css?v=' . $css . '"></head>'
            . '<body class="adm">' . $menu . '<main class="wrap">' . $body . '</main></body></html>';
    }

    /** @return list<array<string,mixed>> */
    private function all(string $sql, array $args = []): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }

    private function one(string $sql, array $args): ?array
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st->fetch() ?: null;
    }
}
