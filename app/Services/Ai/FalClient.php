<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * fal.ai over plain HTTP (no SDK):
 * - queue: submit → poll status_url → fetch response_url; cancel via cancel_url
 *   (https://fal.ai/docs/model-apis/model-endpoints/queue — always use the URLs returned by submit);
 * - file storage: initiate an upload, PUT the bytes, use the returned file_url as an input URL;
 * - platform API: model prices (also a free way to check that the key works).
 * Errors are turned into readable FalException messages.
 */
class FalClient
{
    public static function configured(): bool
    {
        return (bool) config('cgstudio.ai.enabled') && filled(config('cgstudio.ai.fal.key')) && ! \App\Support\Admin\Platform::killSwitch();
    }

    private function http(int $timeout = 60)
    {
        $key = config('cgstudio.ai.fal.key');
        if (! $key) {
            throw new FalException('fal.ai is not configured: add FAL_KEY to the .env file.');
        }

        return Http::withHeaders(['Authorization' => 'Key '.$key, 'Accept' => 'application/json'])->timeout($timeout);
    }

    /** @return array{request_id:string,status_url:string,response_url:string,cancel_url:?string} */
    public function submit(string $model, array $input): array
    {
        // Admin Panel emergency stop: enforced by the server before any paid provider request.
        if (\App\Support\Admin\Platform::killSwitch()) {
            throw new FalException('Paid generation is temporarily stopped by the platform administrator.');
        }
        $res = $this->http()->post(rtrim(config('cgstudio.ai.fal.queue_url'), '/').'/'.$model, $input);
        if (! $res->successful() || ! $res->json('request_id')) {
            throw $this->error($res, 'fal.ai did not accept the request');
        }

        return [
            'request_id' => $res->json('request_id'),
            'status_url' => $res->json('status_url'),
            'response_url' => $res->json('response_url'),
            'cancel_url' => $res->json('cancel_url'),
        ];
    }

    /** IN_QUEUE (queue_position) | IN_PROGRESS | COMPLETED (error / error_type when the model failed). */
    public function status(string $statusUrl): array
    {
        $res = $this->http()->get($statusUrl);
        if (! $res->successful()) {
            throw $this->error($res, 'fal.ai status check failed');
        }

        return $res->json();
    }

    public function result(string $responseUrl): array
    {
        $res = $this->http(120)->get($responseUrl);
        if (! $res->successful()) {
            throw $this->error($res, 'fal.ai could not finish this request');
        }

        return $res->json();
    }

    /** Best effort: OK, CANCELLATION_REQUESTED, ALREADY_COMPLETED and NOT_FOUND are all fine for us. */
    public function cancel(string $cancelUrl): void
    {
        try {
            $this->http(20)->put($cancelUrl);
        } catch (\Throwable) {
            // the job is marked cancelled locally either way
        }
    }

    public function download(string $url): string
    {
        $res = Http::timeout(300)->get($url);
        if (! $res->successful()) {
            throw new FalException('The generated file could not be downloaded from fal.ai (HTTP '.$res->status().').', $res->status(), $res->serverError());
        }

        return $res->body();
    }

    /** Streams a result file to disk (large upscaled masters are never held in memory). */
    public function downloadTo(string $url, string $path): void
    {
        $res = Http::timeout(1800)->sink($path)->get($url);
        if (! $res->successful()) {
            @unlink($path);
            throw new FalException('The generated file could not be downloaded from fal.ai (HTTP '.$res->status().').', $res->status(), $res->serverError());
        }
    }

    /** Uploads bytes to fal.ai file storage and returns a URL that models can read. */
    public function upload(string $bytes, string $contentType, string $fileName): string
    {
        $max = (int) config('cgstudio.ai.max_storage_mb', 90) * 1024 * 1024;
        if (strlen($bytes) > $max) {
            throw new FalException("“{$fileName}” is larger than ".config('cgstudio.ai.max_storage_mb').' MB, the largest file this app uploads to fal.ai in one piece.');
        }
        $init = $this->http(30)->asJson()->post(rtrim(config('cgstudio.ai.fal.rest_url'), '/').'/storage/upload/initiate?storage_type=fal-cdn-v3',
            ['content_type' => $contentType ?: 'application/octet-stream', 'file_name' => $fileName]);
        if (! $init->successful() || ! $init->json('upload_url') || ! $init->json('file_url')) {
            throw $this->error($init, 'Uploading “'.$fileName.'” to fal.ai failed');
        }
        $put = Http::timeout(300)->withBody($bytes, $contentType ?: 'application/octet-stream')->put($init->json('upload_url'));
        if (! $put->successful()) {
            throw new FalException('Uploading “'.$fileName.'” to fal.ai failed (HTTP '.$put->status().').', $put->status(), $put->serverError());
        }

        return $init->json('file_url');
    }

    /**
     * Current prices from fal.ai's platform API (free; also proves the key works).
     *
     * @param  string[]  $endpointIds  up to 50
     * @return array<string, array{unit_price: float, unit: string, currency: string}>
     */
    public function prices(array $endpointIds): array
    {
        $res = $this->http(30)->get(rtrim(config('cgstudio.ai.fal.api_url'), '/').'/v1/models/pricing', ['endpoint_id' => implode(',', $endpointIds)]);
        if (! $res->successful()) {
            throw $this->error($res, 'fal.ai pricing check failed');
        }

        return collect($res->json('prices') ?? [])->keyBy('endpoint_id')
            ->map(fn ($p) => ['unit_price' => (float) $p['unit_price'], 'unit' => (string) ($p['unit'] ?? ''), 'currency' => (string) ($p['currency'] ?? 'USD')])->all();
    }

    /** Turns any fal.ai error response into one readable sentence. */
    public function error(Response $res, string $prefix): FalException
    {
        $status = $res->status();
        $detail = $this->detail($res);
        $message = match (true) {
            $status === 401 => 'fal.ai did not accept the API key. Check FAL_KEY in the .env file.',
            $status === 403 => 'fal.ai refused the request: the account may be out of credit or not allowed to use this model. Check billing on fal.ai.'.($detail ? " ({$detail})" : ''),
            $status === 404 => $prefix.': model or request not found on fal.ai.'.($detail ? " ({$detail})" : ''),
            $status === 422 => $prefix.': '.($detail ?: 'fal.ai rejected the input.'),
            $status === 429 => 'fal.ai is busy (too many requests). It will be tried again.',
            $status >= 500 => 'fal.ai had a temporary problem (HTTP '.$status.').'.($detail ? " {$detail}" : ''),
            default => $prefix.' (HTTP '.$status.')'.($detail ? ': '.$detail : '.'),
        };

        return new FalException($message, $status, $status === 429 || $status >= 500);
    }

    private function detail(Response $res): string
    {
        $json = $res->json();
        if (! is_array($json)) {
            return mb_substr(trim(strip_tags($res->body())), 0, 200);
        }
        $d = $json['detail'] ?? $json['error']['message'] ?? $json['error'] ?? $json['message'] ?? null;
        if (is_array($d)) {
            // Validation: [{loc: ['body', 'image_url'], msg: '...', type: '...'}]
            $d = collect(array_is_list($d) ? $d : [$d])->map(function ($e) {
                if (! is_array($e)) {
                    return (string) $e;
                }
                $field = collect($e['loc'] ?? [])->reject(fn ($l) => $l === 'body')->implode('.');
                $msg = (string) ($e['msg'] ?? $e['message'] ?? json_encode($e));
                if (($e['type'] ?? '') === 'content_policy_violation') {
                    $msg = 'blocked by the content safety filter — change the prompt or images';
                }

                return trim(($field ? "{$field}: " : '').$msg);
            })->implode('; ');
        }

        return mb_substr((string) $d, 0, 300);
    }
}
