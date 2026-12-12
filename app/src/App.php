<?php
declare(strict_types=1);

namespace App;

use App\Http\Response;
use Throwable;

/** Front controller: language, canonical URL, routing. */
final class App
{
    /** @param array<string,mixed> $config */
    public function __construct(private array $config)
    {
    }

    public function handle(string $method, string $uri): Response
    {
        $req = Router::parse($uri, $this->config['default']);
        if ($req['redirect'] !== null && $method === 'GET') {
            return Response::redirect($req['redirect']);
        }
        $lang = new Lang($req['lang']);
        $view = new View($lang, $this->config);

        $router = new Router();
        $router->add('GET', '/', fn () => $this->home($lang, $view));
        $router->add('GET', '/robots\.txt', fn () => $this->robots($lang));
        $router->add('GET', '/health/', fn () => $this->health($lang));

        $hit = $router->match($method, $req['path']);
        try {
            $res = $hit ? ($hit[0])(...$hit[1]) : null;
        } catch (Throwable $e) {
            error_log('arzonbek: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return new Response(500, 'Server error', ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        return $res ?? $this->notFound($view, $lang);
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
