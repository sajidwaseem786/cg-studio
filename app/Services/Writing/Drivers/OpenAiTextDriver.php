<?php

namespace App\Services\Writing\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Live adapter: OpenAI Responses API (POST /v1/responses) with Structured Outputs (text.format json_schema, strict).
 * Verified against developers.openai.com on 22 Dec 2026 (see docs/v1.43-delivery-report.md). The key is read from the
 * server configuration only and never logged. store=false: the provider is asked not to keep the response.
 * Disabled unless config('v143.writing.live') and a key are both present — and no live call has been authorized.
 */
class OpenAiTextDriver implements TextDriver
{
    public function name(): string
    {
        return 'live';
    }

    public function live(): bool
    {
        return true;
    }

    public static function available(): bool
    {
        return (bool) config('v143.writing.live') && filled(config('services.openai.key'));
    }

    public function send(string $model, string $instructions, string $input, array $schema, int $maxOutputTokens, string $idempotencyKey): array
    {
        if (! self::available()) {
            throw new TextDriverFailed('The integrated writing assistant is not enabled on this server. Use the free external ChatGPT path.');
        }
        try {
            $res = Http::withToken((string) config('services.openai.key'))
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])   // harmless if the provider ignores it; we never retry anyway
                ->timeout((int) config('v143.writing.timeout_seconds', 240))->acceptJson()
                ->post(rtrim((string) config('services.openai.url'), '/').'/responses', [
                    'model' => $model,
                    'instructions' => $instructions,
                    'input' => [['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $input]]]],
                    'max_output_tokens' => $maxOutputTokens,
                    'store' => false,
                    'text' => ['format' => ['type' => 'json_schema', 'name' => 'cg_import', 'schema' => $schema, 'strict' => true]],
                ]);
        } catch (ConnectionException $e) {
            throw new TextDriverUncertain('The writing assistant did not answer in time.');
        }
        if ($res->status() >= 500 || $res->status() === 408) {
            throw new TextDriverUncertain('The writing assistant reported a server error; the outcome is unknown.');
        }
        if ($res->failed()) {
            throw new TextDriverFailed('The writing assistant refused the request (HTTP '.$res->status().'). Nothing was processed.');
        }
        $j = $res->json();
        $text = '';
        $refused = false;
        foreach ((array) ($j['output'] ?? []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $part) {
                if (($part['type'] ?? '') === 'output_text') {
                    $text .= (string) $part['text'];
                } elseif (($part['type'] ?? '') === 'refusal') {
                    $refused = true;
                }
            }
        }
        $status = $refused ? 'refused' : (($j['status'] ?? '') === 'completed' ? 'completed' : 'incomplete');

        return ['status' => $status, 'text' => $text, 'response_id' => $j['id'] ?? null,
            'usage' => ['input_tokens' => (int) ($j['usage']['input_tokens'] ?? 0), 'output_tokens' => (int) ($j['usage']['output_tokens'] ?? 0)]];
    }
}
