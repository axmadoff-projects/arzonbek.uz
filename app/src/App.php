<?php
declare(strict_types=1);

namespace App;

use App\Http\Response;
use Throwable;

/** Front controller: language, canonical URL, routing. */
final class App
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config, private ?\PDO $pdo = null)
    {
    }

    /** @param array<string,string> $server $_SERVER-like: REMOTE_ADDR, HTTP_USER_AGENT */
    public function handle(string $method, string $uri, array $server = [], array $post = [], string $rawBody = ''): Response
    {
        $req = Router::parse($uri, $this->config['default']);
        if ($req['redirect'] !== null && $method === 'GET') {
            return Response::redirect($req['redirect']);
        }
        $lang = new Lang($req['lang']);
        $view = new View($lang, $this->config);

        if ($req['lang'] === 'uz' && str_starts_with($req['path'], '/admin/')) {
            $db = $this->db();
            if ($db === null) {
                return new Response(503, 'Database is not configured', ['Content-Type' => 'text/plain; charset=utf-8']);
            }
            $auth = new Auth($this->config['storage']);
            if (PHP_SAPI !== 'cli') {
                $auth->start();
            }
            parse_str(explode('?', $uri, 2)[1] ?? '', $get);
            $res = (new Admin($db, $auth, $this->config))->handle($method, $req['path'], $get, $post, (string) ($server['REMOTE_ADDR'] ?? ''));
            $res->headers += ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store', 'X-Frame-Options' => 'DENY'];
            if (PHP_SAPI !== 'cli' && !isset($res->headers['Set-Cookie'])) {
                // Signed-in owner gets a cookie for the whole site, so the closed site is visible to them only.
                $secure = ($server['HTTPS'] ?? '') !== '' && ($server['HTTPS'] ?? '') !== 'off' ? '; Secure' : '';
                $res->headers['Set-Cookie'] = $auth->loggedIn()
                    ? 'ab_preview=' . $auth->previewToken(time()) . '; Path=/; HttpOnly; SameSite=Lax' . $secure
                    : 'ab_preview=; Path=/; Max-Age=0; HttpOnly; SameSite=Lax' . $secure;
            }
            return $res;
        }
        if ($this->isClosed() && !$this->ownerPreview($server)) {
            return $this->closed($req['path'], $lang, $view);
        }
        $router = new Router();
        $router->add('GET', '/robots\.txt', fn () => $this->robots($lang));
        $router->add('GET', '/health/', fn () => $this->health($lang));
        $db = $this->db();
        if ($db === null) {
            $router->add('GET', '/', fn () => $this->home($lang, $view));
        } else {
            parse_str(explode('?', $uri, 2)[1] ?? '', $query);
            $query = array_map(static fn ($v) => is_string($v) ? $v : '', $query);
            $repo = new Repo($db);
            $pages = new Pages($repo, $lang, $view, $this->config, $query);
            $stats = new Stats($db);
            $ip = (string) ($server['REMOTE_ADDR'] ?? '');
            $ua = (string) ($server['HTTP_USER_AGENT'] ?? '');
            $L = $lang->code;
            $router->add('GET', '/', static fn () => $pages->home());
            $router->add('GET', '/ads\.txt', static function () use ($repo, $L): ?Response {
                $t = $L === 'uz' ? ($repo->seo('ads.txt', 'uz')['body'] ?? '') : '';
                return $t !== '' ? Response::text($t . "\n") : null;
            });
            $router->add('GET', '/sitemap\.xml', static fn () => $L === 'uz' ? $pages->sitemap() : null);
            $router->add('GET', '/go/(\d+)/', static function (string $id) use ($repo, $stats, $ip, $ua, $L): ?Response {
                $o = $L === 'uz' ? $repo->offerForRedirect((int) $id) : null;
                if (!$o || !preg_match('~^https?://~', (string) $o['url'])) {
                    return null;
                }
                $stats->click((int) $o['id'], (int) $o['store_id'], $ip, $ua);
                return new Response(302, '', ['Location' => $o['url'], 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store']);
            });
            $router->add('POST', '/bot/webhook/', function () use ($db, $server, $rawBody, $L): ?Response {
                $cfg = $this->botConfig();
                if ($L !== 'uz' || $cfg === null) {
                    return null;
                }
                if (!hash_equals($cfg['secret'], (string) ($server['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
                    return new Response(403, 'forbidden', ['Content-Type' => 'text/plain']);
                }
                $update = json_decode($rawBody, true);
                if (is_array($update)) {
                    try {
                        (new Bot($db, new Telegram($cfg['token']), $this->config))->handle($update);
                    } catch (Throwable $e) {
                        error_log('arzonbek bot: ' . $e->getMessage()); // answer 200 anyway, or Telegram retries forever
                    }
                }
                return Response::text('ok');
            });
            $router->add('GET', '/brend/([a-z0-9-]{1,64})/', static fn ($slug) => $pages->brand($slug));
            $router->add('GET', '/([a-z0-9-]{1,64})/', static fn ($slug) => match ($slug) {
                Url::CHEAP[$L] => $pages->cheap(),
                Url::SEARCH[$L] => $pages->search(),
                Url::ABOUT[$L] => $pages->about(),
                default => $pages->category($slug),
            });
            $router->add('GET', '/([a-z0-9-]{1,64})/([a-z0-9-]{1,160})/', static fn ($c, $m) => $pages->model($c, $m));
        }

        $hit = $router->match($method, $req['path']);
        try {
            $res = $hit ? ($hit[0])(...$hit[1]) : null;
        } catch (Throwable $e) {
            error_log('arzonbek: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return new Response(500, 'Server error', ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        if ($res !== null && isset($stats) && $res->status === 200 && str_starts_with($res->headers['Content-Type'], 'text/html')) {
            $stats->view($ip, $ua);
        }
        return $res ?? $this->notFound($view, $lang);
    }

    /** @return array{token:string, secret:string}|null */
    public function botConfig(): ?array
    {
        $f = $this->config['storage'] . '/bot.php';
        $c = is_file($f) ? require $f : null;
        return is_array($c) && !empty($c['token']) && !empty($c['secret']) ? ['token' => (string) $c['token'], 'secret' => (string) $c['secret']] : null;
    }

    private function db(): ?\PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        if (!Db::available($this->config['storage'])) {
            return null;
        }
        try {
            return Db::get($this->config['storage']);
        } catch (Throwable $e) {
            error_log('arzonbek db: ' . $e->getMessage());
            return null;
        }
    }

    private function home(Lang $L, View $view): Response
    {
        return new Response(200, $view->render('soon', [
            'title'       => $L->t('home_title'),
            'description' => $L->t('home_desc'),
            'canonical'   => $L->url('/'),
            'alternates'  => ['uz' => '/', 'ru' => '/ru/', 'x-default' => '/'],
        ]));
    }

    /** The site is closed to everyone but the signed-in owner until storage/public.flag exists. */
    private function isClosed(): bool
    {
        return !is_file($this->config['storage'] . '/public.flag');
    }

    /** @param array<string,mixed> $server */
    private function ownerPreview(array $server): bool
    {
        parse_str(strtr((string) ($server['HTTP_COOKIE'] ?? ''), ['; ' => '&', ';' => '&']), $c);
        $t = is_string($c['ab_preview'] ?? null) ? $c['ab_preview'] : '';
        return $t !== '' && (new Auth($this->config['storage']))->previewValid($t, time());
    }

    private function closed(string $path, Lang $L, View $view): Response
    {
        $h = ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store'];
        if ($path === '/robots.txt') {
            return new Response(200, "User-agent: *\nDisallow: /\n", $h + ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $res = $this->home($L, $view);
        $res->status = 503;
        $res->headers += $h + ['Retry-After' => '86400'];
        return $res;
    }

    private function robots(Lang $L): ?Response
    {
        if ($L->code !== 'uz') {
            return null; // only /robots.txt
        }
        $body = "User-agent: *\nDisallow: /admin/\nDisallow: /go/\nDisallow: /bot/\nDisallow: /health/\n\nSitemap: {$this->config['base_url']}/sitemap.xml\n";
        return Response::text($body);
    }

    private function health(Lang $L): ?Response
    {
        if ($L->code !== 'uz') {
            return null;
        }
        $db = 'missing';
        if (Db::available($this->config['storage'])) {
            try {
                Db::get($this->config['storage'])->query('SELECT 1');
                $db = 'ok';
            } catch (Throwable) {
                $db = 'error';
            }
        }
        return Response::text(json_encode(['ok' => true, 'db' => $db]) ?: '{}', 'application/json');
    }

    private function notFound(View $view, Lang $L): Response
    {
        return new Response(404, $view->render('404', [
            'title' => $L->t('nf_title') . ' | Arzonbek', 'description' => $L->t('nf_lead'), 'robots' => 'noindex',
        ]));
    }
}
