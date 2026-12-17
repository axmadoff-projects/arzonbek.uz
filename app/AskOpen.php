<?php
/**
 * Free-tier assistant providers behind an OpenAI-compatible chat API (Gemini, Groq, OpenRouter),
 * with the same catalog tools and the same answer shape as AskClaude. Needs Guzzle from app/vendor.
 */
declare(strict_types=1);

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;

final class AskOpen
{
    private const ROUNDS = 4;

    /** API key for a provider, written by the admin form. */
    private static function key(string $storage, string $p): string
    {
        $j = json_decode((string) @file_get_contents(Assistant::keyFile($storage, $p)), true);
        return is_array($j) ? trim((string) ($j['key'] ?? '')) : '';
    }

    private static function http(float $timeout): ?GuzzleClient
    {
        if (!is_file(__DIR__ . '/vendor/autoload.php')) return null;
        require_once __DIR__ . '/vendor/autoload.php';
        return new GuzzleClient(['timeout' => $timeout, 'connect_timeout' => 8]);
    }

    private static function headers(string $key): array
    {
        return ['Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json', 'HTTP-Referer' => 'https://arzonbek.uz', 'X-Title' => 'Arzonbek'];
    }

    /** Short error code for a failed HTTP call; the provider's own message goes to the PHP log only. */
    private static function fail(Throwable $e): string
    {
        if ($e instanceof ConnectException) return 'network';
        if ($e instanceof RequestException && $e->getResponse()) {
            $code = $e->getResponse()->getStatusCode();
            error_log('arzonbek assistant (open): HTTP ' . $code . ' ' . mb_substr((string) $e->getResponse()->getBody(), 0, 400));
            return match (true) { $code === 401 || $code === 403 => 'auth', $code === 429 => 'busy', default => 'api:' . $code };
        }
        error_log('arzonbek assistant (open): ' . $e->getMessage());
        return 'fail';
    }

    /**
     * One answer, same contract as AskClaude::answer. $messages: history plus the new question (role/content strings).
     * Free tiers cost nothing here, so cost stays 0.
     */
    public static function answer(array $config, ?PDO $pdo, array $messages, string $p, string $model, ?GuzzleClient $http = null): array
    {
        $out = ['ok' => false, 'answer' => '', 'error' => '', 'tools' => [], 'tin' => 0, 'tout' => 0, 'cost' => 0];
        $key = self::key($config['storage'], $p);
        $base = Assistant::PROVIDERS[$p]['base'] ?? '';
        $http ??= self::http(30.0);
        if ($key === '' || $base === '' || $model === '') { $out['error'] = 'nokey'; return $out; }
        if (!$http) { $out['error'] = 'fail'; return $out; }
        $msgs = array_merge([['role' => 'system', 'content' => Assistant::system($config)]], $messages);
        $tools = Assistant::openTools($config);
        try {
            for ($round = 0; $round <= self::ROUNDS; $round++) {
                $body = ['model' => $model, 'messages' => $msgs, 'tools' => $tools, 'tool_choice' => $round === self::ROUNDS ? 'none' : 'auto', 'max_tokens' => 1500, 'temperature' => 0.3];
                $res = json_decode((string) $http->post($base . 'chat/completions', ['headers' => self::headers($key), 'json' => $body])->getBody(), true);
                if (!is_array($res)) { $out['error'] = 'fail'; return $out; }
                $out['tin'] += (int) ($res['usage']['prompt_tokens'] ?? 0);
                $out['tout'] += (int) ($res['usage']['completion_tokens'] ?? 0);
                $msg = $res['choices'][0]['message'] ?? null;
                if (!is_array($msg)) { $out['error'] = 'empty'; return $out; }
                $calls = is_array($msg['tool_calls'] ?? null) ? $msg['tool_calls'] : [];
                if (!$calls) {
                    $out['answer'] = is_string($msg['content'] ?? null) ? $msg['content'] : '';
                    $out['ok'] = trim($out['answer']) !== '';
                    if (!$out['ok']) $out['error'] = ($res['choices'][0]['finish_reason'] ?? '') === 'content_filter' ? 'refusal' : 'empty';
                    return $out;
                }
                // The provider's message goes back as it came (Gemini keeps its thought signatures in it).
                $msgs[] = ['role' => 'assistant'] + $msg;
                foreach ($calls as $c) {
                    $name = (string) ($c['function']['name'] ?? '');
                    $args = json_decode((string) ($c['function']['arguments'] ?? '{}'), true);
                    $out['tools'][] = $name;
                    $msgs[] = ['role' => 'tool', 'tool_call_id' => (string) ($c['id'] ?? ''), 'name' => $name, 'content' => Assistant::run($name, is_array($args) ? $args : [], $config, $pdo)];
                }
            }
            $out['error'] = 'rounds';
        } catch (Throwable $e) {
            $out['error'] = self::fail($e);
        }
        return $out;
    }

    /**
     * Chat models the key can use, for the admin picker. OpenRouter: only ":free" models.
     * @return array{models: list<string>, error: string}
     */
    public static function models(string $storage, string $p, ?GuzzleClient $http = null): array
    {
        $key = self::key($storage, $p);
        $base = Assistant::PROVIDERS[$p]['base'] ?? '';
        $http ??= self::http(15.0);
        if ($key === '' || $base === '') return ['models' => [], 'error' => 'ключ не сохранён'];
        if (!$http) return ['models' => [], 'error' => 'нет библиотеки Guzzle на сервере (composer install)'];
        try {
            $j = json_decode((string) $http->get($base . 'models', ['headers' => self::headers($key)])->getBody(), true);
        } catch (Throwable $e) {
            return ['models' => [], 'error' => self::why(self::fail($e))];
        }
        $ids = [];
        foreach ((array) ($j['data'] ?? []) as $m) {
            $id = preg_replace('~^models/~', '', (string) ($m['id'] ?? ''));
            if ($id === '' || preg_match('~embed|imagen|image|tts|audio|live|veo|aqa|whisper|guard|transcri|vision-only|moderation~i', $id)) continue;
            if ($p === 'openrouter' && !str_ends_with($id, ':free')) continue;
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        return ['models' => $ids, 'error' => $ids ? '' : 'список моделей пуст'];
    }

    /** Admin "check" button: one tiny request with tools, as the site sends them. '' when it works. */
    public static function check(array $config, string $p, string $model, ?GuzzleClient $http = null): string
    {
        if ($model === '') return 'модель не выбрана';
        $r = self::answer($config, null, [['role' => 'user', 'content' => 'Salom! Bitta jumla bilan javob ber: sen kimsan?']], $p, $model, $http);
        return $r['ok'] ? '' : self::why($r['error']);
    }

    public static function why(string $err): string
    {
        return match (true) {
            $err === 'auth' => 'ключ не принят или модель недоступна для этого ключа',
            $err === 'busy' => 'лимит бесплатного тарифа исчерпан, попробуйте позже',
            $err === 'network' => 'нет связи с сервером провайдера',
            $err === 'nokey' => 'ключ не сохранён',
            str_starts_with($err, 'api:') => 'провайдер ответил ошибкой ' . substr($err, 4) . ' (возможно, модель не поддерживает инструменты или недоступна в регионе)',
            default => 'ошибка: ' . $err,
        };
    }
}
