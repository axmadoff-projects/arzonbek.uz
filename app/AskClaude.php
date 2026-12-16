<?php
/** Calls Claude with the catalog tools (Messages API, manual tool loop). Needs app/vendor (composer install). */
declare(strict_types=1);

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\ToolUseBlock;
use GuzzleHttp\Client as GuzzleClient;

final class AskClaude
{
    private const ROUNDS = 4;

    /** API key from storage/anthropic.json, written by the admin form. */
    private static function key(string $storage): string
    {
        $j = json_decode((string) @file_get_contents(rtrim($storage, '/') . '/anthropic.json'), true);
        return is_array($j) ? trim((string) ($j['key'] ?? '')) : '';
    }

    private static function client(string $storage, float $timeout = 25.0): ?Client
    {
        $key = self::key($storage);
        if ($key === '' || !is_file(__DIR__ . '/vendor/autoload.php')) return null;
        require_once __DIR__ . '/vendor/autoload.php';
        return new Client(apiKey: $key, requestOptions: ['transporter' => new GuzzleClient(['timeout' => $timeout]), 'maxRetries' => 1]);
    }

    /**
     * One answer. $messages: earlier turns (Assistant::history) plus the new question last.
     * @return array{ok: bool, answer: string, error: string, tools: list<string>, tin: int, tout: int, cost: int}
     */
    public static function answer(array $config, ?PDO $pdo, array $messages): array
    {
        $out = ['ok' => false, 'answer' => '', 'error' => '', 'tools' => [], 'tin' => 0, 'tout' => 0, 'cost' => 0];
        $client = self::client($config['storage']);
        if (!$client) { $out['error'] = 'nokey'; return $out; }
        $system = Assistant::system($config);
        $tools = Assistant::tools($config);
        try {
            for ($round = 0; $round <= self::ROUNDS; $round++) {
                $last = $round === self::ROUNDS;
                $res = $client->messages->create(
                    model: Assistant::MODEL,
                    maxTokens: 2048,
                    system: $system,
                    messages: $messages,
                    tools: $tools,
                    toolChoice: $last ? ['type' => 'none'] : ['type' => 'auto'],
                    outputConfig: ['effort' => 'low'],
                );
                $out['tin'] += $res->usage->inputTokens;
                $out['tout'] += $res->usage->outputTokens;
                $out['cost'] += Assistant::cost($res->usage->inputTokens, $res->usage->outputTokens, (int) ($res->usage->cacheReadInputTokens ?? 0));
                if ($res->stopReason === 'refusal') { $out['error'] = 'refusal'; return $out; }
                if ($res->stopReason !== 'tool_use') {
                    foreach ($res->content as $block) if ($block->type === 'text') $out['answer'] .= $block->text;
                    $out['ok'] = trim($out['answer']) !== '';
                    if (!$out['ok']) $out['error'] = 'empty';
                    return $out;
                }
                $results = [];
                foreach ($res->content as $block) {
                    if ($block instanceof ToolUseBlock) {
                        $out['tools'][] = $block->name;
                        $results[] = ['type' => 'tool_result', 'toolUseID' => $block->id, 'content' => Assistant::run($block->name, (array) $block->input, $config, $pdo)];
                    }
                }
                $messages[] = ['role' => 'assistant', 'content' => $res->content];
                $messages[] = ['role' => 'user', 'content' => $results];
            }
            $out['error'] = 'rounds';
        } catch (AuthenticationException) {
            $out['error'] = 'auth';
        } catch (RateLimitException) {
            $out['error'] = 'busy';
        } catch (APIStatusException $e) {
            $out['error'] = 'api:' . $e->getType();
        } catch (APIConnectionException) {
            $out['error'] = 'network';
        } catch (Throwable $e) {
            $out['error'] = 'fail';
            error_log('arzonbek assistant: ' . $e->getMessage());
        }
        return $out;
    }

    /** Admin "check key" button: one tiny request. Returns '' when the key works, else a short reason. */
    public static function check(string $storage): string
    {
        $client = self::client($storage, 15.0);
        if (!$client) return self::key($storage) === '' ? 'ключ не сохранён' : 'нет библиотеки Anthropic на сервере (composer install)';
        try {
            $client->messages->create(model: Assistant::MODEL, maxTokens: 64, messages: [['role' => 'user', 'content' => 'Say OK']], outputConfig: ['effort' => 'low']);
            return '';
        } catch (AuthenticationException) {
            return 'ключ не принят (неверный или отозван)';
        } catch (APIStatusException $e) {
            return 'ошибка API: ' . $e->getType();
        } catch (APIConnectionException) {
            return 'нет связи с api.anthropic.com';
        } catch (Throwable $e) {
            return 'ошибка: ' . mb_substr($e->getMessage(), 0, 120);
        }
    }
}
