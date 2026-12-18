<?php

namespace App\Services\Ai\Providers;

use App\Services\Ai\FalException;
use App\Support\Admin\Platform;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Runware REST API (https://runware.ai/docs/models-api/introduction, read 18 Dec 2026):
 * POST https://api.runware.ai/v1 with "Authorization: Bearer <key>" and a JSON array of tasks.
 * Response: {"data": [...], "errors": [{code, message, taskUUID, retryable, ...}]}.
 * The key stays on the server (RUNWARE_API_KEY); it is never sent to the browser.
 */
class RunwareClient
{
    public static function configured(): bool
    {
        return (bool) config('cgstudio.ai.enabled') && filled(config('cgstudio.ai.runware.key')) && ! Platform::killSwitch();
    }

    /** @return array{data: array, errors: array} */
    public function send(array $tasks, int $timeout = 60): array
    {
        if (Platform::killSwitch()) {
            throw new FalException('Paid generation is temporarily stopped by the platform administrator.');
        }
        $key = config('cgstudio.ai.runware.key');
        if (! $key) {
            throw new FalException('Runware is not configured: add RUNWARE_API_KEY to the .env file.');
        }
        $res = Http::withToken($key)->acceptJson()->asJson()->timeout($timeout)->post(config('cgstudio.ai.runware.url'), $tasks);
        $json = $res->json() ?? [];
        $data = (array) ($json['data'] ?? []);
        $errors = (array) ($json['errors'] ?? []);
        if (! $res->successful() && ! $data) {
            $first = $errors[0] ?? [];
            $code = (string) ($first['code'] ?? '');
            if ($code === 'conflictTaskUUID') {
                return ['data' => [], 'errors' => $errors]; // the task already exists: the caller reconciles
            }
            $status = $res->status();
            $msg = match (true) {
                $status === 401 => 'Runware did not accept the API key. Check RUNWARE_API_KEY in the .env file.',
                $status === 402 => 'The Runware account balance is too low.',
                $status === 403 => 'The Runware API key is not allowed to make this request.',
                $status === 429 => 'Runware is busy (rate limit or model queue full). It will be tried again.',
                $status >= 500 => 'Runware had a temporary problem (HTTP '.$status.').',
                default => 'Runware rejected the request (HTTP '.$status.')',
            };
            $detail = trim((string) ($first['message'] ?? ''));
            $transient = ($first['retryable'] ?? null) === true || in_array($status, [429, 500, 502, 503], true) || $code === 'serviceOverloaded';

            throw new FalException($msg.($detail ? ' '.mb_substr($detail, 0, 300) : ''), $status, $transient);
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /** Free account check (accountManagement / getDetails). Never called automatically. */
    public function account(): array
    {
        $r = $this->send([['taskType' => 'accountManagement', 'taskUUID' => (string) \Illuminate\Support\Str::uuid(), 'operation' => 'getDetails']], 20);

        return (array) ($r['data'][0] ?? []);
    }

    public function download(string $url): string
    {
        try {
            $res = Http::timeout(300)->get($url);
        } catch (ConnectionException $e) {
            throw new FalException('The generated file could not be downloaded from Runware.', 0, true);
        }
        if (! $res->successful()) {
            throw new FalException('The generated file could not be downloaded from Runware (HTTP '.$res->status().').', $res->status(), $res->serverError());
        }

        return $res->body();
    }
}
