<?php
/** Admin page "Бот": connection, look, statistics, broadcast. Included by admin/index.php. */
declare(strict_types=1);

const BOT_TABS = ['setup' => 'Подключение', 'design' => 'Дизайн и тексты', 'stats' => 'Аналитика', 'post' => 'Пост о товаре', 'send' => 'Рассылка', 'channel' => 'Канал', 'chat' => 'Чат с сайта'];
const BOT_OK = ['bot-saved' => 'Бот подключён и включён. Напишите ему /start.', 'bot-bad' => 'Это не похоже на токен бота. Скопируйте его из @BotFather целиком.', 'bot-fail' => 'Telegram не принял: ',
    'ui-saved' => 'Сохранено. Напишите боту /start, чтобы увидеть.', 'img-bad' => 'Картинка не подошла: нужен PNG или JPG до 2 МБ.', 'send-bad' => 'Напишите текст на узбекском и отметьте, что проверили его.',
    'send-busy' => 'Предыдущая рассылка ещё идёт.', 'send-off' => 'Сначала подключите и включите бота.', 'send-started' => 'Рассылка запущена, итог появится здесь через пару минут.',
    'ch-saved' => 'Настройки канала сохранены.', 'ch-bad' => 'Имя канала не похоже на настоящее: нужно @имя.', 'ch-sent' => 'Опубликовано в канале.', 'ch-empty' => 'Сейчас нечего публиковать: нет подходящих товаров с качественным фото.',
    'ch-off' => 'Сначала подключите бота.', 'ch-sure' => 'Отметьте галочку подтверждения рядом с кнопкой.', 'ch-demo' => 'Пробные посты в канале. Посмотрите и при желании удалите их здесь же.', 'ch-cleared' => 'Пробные посты удалены.', 'ch-busy' => 'Канал сейчас занят публикацией, попробуйте через минуту.', 'ch-fail' => 'Telegram не принял (проверьте, что бот назначен администратором канала): ',
    'chat-saved' => 'Сохранено.', 'chat-cleared' => 'Обращения обнулены, нумерация начнётся с #1.', 'chat-topics' => 'Не все темы удалены. Дайте боту право «Удаление сообщений» и повторите. Telegram ответил: ', 'chat-reset' => 'Чат сброшен. Получите новый код и подключите группу.', 'chat-code' => 'Новый код готов: отправьте команду в группу.',
    'post-where' => 'Отметьте, куда отправить.', 'post-sent' => 'Отправлено. Пользователям бота пост уходит в течение пары минут.'];
const BOT_ERR = ['chat-topics', 'bot-bad', 'bot-fail', 'img-bad', 'send-bad', 'send-busy', 'send-off', 'ch-bad', 'ch-empty', 'ch-off', 'ch-busy', 'ch-fail', 'post-where', 'ch-sure'];

/** A POST of the bot page. @return array{string,string}|null [tab, message key] */
function bot_action(string $act, array $config, Store $store, callable $log): ?array
{
    $dir = $config['storage'];
    $file = "$dir/tgbot.json";
    $set = Bot::settings($dir);
    $why = fn(array $r) => mb_substr((string) ($r['description'] ?? ''), 0, 160);
    if ($act === 'bot-token') {
        $t = trim((string) ($_POST['token'] ?? ''));
        if (!preg_match('~^\d{5,15}:[A-Za-z0-9_-]{30,60}$~', $t)) return ['setup', 'bot-bad'];
        $me = Bot::api($t, 'getMe');
        $secret = bin2hex(random_bytes(24));
        $r = !empty($me['ok']) ? Bot::setup($t, $config['site_url'], $secret, Bot::ui($dir)) : $me;
        if (empty($r['ok'])) return ['setup', 'bot-fail|' . $why($r)];
        file_put_contents($file, json_encode(['token' => $t, 'username' => (string) ($me['result']['username'] ?? ''), 'secret' => $secret, 'enabled' => true]), LOCK_EX);
        @chmod($file, 0600);
        $log('Бот подключён: @' . ($me['result']['username'] ?? ''));
        return ['setup', 'bot-saved'];
    }
    if ($act === 'bot-on' || $act === 'bot-off' || $act === 'bot-del') {
        if ($set['token'] !== '') {
            if ($act === 'bot-del') { Bot::api($set['token'], 'deleteWebhook'); @unlink($file); }
            else { $set['enabled'] = $act === 'bot-on'; file_put_contents($file, json_encode($set), LOCK_EX); }
            $log(['bot-on' => 'Бот включён', 'bot-off' => 'Бот выключен', 'bot-del' => 'Токен бота удалён'][$act]);
        }
        return ['setup', 'saved'];
    }
    if ($act === 'bot-chat-code' || $act === 'bot-chat-save' || $act === 'bot-chat-reset' || $act === 'bot-chat-clear') {
        require_once __DIR__ . '/../app/Support.php';
        if ($act === 'bot-chat-reset') {
            if (empty($_POST['sure'])) return ['chat', 'ch-sure'];
            Support::reset($dir);
            $log('Чат с сайта: сброшен');
            return ['chat', 'chat-reset'];
        }
        if ($act === 'bot-chat-clear') {
            if (empty($_POST['sure'])) return ['chat', 'ch-sure'];
            if (!empty($_POST['topics']) && $set['token'] !== '') {
                $why = (new Support($dir, fn(string $m, array $p) => Bot::api($set['token'], $m, $p)))->deleteTopics();
                // Nothing is forgotten while topics remain, so that the button can be pressed again.
                if ($why !== '') return ['chat', 'chat-topics|' . mb_substr($why, 0, 160)];
            }
            Support::clear($dir);
            $log('Чат с сайта: обращения обнулены' . (empty($_POST['topics']) ? '' : ', темы удалены'));
            return ['chat', 'chat-cleared'];
        }
        $s = Support::settings($dir);
        if ($act === 'bot-chat-code') $s['bind_code'] = strtoupper(bin2hex(random_bytes(4)));
        if ($act === 'bot-chat-save') $s['on'] = !empty($_POST['on']);
        Support::save($dir, $s);
        $log(['bot-chat-code' => 'Чат с сайта: новый код группы', 'bot-chat-save' => 'Чат с сайта: настройки сохранены'][$act]);
        return ['chat', $act === 'bot-chat-code' ? 'chat-code' : 'chat-saved'];
    }
    if ($act === 'bot-ui') {
        $text = fn(string $f, int $max) => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$f] ?? ''))), 0, $max);
        $ui = ['design' => (string) ($_POST['design'] ?? ''), 'color' => (string) ($_POST['color'] ?? ''), 'tab' => in_array($_POST['tab'] ?? '', ['deals', 'catalog', 'compare', 'watch'], true) ? $_POST['tab'] : 'deals',
            'welcome_uz' => $text('welcome_uz', 900), 'welcome_ru' => $text('welcome_ru', 900), 'about' => $text('about', 512), 'short' => $text('short', 120), 'title_uz' => $text('title_uz', 60), 'title_ru' => $text('title_ru', 60),
            'buttons' => array_values(array_intersect(array_keys(Bot::BUTTONS), (array) ($_POST['buttons'] ?? []))),
            'photo' => !empty($_POST['photo']), 'colors' => !empty($_POST['colors']), 'min_drop' => max(1000, min(100000000, (int) preg_replace('~\D~', '', (string) ($_POST['min_drop'] ?? '10000'))))];
        $f = $_FILES['banner'] ?? null;
        $img = null;
        if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            $info = $f['error'] === UPLOAD_ERR_OK && $f['size'] <= 2 * 1024 * 1024 ? @getimagesize($f['tmp_name']) : false;
            $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'][$info[2] ?? 0] ?? '';
            if ($ext === '' || $info[0] > 4000 || $info[1] > 4000) return ['design', 'img-bad'];
            $img = [$f['tmp_name'], $ext];
        }
        if ($img || !empty($_POST['banner_reset'])) foreach (['png', 'jpg'] as $x) @unlink(__DIR__ . "/../media/tg/banner.$x");
        if ($img) {
            @mkdir(__DIR__ . '/../media/tg', 0755, true);
            if (!move_uploaded_file($img[0], __DIR__ . "/../media/tg/banner.{$img[1]}")) return ['design', 'img-bad'];
        }
        file_put_contents("$dir/tgui.json", json_encode($ui, JSON_UNESCAPED_UNICODE), LOCK_EX);
        $log('Бот: дизайн «' . (Bot::DESIGNS[$ui['design']][0] ?? '') . '», тексты и кнопки сохранены');
        // The menu button and the description live in Telegram.
        if ($set['token'] !== '') {
            $r = Bot::setup($set['token'], $config['site_url'], $set['secret'], Bot::ui($dir));
            if (empty($r['ok'])) return ['design', 'bot-fail|' . $why($r)];
        }
        return ['design', 'ui-saved'];
    }
    if ($act === 'bot-send') {
        $text = fn(string $f) => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$f] ?? ''))), 0, 900);
        if ($text('uz') === '' || empty($_POST['sure'])) return ['send', 'send-bad'];
        if ($set['token'] === '' || !$set['enabled']) return ['send', 'send-off'];
        $cur = $store->load('tg_broadcast') ?? [];
        if (($cur['state'] ?? '') === 'run' && time() - $cur['at'] < 3600) return ['send', 'send-busy'];
        $store->save(['uz' => $text('uz'), 'ru' => $text('ru'), 'button' => in_array($_POST['button'] ?? '', ['', 'deals', 'app'], true) ? $_POST['button'] : '', 'state' => 'run', 'sent' => 0, 'failed' => 0, 'at' => time()], 'tg_broadcast');
        $log('Бот: рассылка «' . mb_substr($text('uz'), 0, 60) . '»');
        bot_send_start($dir);
        return ['send', 'send-started'];
    }
    if ($act === 'bot-post') {
        $key = preg_match('~^[a-z0-9-]{1,90}$~', (string) ($_POST['k'] ?? '')) ? $_POST['k'] : '';
        $note = mb_substr(trim(str_replace("\r", '', (string) ($_POST['note'] ?? ''))), 0, 300);
        $toChannel = !empty($_POST['to_channel']);
        $toUsers = !empty($_POST['to_users']);
        if (!$toChannel && !$toUsers) return ['post', 'post-where'];
        if ($set['token'] === '' || ($toUsers && !$set['enabled'])) return ['post', 'send-off'];
        W::boot($config, 'ru');
        if (!($p = W::product($key))) return ['post', 'ch-empty'];
        $cur = $store->load('tg_broadcast') ?? [];
        if ($toUsers && ($cur['state'] ?? '') === 'run' && time() - $cur['at'] < 3600) return ['post', 'send-busy'];
        $bot = $set['enabled'] && $set['username'] !== '' ? 'https://t.me/' . $set['username'] : '';
        if ($toChannel) {
            if (!($lock = Channel::lock($dir))) return ['post', 'ch-busy'];
            $state = $store->load('tgchannel_state') ?? [];
            $err = Channel::post('product', Channel::settings($dir), $state, $bot, fn(string $m, array $a) => Bot::api($set['token'], $m, $a), $key, 0, $note, isset(Channel::STYLES[$_POST['style'] ?? '']) ? $_POST['style'] : 'card');
            $store->save($state, 'tgchannel_state');
            W::$lang = 'ru';
            if ($err !== '') return ['post', 'ch-fail|' . mb_substr($err, 0, 160)];
        }
        $label = trim($p['name'] . ' ' . W::size($p));
        if ($toUsers) {
            $store->save(['product' => $key, 'note' => $note, 'uz' => "Пост о товаре: $label", 'ru' => '', 'button' => '', 'state' => 'run', 'sent' => 0, 'failed' => 0, 'at' => time()], 'tg_broadcast');
            bot_send_start($dir);
        }
        $log("Пост о товаре «$label»: " . implode(' и ', array_filter([$toChannel ? 'канал' : '', $toUsers ? 'пользователи бота' : ''])));
        return ['post', 'post-sent'];
    }
    if ($act === 'bot-ch') {
        $chat = trim((string) ($_POST['chat'] ?? ''));
        if (!preg_match('~^@[A-Za-z][A-Za-z0-9_]{3,31}$~', $chat)) return ['channel', 'ch-bad'];
        $style = fn(string $type) => isset(Channel::STYLES[$_POST['style'][$type] ?? '']) ? $_POST['style'][$type] : 'card';
        $time = fn(string $f, string $type) => preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', (string) ($_POST[$f][$type] ?? '')) ? $_POST[$f][$type] : '';
        $posts = [];
        foreach (array_keys(Channel::TYPES) as $type) $posts[$type] = [!empty($_POST['on'][$type]), $time('t1', $type), $time('t2', $type), $style($type)];
        file_put_contents("$dir/tgchannel.json", json_encode(['chat' => $chat, 'enabled' => !empty($_POST['enabled']), 'posts' => $posts, 'drops' => !empty($_POST['on']['drop'])]), LOCK_EX);
        // "Опубликовать сейчас" is in the same form: what is on the screen is saved first, then sent.
        $now = (string) ($_POST['now'] ?? '');
        if ($now === '') {
            $log('Канал: настройки сохранены, автопосты ' . (!empty($_POST['enabled']) ? 'включены' : 'выключены'));
            return ['channel', 'ch-saved'];
        }
        if (!isset(Channel::TYPES[$now]) || $now === 'drop') return ['channel', 'ch-empty'];
        if (empty($_POST['sure'][$now])) return ['channel', 'ch-sure'];
        if ($set['token'] === '') return ['channel', 'ch-off'];
        if (!($lock = Channel::lock($dir))) return ['channel', 'ch-busy'];
        W::boot($config, 'uz');
        $state = $store->load('tgchannel_state') ?? [];
        $err = Channel::post($now, Channel::settings($dir), $state, $set['enabled'] && $set['username'] !== '' ? 'https://t.me/' . $set['username'] : '', fn(string $m, array $p) => Bot::api($set['token'], $m, $p), null, 0, '', $posts[$now][3]);
        $store->save($state, 'tgchannel_state');
        W::$lang = 'ru';
        if ($err === '') $log('Канал: опубликовано «' . Channel::TYPES[$now] . '»');
        return ['channel', $err === '' ? 'ch-sent' : ($err === 'empty' ? 'ch-empty' : 'ch-fail|' . mb_substr($err, 0, 160))];
    }
    if ($act === 'bot-demo' || $act === 'bot-demo-del') {
        if ($set['token'] === '') return ['channel', 'ch-off'];
        if (!($lock = Channel::lock($dir))) return ['channel', 'ch-busy'];
        W::boot($config, 'uz');
        set_time_limit(180);
        $state = $store->load('tgchannel_state') ?? [];
        $send = fn(string $m, array $p) => Bot::api($set['token'], $m, $p);
        $err = '';
        if ($act === 'bot-demo') $err = Channel::demo(Channel::settings($dir), $state, $set['enabled'] && $set['username'] !== '' ? 'https://t.me/' . $set['username'] : '', $send, ($_POST['which'] ?? '') === 'all');
        else Channel::clearDemo(Channel::settings($dir), $state, $send);
        $store->save($state, 'tgchannel_state');
        W::$lang = 'ru';
        $log($act === 'bot-demo' ? 'Канал: пробные посты отправлены' : 'Канал: пробные посты удалены');
        return ['channel', $err !== '' ? 'ch-fail|' . mb_substr($err, 0, 160) : ($act === 'bot-demo' ? 'ch-demo' : 'ch-cleared')];
    }
    if ($act === 'bot-now') {
        $type = (string) ($_POST['post'] ?? '');
        if ($set['token'] === '') return ['channel', 'ch-off'];
        if (!isset(Channel::TYPES[$type]) || $type === 'drop') return ['channel', 'ch-empty'];
        if (!($lock = Channel::lock($dir))) return ['channel', 'ch-busy'];
        W::boot($config, 'ru');
        $state = $store->load('tgchannel_state') ?? [];
        $err = Channel::post($type, Channel::settings($dir), $state, $set['enabled'] && $set['username'] !== '' ? 'https://t.me/' . $set['username'] : '', fn(string $m, array $p) => Bot::api($set['token'], $m, $p));
        $store->save($state, 'tgchannel_state');
        W::$lang = 'ru';
        if ($err === '') $log('Канал: опубликовано «' . Channel::TYPES[$type] . '»');
        return ['channel', $err === '' ? 'ch-sent' : ($err === 'empty' ? 'ch-empty' : 'ch-fail|' . mb_substr($err, 0, 160))];
    }
    return null;
}

function bot_send_start(string $dir): void
{
    $php = PHP_BINARY && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : (is_executable('/usr/bin/php8.3') ? '/usr/bin/php8.3' : 'php');
    @exec(escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . '/../cron/bot-send.php') . ' >> ' . escapeshellarg("$dir/cron.log") . ' 2>&1 &');
}

function bot_page(array $config, Store $store, ?PDO $pdo, string $csrfToken, callable $name, callable $plink): string
{
    $e = 'a_e';
    $set = Bot::settings($config['storage']);
    $has = $set['token'] !== '';
    $tab = isset(BOT_TABS[$_GET['t'] ?? '']) ? $_GET['t'] : 'setup';
    $csrf = '<input type="hidden" name="csrf" value="' . a_e($csrfToken) . '">';
    $rows = fn(string $sql, array $a = []) => $pdo ? (function () use ($pdo, $sql, $a) { $st = $pdo->prepare($sql); $st->execute($a); return $st->fetchAll(PDO::FETCH_ASSOC); })() : [];
    $n = fn(string $sql, array $a = []) => (int) (array_values($rows($sql, $a)[0] ?? [0])[0] ?? 0);
    $h = '<nav class="tabs" aria-label="Разделы бота">';
    foreach (BOT_TABS as $k => $label) $h .= '<a href="/admin/?p=bot&amp;t=' . $k . '"' . ($k === $tab ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    $h .= '</nav>';
    $day = fn(int $back) => (new DateTimeImmutable("-$back days", new DateTimeZone('Asia/Tashkent')))->format('Y-m-d');

    if ($tab === 'setup') {
        $h .= '<div class="tiles">'
            . a_tile('Состояние', $has ? ($set['enabled'] ? 'Включён' : 'Выключен') : 'Не подключён', null, $has ? '@' . $set['username'] : 'нужен токен')
            . a_tile('Пользователей', a_n($n('SELECT COUNT(*) FROM tg_users')))
            . a_tile('Подписок на цену', a_n($n('SELECT COUNT(*) FROM tg_subs')))
            . '</div><section class="card"><h2>Подключение</h2>'
            . '<p class="muted small">1. В Telegram откройте @BotFather, отправьте /newbot и придумайте имя. 2. Скопируйте токен и вставьте сюда. Токен хранится на сервере и обратно не показывается.</p>'
            . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="bot-token"><label>' . ($has ? 'Заменить токен' : 'Токен бота') . '<input type="password" name="token" autocomplete="off" spellcheck="false" required></label><p><button class="btn btn--blue">Подключить</button></p></form>'
            . ($has ? '<form method="post" class="row">' . $csrf . '<a class="btn" href="https://t.me/' . a_e($set['username']) . '" target="_blank" rel="noopener">Открыть бота ↗</a>'
                . ($set['enabled'] ? '<button class="btn" name="act" value="bot-off">Выключить</button>' : '<button class="btn btn--blue" name="act" value="bot-on">Включить</button>')
                . '<button class="btn btn--red" name="act" value="bot-del">Удалить токен</button></form>'
                . '<h3>В @BotFather</h3><p class="muted small">1. /mybots → ваш бот → Bot Settings → Configure Mini App → Enable, адрес <code>' . a_e(rtrim($config['site_url'], '/')) . '/tg/</code> (кнопка «Открыть приложение» в профиле).<br>2. Edit Bot → Edit Description Picture: <a href="' . a_e(Bot::banner()[1]) . '" download>картинка</a>.<br>3. Edit Bot → Edit Botpic: <a href="/assets/icon-p-512.png" download>аватар</a>.</p>' : '')
            . '</section>';
    }

    if ($tab === 'chat') {
        require_once __DIR__ . '/../app/Support.php';
        $s = Support::settings($config['storage']);
        $form = fn(string $act, string $body) => '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="' . $act . '">' . $body . '</form>';
        $h .= '<div class="tiles">'
            . a_tile('Группа', $s['chat_id'] ? $s['chat_title'] ?: 'подключена' : 'Не подключена', null, $s['chat_id'] ? 'сообщения приходят туда' : 'подключите по шагам ниже')
            . a_tile('Темы в группе', !$s['chat_id'] ? '—' : ($s['forum'] ? 'Включены' : 'Выключены'), null, $s['forum'] ? 'каждый посетитель отдельно' : 'нужно включить')
            . a_tile('Чат на сайте', Support::on($config['storage']) && $has ? 'Работает' : 'Не работает', null, $s['on'] ? 'включён' : 'выключен переключателем')
            . '</div>'
            . ($s['error'] !== '' ? '<p class="msg msg--bad">Последнее сообщение не дошло в тему: ' . a_e($s['error']) . '. Проверьте, что бот администратор группы с правом «Управление темами».</p>' : '')
            . '<div class="cols cols--2"><section class="card"><h2>Комнаты в Telegram</h2>';
        if (!$has) {
            $h .= '<p class="muted">Сначала подключите бота на вкладке «Подключение».</p>';
        } else {
            $h .= '<ol><li>В Telegram создайте группу только для себя и операторов.</li><li>В настройках группы включите «Темы».</li>'
                . '<li>Добавьте @' . a_e($set['username']) . ' администратором с правом «Управление темами».</li>'
                . '<li>' . ($s['bind_code'] !== '' ? 'Отправьте в группу: <code>/bind ' . a_e($s['bind_code']) . '</code>, потом обновите эту страницу.' : 'Нажмите кнопку ниже и отправьте в группу команду, которая появится.') . '</li></ol>'
                . '<p class="muted">Реакция на сообщение посетителя (👀, 👍) покажет ему «прочитано», реакция ✍ покажет «печатает». Ваш ответ отмечает всё прочитанным.</p>'
                . $form('bot-chat-code', '<p><button class="btn btn--blue">' . ($s['chat_id'] ? 'Подключить другую группу' : 'Получить код') . '</button></p>');
        }
        $h .= '</section><section class="card"><h2>Показ на сайте</h2>'
            . $form('bot-chat-save', '<label class="chk"><input type="checkbox" name="on" value="1"' . ($s['on'] ? ' checked' : '') . '> Отправлять сообщения помощника в группу</label><p><button class="btn btn--blue">Сохранить</button></p>')
            . '</section></div>';
        $h .= '<div class="cols cols--2"><section class="card"><h2>Проверка соединения</h2>';
        if (!empty($_GET['check']) && $has) {
            $sup = new Support($config['storage'], fn(string $m, array $p) => Bot::api($set['token'], $m, $p));
            $sup->hook($config['site_url'], $set['secret']);
            $h .= '<ul class="checks">';
            foreach ($sup->diagnose($config['site_url']) as [$ok, $what, $detail]) $h .= '<li>' . a_status($ok ? 'good' : 'bad', $what) . ' <span class="muted">' . a_e($detail) . '</span></li>';
            $h .= '</ul>';
        } else {
            $h .= '<p class="muted">Проверит бота, связь с сайтом, группу, темы и права. Сообщения в группу не отправляются.</p>';
        }
        $h .= ($has ? '<p><a class="btn btn--blue" href="/admin/?p=bot&amp;t=chat&amp;check=1">Проверить соединение</a></p>' : '')
            . '</section><section class="card"><h2>Сброс</h2><p class="muted">Обнулить: удалит переписку на сайте и начнёт нумерацию с #1, группа останется подключённой.</p>'
            . $form('bot-chat-clear', '<label class="chk"><input type="checkbox" name="sure" value="1" required> Да, удалить все обращения</label><label class="chk"><input type="checkbox" name="topics" value="1"> Удалить и темы в Telegram со всей перепиской (боту нужно право «Удаление сообщений»)</label><p><button class="btn btn--red">Обнулить обращения</button></p>')
            . '<p class="muted">Сбросить полностью: то же самое и ещё отключит группу. Бот останется.</p>'
            . $form('bot-chat-reset', '<label class="chk"><input type="checkbox" name="sure" value="1" required> Да, сбросить чат</label><p><button class="btn btn--red">Сбросить полностью</button></p>')
            . '</section></div>';
    }

    if ($tab === 'design') {
        $ui = Bot::ui($config['storage']);
        $radio = fn(string $f, string $v, string $label, string $note = '') => '<label class="chk"><input type="radio" name="' . $f . '" value="' . $v . '"' . ($ui[$f] === $v ? ' checked' : '') . '> <b>' . a_e($label) . '</b>' . ($note ? '&nbsp;<span class="muted">' . a_e($note) . '</span>' : '') . '</label>';
        $check = fn(string $f, bool $on, string $label, string $value = '1') => '<label class="chk"><input type="checkbox" name="' . $f . '" value="' . $value . '"' . ($on ? ' checked' : '') . '> ' . a_e($label) . '</label>';
        $area = fn(string $f, string $label, int $max, string $hint) => '<label>' . a_e($label) . '<textarea name="' . $f . '" rows="4" maxlength="' . $max . '" placeholder="' . a_e($hint) . '">' . a_e($ui[$f]) . '</textarea></label>';
        $input = fn(string $f, string $label, string $hint) => '<label>' . a_e($label) . '<input type="text" name="' . $f . '" maxlength="60" value="' . a_e((string) $ui[$f]) . '" placeholder="' . a_e($hint) . '"></label>';
        $h .= '<form method="post" enctype="multipart/form-data">' . $csrf . '<input type="hidden" name="act" value="bot-ui"><div class="cols cols--2">';
        $h .= '<section class="card form"><h2>Вид бота</h2><fieldset class="form"><legend>Дизайн</legend>';
        foreach (Bot::DESIGNS as $k => [$label, $note]) $h .= $radio('design', $k, $label, $note);
        $h .= '</fieldset><fieldset class="form"><legend>Кнопки в меню</legend>';
        foreach (Bot::BUTTONS as $k => $label) $h .= $check('buttons[]', in_array($k, $ui['buttons'], true), $label, $k);
        $h .= '<p class="muted small">В обычном боте есть только «Выгодные цены», «Каталог» и «Мои подписки». Кнопка языка есть всегда.</p></fieldset>'
            . $check('photo', (bool) $ui['photo'], 'Картинка в приветствии') . $check('colors', (bool) $ui['colors'], 'Цветные кнопки')
            . '<label>Картинка (PNG или JPG, 640×360)<input type="file" name="banner" accept="image/png,image/jpeg"></label>'
            . '<img src="' . a_e(Bot::banner()[1]) . '?v=' . filemtime(Bot::banner()[0]) . '" alt="Текущая картинка" style="max-width:100%;border-radius:12px">'
            . $check('banner_reset', false, 'Вернуть стандартную картинку') . '</section>';
        $h .= '<section class="card form"><h2>Тексты</h2><p class="muted small">Пустое поле: стандартный текст. {stores} заменится на число магазинов.</p>'
            . $area('welcome_uz', 'Приветствие после /start, узбекский', 900, 'Men Arzonbek! … {stores} ta do‘kon')
            . $area('welcome_ru', 'Приветствие после /start, русский', 900, 'Я Arzonbek! …')
            . $area('about', '«Что умеет этот бот» (до /start)', 512, 'Qimmatga olmang! …')
            . '<label>Короткое описание в профиле<input type="text" name="short" maxlength="120" value="' . a_e((string) $ui['short']) . '"></label>'
            . '<label>Уведомлять, если цена упала хотя бы на, сум<input class="num" type="text" inputmode="numeric" name="min_drop" value="' . (int) $ui['min_drop'] . '"></label>'
            . '<h3>Мини-приложение</h3><fieldset class="form"><legend>Цвет</legend>';
        foreach (Bot::COLORS as $k => [$label]) $h .= $radio('color', $k, $label);
        $h .= '</fieldset><label>Первый экран<select name="tab">';
        foreach (['deals' => 'Выгодные цены', 'catalog' => 'Каталог', 'compare' => 'Сравнение', 'watch' => 'Подписки'] as $k => $label) $h .= '<option value="' . $k . '"' . ($ui['tab'] === $k ? ' selected' : '') . '>' . $label . '</option>';
        $h .= '</select></label>' . $input('title_uz', 'Заголовок первого экрана, узбекский', 'Hozir eng katta narx farqi') . $input('title_ru', 'Заголовок, русский', 'Где сейчас самая большая разница') . '</section></div>'
            . '<p><button class="btn btn--blue">Сохранить</button></p></form>';
    }

    if ($tab === 'stats') {
        $from = $day(29);
        $by = [];
        foreach ($rows('SELECT type, COUNT(*) n, COUNT(DISTINCT chat) u FROM tg_events WHERE day >= ? GROUP BY type', [$from]) as $r) $by[$r['type']] = [(int) $r['n'], (int) $r['u']];
        $c = fn(string $t, int $i = 0) => $by[$t][$i] ?? 0;
        $active = fn(int $d) => $n('SELECT COUNT(DISTINCT chat) FROM tg_events WHERE chat <> 0 AND day >= ?', [$day($d)]);
        $series = [];
        for ($i = 29; $i >= 0; $i--) $series[$day($i)] = 0;
        foreach ($rows('SELECT day, COUNT(DISTINCT chat) n FROM tg_events WHERE chat <> 0 AND day >= ? GROUP BY day', [$from]) as $r) $series[$r['day']] = (int) $r['n'];
        $new = array_fill_keys(array_keys($series), 0);
        foreach ($rows('SELECT ts FROM tg_users WHERE ts >= ?', [strtotime($from . ' 00:00 Asia/Tashkent')]) as $r) {
            $d = (new DateTimeImmutable('@' . $r['ts']))->setTimezone(new DateTimeZone('Asia/Tashkent'))->format('Y-m-d');
            if (isset($new[$d])) $new[$d]++;
        }
        $lang = [];
        foreach ($rows('SELECT lang, COUNT(*) n FROM tg_users GROUP BY lang') as $r) $lang[$r['lang'] === 'ru' ? 'Русский' : 'O‘zbekcha'] = (int) $r['n'];
        $h .= '<div class="tiles">'
            . a_tile('Пользователей всего', a_n($n('SELECT COUNT(*) FROM tg_users')), null, 'новых за 30 дней: ' . a_n(array_sum($new)))
            . a_tile('Активных сегодня', a_n($active(0)), null, 'за 7 дней: ' . a_n($active(6)) . ', за 30: ' . a_n($active(29)))
            . a_tile('Поисков за 30 дней', a_n($c('search') + $c('miss')), null, 'без результата: ' . a_n($c('miss')))
            . a_tile('Открыто карточек', a_n($c('card')), null, 'людей: ' . a_n($c('card', 1)))
            . a_tile('Подписок сейчас', a_n($n('SELECT COUNT(*) FROM tg_subs')), null, 'уведомлений за 30 дней: ' . a_n($c('alert')))
            . a_tile('Переходов в магазины', a_n($c('go')), null, 'из бота и приложения')
            . '</div>';
        $chart = fn(string $title, array $data, string $unit) => '<section class="card card--wide"><h2>' . $title . ' <small>30 дней</small></h2><div class="scrollx">' . a_columns($data, $unit) . '</div>'
            . a_table(['День', $unit], array_map(fn($d, $v) => [a_day($d), $v], array_keys($data), $data), 'Таблица по дням') . '</section>';
        $h .= '<div class="cols">' . $chart('Активные по дням', $series, 'Людей') . '</div><div class="cols">' . $chart('Новые по дням', $new, 'Новых') . '</div>';
        $h .= '<div class="cols cols--2"><section class="card"><h2>Путь человека <small>людей за 30 дней</small></h2>'
            . a_hbars(array_filter(['Нажали Start' => $c('start', 1), 'Искали' => $n("SELECT COUNT(DISTINCT chat) FROM tg_events WHERE type IN ('search','miss') AND day >= ?", [$from]), 'Открыли карточку' => $c('card', 1), 'Открыли приложение' => $c('app', 1), 'Подписались на цену' => $c('watch', 1)]))
            . '</section><section class="card"><h2>Язык</h2>' . a_hbars($lang) . '</section></div>';
        $queries = function (string $type) use ($rows, $from) {
            $out = [];
            foreach ($rows('SELECT LOWER(q) q, COUNT(*) n FROM tg_events WHERE type = ? AND day >= ? GROUP BY LOWER(q) ORDER BY n DESC LIMIT 15', [$type, $from]) as $r) $out[$r['q']] = (int) $r['n'];
            return $out;
        };
        $models = function (string $sql, array $a = []) use ($rows, $name, $plink) {
            $top = []; $links = [];
            foreach ($rows($sql, $a) as $r) { $top[$name($r['pkey'])] = (int) $r['n']; $links[$name($r['pkey'])] = $plink($r['pkey']); }
            return a_hbars($top, $links);
        };
        $h .= '<div class="cols cols--2"><section class="card"><h2>Что ищут</h2>' . a_hbars($queries('search')) . '</section><section class="card"><h2>Искали и не нашли</h2>' . a_hbars($queries('miss')) . '</section>'
            . '<section class="card"><h2>Что открывают</h2>' . $models("SELECT pkey, COUNT(*) n FROM tg_events WHERE type = 'card' AND day >= ? GROUP BY pkey ORDER BY n DESC LIMIT 15", [$from]) . '</section>'
            . '<section class="card"><h2>За чем следят</h2>' . $models('SELECT pkey, COUNT(*) n FROM tg_subs GROUP BY pkey ORDER BY n DESC LIMIT 15') . '</section></div>';
    }

    if ($tab === 'post') {
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
        $key = preg_match('~^[a-z0-9-]{1,90}$~', (string) ($_GET['k'] ?? '')) ? $_GET['k'] : '';
        $note = is_string($_GET['note'] ?? null) ? mb_substr(trim($_GET['note']), 0, 300) : '';
        $hidden = '<input type="hidden" name="p" value="bot"><input type="hidden" name="t" value="post">';
        $h .= '<section class="card"><h2>Выберите товар</h2><form class="row" method="get">' . $hidden
            . '<input class="inp" type="search" name="q" value="' . a_e($q) . '" placeholder="Например: iphone 17 pro max" aria-label="Название товара" required><button class="btn btn--blue">Найти</button></form>';
        if ($q !== '') {
            $found = Search::find($pdo, W::$cats, $q, 12);
            $h .= $found ? '<ul class="plain">' : '<p class="empty">Ничего не нашлось.</p>';
            foreach ($found as $r) $h .= '<li><a href="/admin/?p=bot&amp;t=post&amp;k=' . a_e($r['key']) . '">' . a_e($name($r['key'])) . '</a> <span class="muted">от ' . a_n($r['low']) . ' сум, магазинов: ' . (int) $r['stores'] . '</span></li>';
            $h .= $found ? '</ul>' : '';
        }
        $h .= '</section>';
        $ch = Channel::settings($config['storage']);
        W::$lang = 'uz';
        $post = $key !== '' ? Channel::compose('product', [], $has ? 'https://t.me/' . $set['username'] : '', $key, 0, $note) : null;
        W::$lang = 'ru';
        if ($post) {
            $users = $n('SELECT COUNT(*) FROM tg_users');
            require_once __DIR__ . '/../app/Card.php';
            $style = isset(Channel::STYLES[$_GET['style'] ?? '']) ? $_GET['style'] : 'card';
            $jpg = $style === 'card' || $style === 'light' ? Card::render($post['card'], $style) : null;
            $h .= '<div class="cols cols--2"><section class="card"><h2>Предпросмотр</h2><div class="tgpost">';
            if ($jpg !== null) $h .= '<img class="tgcard" src="data:image/jpeg;base64,' . base64_encode($jpg) . '" alt="Картинка поста">';
            elseif ($style !== 'text') foreach ($post['photos'] as $src) $h .= '<img src="' . a_e($src) . '" alt="">';
            // Built by Channel: only b and a tags, everything else is escaped.
            $h .= '<p>' . nl2br($post['text']) . '</p>';
            foreach ($post['rows'] as $row) foreach ($row as $b) $h .= '<a class="tgpost__btn" href="' . a_e($b['url']) . '" target="_blank" rel="noopener">' . a_e($b['text']) . '</a>';
            $h .= '</div></section><section class="card"><h2>Отправка</h2>'
                . '<form class="form" method="get">' . $hidden . '<input type="hidden" name="k" value="' . a_e($key) . '">'
                . '<label>Ваш текст под ценами (по желанию)<textarea name="note" rows="4" maxlength="300" placeholder="Masalan: Chegirma hafta oxirigacha.">' . a_e($note) . '</textarea></label>'
                . '<label>Вид поста в канале<select name="style">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($k === $style ? ' selected' : '') . '>' . $l . '</option>', array_keys(Channel::STYLES), Channel::STYLES)) . '</select></label>'
                . '<p><button class="btn">Показать в предпросмотре</button></p></form>'
                . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="bot-post"><input type="hidden" name="k" value="' . a_e($key) . '"><input type="hidden" name="note" value="' . a_e($note) . '"><input type="hidden" name="style" value="' . $style . '">'
                . '<label class="chk"><input type="checkbox" name="to_channel" value="1" checked> В канал ' . a_e($ch['chat']) . '</label>'
                . '<label class="chk"><input type="checkbox" name="to_users" value="1"> Всем пользователям бота (' . a_n($users) . ')</label>'
                . '<label class="chk"><input type="checkbox" required> Я проверил предпросмотр, отправить</label>'
                . '<p class="muted small">Отменить после отправки нельзя. Уходит то, что в предпросмотре. Пользователям бота пост идёт с обычным фото.</p>'
                . '<p><button class="btn btn--blue"' . ($has ? '' : ' disabled') . '>Отправить</button></p></form></section></div>';
        } elseif ($key !== '') $h .= '<p class="empty">Такой модели нет в каталоге, или у неё нет качественного фото: пост без него не отправляется.</p>';
    }

    if ($tab === 'send') {
        $last = $store->load('tg_broadcast');
        $users = $n('SELECT COUNT(*) FROM tg_users');
        $h .= '<section class="card"><h2>Сообщение всем пользователям бота <small>' . a_n($users) . '</small></h2>'
            . '<p class="muted small">Уйдёт всем, кто писал боту. Отменить после отправки нельзя. Частые рассылки приводят к тому, что бота блокируют.</p>'
            . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="bot-send">'
            . '<label>Текст на узбекском<textarea name="uz" rows="4" maxlength="900" required></textarea></label>'
            . '<label>Текст на русском (пусто: русскоязычные получат узбекский)<textarea name="ru" rows="4" maxlength="900"></textarea></label>'
            . '<label>Кнопка под сообщением<select name="button"><option value="">Без кнопки</option><option value="deals">Выгодные цены</option><option value="app">Открыть приложение</option></select></label>'
            . '<label class="chk"><input type="checkbox" name="sure" value="1" required> Я проверил текст, отправить ' . a_n($users) . ' людям</label>'
            . '<p><button class="btn btn--blue">Отправить</button></p></form></section>';
        if ($last) $h .= '<section class="card"><h2>Последняя рассылка ' . a_status($last['state'] === 'done' ? 'good' : 'warn', $last['state'] === 'done' ? 'отправлена' : 'идёт') . '</h2><p>' . nl2br(a_e($last['uz'])) . '</p>'
            . '<p class="muted small">' . date('d.m H:i', (int) $last['at']) . ' · доставлено: ' . a_n((int) $last['sent']) . ' · не дошло: ' . a_n((int) $last['failed']) . '</p></section>';
    }
    if ($tab === 'channel') {
        $ch = Channel::settings($config['storage']);
        $state = $store->load('tgchannel_state') ?? [];
        $types = array_diff_key(Channel::TYPES, ['drop' => 1]);
        $check = fn(string $f, bool $on, string $label) => '<label class="chk"><input type="checkbox" name="' . $f . '" value="1"' . ($on ? ' checked' : '') . '> ' . a_e($label) . '</label>';
        require_once __DIR__ . '/../app/Card.php';
        $pick = function (string $type, string $cur) {
            $o = '<label>Вид поста<select name="style[' . $type . ']">';
            foreach (Channel::STYLES as $k => $label) $o .= '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $label . '</option>';
            return $o . '</select></label>';
        };
        // Built by Channel: only b, s and a tags, everything from stores is escaped.
        $preview = function (array $post, string $style) {
            $o = '<div class="tgpost pv pv--' . $style . '">';
            if (($style === 'card' || $style === 'light') && ($jpg = Card::render($post['card'], $style)) !== null) $o .= '<img class="tgcard" src="data:image/jpeg;base64,' . base64_encode($jpg) . '" alt="Картинка поста">';
            elseif ($style !== 'text') foreach ($post['photos'] as $src) $o .= '<img class="tgphoto" src="' . a_e($src) . '" alt="" loading="lazy">';
            $o .= '<p>' . nl2br($post['text']) . '</p>';
            foreach ($post['rows'] as $row) foreach ($row as $b) $o .= '<span class="tgpost__btn">' . a_e($b['text']) . '</span>';
            if (isset($post['poll'])) $o .= '<p class="muted small">Опрос: ' . a_e($post['poll']['question'] . ' ' . implode(' / ', $post['poll']['options'])) . '</p>';
            return $o . '</div>';
        };
        if (!Card::ready()) $h .= '<p class="note note--bad">На этом сервере нельзя рисовать картинки: виды «Карточка» уйдут как «Фото и текст».</p>';
        $h .= '<form method="post" id="chf">' . $csrf . '<input type="hidden" name="act" value="bot-ch">'
            // The first button of a form is the one the Enter key presses: saving, never publishing.
            . '<button class="sr" tabindex="-1" aria-hidden="true">Сохранить</button>'
            . '<section class="card"><h2>Автопосты ' . a_status($ch['enabled'] && $has ? 'good' : 'warn', $ch['enabled'] && $has ? 'включены' : 'выключены') . '</h2>'
            . '<p class="muted small">Отметьте, какие посты выходят сами, задайте время (ташкентское) и вид, потом сохраните.</p><div class="row">'
            . $check('enabled', (bool) $ch['enabled'], 'Публиковать по расписанию')
            . '<label>Канал <input class="inp" type="text" name="chat" value="' . a_e($ch['chat']) . '" required></label>'
            . '<button class="btn btn--blue">Сохранить</button></div></section><div class="cols cols--3">';
        W::$lang = 'uz';
        foreach (Channel::TYPES as $type => $label) {
            [$on, $t1, $t2, $style] = $ch['posts'][$type];
            if ($type === 'drop') $on = (bool) $ch['drops'];
            $post = $type === 'drop' ? null : Channel::compose($type, $state, $has ? 'https://t.me/' . $set['username'] : '');
            $h .= '<section class="card form var"><h2>' . $label . '</h2>' . $check("on[$type]", $on, 'В автопосты');
            if ($type === 'drop') {
                $h .= '<p class="muted small">Выходит сам, когда цена в том же магазине упала на 5% и больше, не чаще раза в день, с 9 до 22.</p>' . $pick($type, $style) . '</section>';
                continue;
            }
            $h .= '<div class="row"><label>Время <input class="inp" type="time" name="t1[' . $type . ']" value="' . a_e($t1) . '"></label><label>Ещё раз <input class="inp" type="time" name="t2[' . $type . ']" value="' . a_e($t2) . '"></label></div>' . $pick($type, $style);
            if (!$post) { $h .= '<p class="muted small">Сейчас нет подходящих товаров с качественным фото.</p></section>'; continue; }
            foreach (array_keys(Channel::STYLES) as $k) $h .= $preview($post, $k);
            $h .= '<label class="chk"><input type="checkbox" name="sure[' . $type . ']" value="1"> Отправить в ' . a_e($ch['chat']) . ' сейчас</label>'
                . '<p><button class="btn btn--sm" name="now" value="' . $type . '"' . ($has ? '' : ' disabled') . '>Опубликовать</button></p></section>';
        }
        W::$lang = 'ru';
        $h .= '</div></form>';
        $h .= '<div class="cols cols--2"><section class="card"><h2>Пробная отправка</h2><p class="muted small">Отправит в ' . a_e($ch['chat']) . ' примеры постов, чтобы посмотреть, как они выглядят. Их увидят все подписчики. Потом их можно удалить одной кнопкой.</p>'
            . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="bot-demo">'
            . '<label>Что отправить<select name="which"><option value="chosen">Выбранные виды (5 постов)</option><option value="all">Все виды всех постов (20 постов)</option></select></label>'
            . '<label class="chk"><input type="checkbox" required> Отправить в канал</label><p><button class="btn btn--blue"' . ($has ? '' : ' disabled') . '>Отправить все посты</button></p></form>'
            . (!empty($state['demo']) ? '<form method="post">' . $csrf . '<button class="btn btn--red" name="act" value="bot-demo-del">Удалить пробные посты из канала</button></form>' : '') . '</section>';
        $h .= '<section class="card"><h2>История <small>последние 30</small></h2>';
        foreach ($state['log'] ?? [] as $l) $h .= '<p class="small">' . a_status($l['error'] === '' ? 'good' : 'bad', date('d.m H:i', $l['at']) . ' · ' . (Channel::TYPES[$l['type']] ?? $l['type'])) . '<br><span class="muted">' . a_e($l['error'] ?: $l['text']) . '</span></p>';
        $h .= empty($state['log']) ? '<p class="muted small">Пока ничего не публиковалось.</p></section></div>' : '</section></div>';
    }
    return $h;
}
