<?php

namespace App\Services\Writing;

use App\Models\Activity;
use App\Models\AiTextOperation;
use App\Models\GenerationQuote;
use App\Models\PreparedImport;
use App\Models\Project;
use App\Models\User;
use App\Services\CoinWallet;
use App\Services\Generation\QuoteService;
use App\Services\Screenplay\ScreenplayRecognizer;
use App\Services\Writing\Drivers\TextDriver;
use App\Services\Writing\Drivers\TextDriverFailed;
use App\Services\Writing\Drivers\TextDriverUncertain;
use App\Support\Coins;
use App\Support\ProviderText;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.43 §05 integrated path: Insert is free and separate; Quote → Confirm & Send is the only paid action.
 * The quote covers the exact operation, prompt, source revision, settings, model and attachments (input hash) and a
 * maximum in CG Coins; any change or expiry invalidates it. Confirm rechecks permission and balance, reserves once,
 * sends ONE idempotent request and reconciles the actual usage (charge ≤ reserve, remainder released). Timeouts and
 * unknown outcomes are never retried automatically: the reserve is held until an administrator reconciles it.
 * A valid result opens the same review preview as the free paths; it can never approve or release anything.
 */
class WritingAssistant
{
    public function __construct(private TextDriver $driver, private QuoteService $quotes, private ProductionPreparer $preparer) {}

    public function driver(): TextDriver
    {
        return $this->driver;
    }

    public static function modelKey(): string
    {
        return (string) config('v143.writing.model_key', 'openai/responses');
    }

    public static function modelConfig(): array
    {
        return (array) (config('cgstudio.ai.text_models')[self::modelKey()] ?? []);
    }

    /** Maximum provider cost (USD, server-side only) for a prompt: input estimate + the full output allowance. */
    public static function estimateUsd(string $prompt): ?float
    {
        $p = self::modelConfig()['prices'] ?? [];
        if (! is_numeric($p['input'] ?? null) || ! is_numeric($p['output'] ?? null)) {
            return null;
        }
        $in = (int) ceil(mb_strlen($prompt) / max(1, (int) config('v143.writing.chars_per_token', 3)));
        $out = (int) config('v143.writing.max_output_tokens', 32000);

        return round($in * (float) $p['input'] / 1e6 + $out * (float) $p['output'] / 1e6, 4);
    }

    /**
     * V1.43 owner authorization (22 Dec 2026): an enforceable USD cap, not an estimate. Byte-level tokenizers never
     * produce more tokens than UTF-8 bytes, so the byte length of everything sent (instructions, input, the output
     * schema) plus a fixed framing allowance is a hard upper bound on billed input tokens. The output allowance
     * (max_output_tokens, which the provider applies to all generated tokens) is then lowered until the worst case fits.
     *
     * @return array{ok:bool, reason:?string, input_bound:int, max_output_tokens:int, worst_usd:?float, prices:array}
     */
    public static function hardCap(string $instructions, string $input, float $capUsd): array
    {
        $p = self::modelConfig()['prices'] ?? [];
        $bound = strlen($instructions) + strlen($input) + strlen((string) json_encode(ImportContract::jsonSchema())) + 512;
        $r = ['ok' => false, 'reason' => null, 'input_bound' => $bound, 'max_output_tokens' => 0, 'worst_usd' => null, 'prices' => $p];
        if (! is_numeric($p['input'] ?? null) || ! is_numeric($p['output'] ?? null) || (float) $p['output'] <= 0) {
            return ['reason' => 'No admin price for the text model.'] + $r;
        }
        $left = $capUsd - $bound * (float) $p['input'] / 1e6;
        $maxOut = (int) min((int) config('v143.writing.max_output_tokens', 32000), floor($left * 1e6 / (float) $p['output']));
        if ($maxOut < 1000) {
            return ['reason' => 'The cap leaves fewer than 1000 output tokens — too small for a structured breakdown.', 'max_output_tokens' => max(0, $maxOut)] + $r;
        }
        $worst = $bound * (float) $p['input'] / 1e6 + $maxOut * (float) $p['output'] / 1e6;

        return ['ok' => $worst <= $capUsd, 'reason' => $worst <= $capUsd ? null : 'Worst case exceeds the cap.', 'max_output_tokens' => $maxOut,
            'worst_usd' => round($worst, 6)] + $r;
    }

    public static function actualUsd(array $usage): ?float
    {
        $p = self::modelConfig()['prices'] ?? [];
        if (! is_numeric($p['input'] ?? null) || ! is_numeric($p['output'] ?? null)) {
            return null;
        }

        return round(($usage['input_tokens'] ?? 0) * (float) $p['input'] / 1e6 + ($usage['output_tokens'] ?? 0) * (float) $p['output'] / 1e6, 4);
    }

    /** The exact inputs a quote is bound to. */
    public static function inputs(string $operation, string $prompt, array $pins, int $sourceRevision): array
    {
        return ['operation' => $operation, 'prompt' => hash('sha256', $prompt), 'source_revision' => $sourceRevision,
            'model' => self::modelConfig()['model'] ?? null, 'max_output_tokens' => (int) config('v143.writing.max_output_tokens'),
            'attachments' => $pins['attachments'] ?? [], 'template' => $pins['template'] ?? null, 'schema' => ImportContract::version()];
    }

    public function quote(User $user, Project $project, string $operation, string $prompt, array $inputs): GenerationQuote
    {
        abort_unless($user->can('update', $project), 403);
        if (! in_array($operation, ['create', 'analyse', 'suggest'], true)) {
            throw new RuntimeException('Unknown writing operation.');
        }
        $usd = self::estimateUsd($prompt);
        $cfg = self::modelConfig();

        return $this->quotes->issue($user, $project, 'writing.'.$operation, self::modelKey(), $inputs, $usd, $usd === null ? null : QuoteService::coins($usd, $cfg));
    }

    /**
     * Confirm & Send. Returns the operation (and, when the result is valid, its preparation preview).
     * A repeated call with the same idempotency key returns the first operation — never a second request or charge.
     */
    public function send(User $user, Project $project, ?string $quoteId, string $operation, string $instructions, string $input, array $inputs, string $idempotencyKey, ?string $source = null, array $pins = []): AiTextOperation
    {
        abort_unless($user->can('update', $project), 403);
        $key = 'w143:'.$user->id.':'.substr(preg_replace('/[^A-Za-z0-9:_-]/', '', $idempotencyKey), 0, 64);
        if ($existing = AiTextOperation::where('idempotency_key', $key)->first()) {
            return $existing;
        }
        $pending = GenerationQuote::whereKey($quoteId)->where('user_id', $user->id)->first();
        if ($pending && $pending->coins > CoinWallet::balance($user)) {
            throw new RuntimeException('Not enough CG Coins for this request ('.Coins::labelCoins($pending->coins).' needed). Nothing was charged.');
        }
        $quote = $this->quotes->redeem($quoteId, $user, 'writing.'.$operation, self::modelKey(), $inputs);
        $split = CoinWallet::reserve($user, (int) $quote->coins, 'Writing assistant · '.$operation, $project);
        if ($split === null) {
            throw new RuntimeException('Not enough CG Coins for this request. Nothing was charged.');
        }
        try {
            $op = AiTextOperation::create(['user_id' => $user->id, 'project_id' => $project->id, 'quote_id' => $quote->id, 'idempotency_key' => $key,
                'driver' => $this->driver->name(), 'model' => (string) (self::modelConfig()['model'] ?? self::modelKey()), 'operation' => $operation,
                'input_hash' => $quote->input_hash, 'status' => 'reserved', 'reserved_coins' => (int) $quote->coins, 'reserve_split' => $split,
                'usd_estimate' => $quote->usd]);
        } catch (UniqueConstraintViolationException) {
            CoinWallet::release($user, $split, 'Writing assistant · duplicate request', $project);

            return AiTextOperation::where('idempotency_key', $key)->firstOrFail();
        }
        $op->update(['status' => 'sent', 'sent_at' => now()]);
        try {
            $result = $this->driver->send($op->model, $instructions, $input, ImportContract::jsonSchema(), (int) config('v143.writing.max_output_tokens'), $key);
        } catch (TextDriverUncertain $e) {
            $op->update(['status' => 'uncertain', 'error' => ProviderText::neutral($e->getMessage()).' The coins stay reserved until an administrator reconciles this request — it is never retried automatically.']);
            Activity::log($project, 'writing.uncertain', 'Writing assistant result not confirmed — reserve held for reconciliation');

            return $op;
        } catch (TextDriverFailed $e) {
            $this->closeWith($op, 'failed', 0, [], ProviderText::neutral($e->getMessage()));

            return $op;
        }

        return $this->complete($op, $result, $source, $pins);
    }

    /** Records a provider result once (a duplicate callback finds the operation already closed and changes nothing). */
    public function complete(AiTextOperation $op, array $result, ?string $source = null, array $pins = []): AiTextOperation
    {
        $done = DB::transaction(function () use ($op, $result) {
            $o = AiTextOperation::whereKey($op->id)->lockForUpdate()->first();
            if (! in_array($o->status, ['sent', 'uncertain'], true)) {
                return null;
            }
            $usd = self::actualUsd($result['usage'] ?? []);
            $charge = min($o->reserved_coins, max($usd > 0 ? 1 : 0, (int) (Coins::of($usd) ?? $o->reserved_coins)));
            $status = match ($result['status'] ?? 'incomplete') { 'completed' => 'completed', 'refused' => 'failed', default => 'partial' };
            $this->settle($o, $charge);
            $o->update(['status' => $status, 'charged_coins' => $charge, 'usd_actual' => $usd, 'usage' => $result['usage'] ?? null,
                'provider_response_id' => $result['response_id'] ?? null, 'output' => (string) ($result['text'] ?? ''), 'finished_at' => now(),
                'error' => $status === 'partial' ? 'The answer was cut off before the end. Only the used part was charged; nothing is retried automatically.'
                    : ($status === 'failed' ? 'The writing assistant declined this request.' : null)]);

            return $o;
        });
        $op = $op->fresh();
        if (! $done || $op->status !== 'completed') {
            return $op;
        }
        return $this->importOutput($op, $source, $pins);
    }

    /**
     * Same validation and review pipeline as the free paths. Also used to re-import an already paid, stored answer
     * after a validation fix (cgstudio:writing-reimport): no request, no coins, never a resubmission.
     */
    public function importOutput(AiTextOperation $op, ?string $source = null, array $pins = []): AiTextOperation
    {
        if ($op->status !== 'completed' || $op->prepared_import_id) {
            return $op;
        }
        $decoded = ImportContract::decode((string) $op->output);
        try {
            if (isset($decoded['error'])) {
                throw new PreparationRejected([$decoded['error']]);
            }
            $doc = $decoded['json'] ?? ImportContract::fromRecognized((new ScreenplayRecognizer)->recognize($decoded['screenplay']), $decoded['screenplay']);
            $imp = $this->preparer->preview($op->project ?? Project::find($op->project_id), User::find($op->user_id), $doc, 'integrated', $source, $pins, [], $op->id);
            $op->update(['prepared_import_id' => $imp->id, 'error' => null]);
        } catch (PreparationRejected $e) {
            $op->update(['error' => 'The result did not pass validation (no paid retry): '.implode(' ', array_slice($e->errors, 0, 5))]);
        }

        return $op->fresh();
    }

    private function settle(AiTextOperation $o, int $charge): void
    {
        $rest = $o->reserved_coins - $charge;
        if ($rest <= 0) {
            return;
        }
        $split = $o->reserve_split ?? ['starter' => 0, 'purchased' => 0];
        $b = min((int) $split['purchased'], $rest);
        CoinWallet::release(User::findOrFail($o->user_id), ['starter' => $rest - $b, 'purchased' => $b], 'Writing assistant · unused reserve', Project::find($o->project_id));
    }

    private function closeWith(AiTextOperation $op, string $status, int $charge, array $usage, string $error): void
    {
        DB::transaction(function () use ($op, $status, $charge, $usage, $error) {
            $o = AiTextOperation::whereKey($op->id)->lockForUpdate()->first();
            if (! $o->isOpen() && $o->status !== 'uncertain') {
                return;
            }
            $this->settle($o, $charge);
            $o->update(['status' => $status, 'charged_coins' => $charge, 'usage' => $usage ?: null, 'error' => $error, 'finished_at' => now()]);
        });
    }

    /** Cancel before sending releases everything; a sent request cannot be recalled and is reconciled instead. */
    public function cancel(AiTextOperation $op, User $user): AiTextOperation
    {
        abort_unless($op->user_id === $user->id, 403);
        if ($op->status === 'reserved') {
            $this->closeWith($op, 'cancelled', 0, [], 'Cancelled before sending. Nothing was charged.');
        } elseif ($op->status === 'sent') {
            throw new RuntimeException('The request was already sent and cannot be recalled. Only actual usage will be charged.');
        }

        return $op->fresh();
    }

    /** Administrator reconciliation of an uncertain request: charge the reserve (provider confirmed) or release it. */
    public function reconcile(AiTextOperation $op, string $decision, ?array $usage = null): AiTextOperation
    {
        if ($op->status !== 'uncertain') {
            throw new RuntimeException('Only an uncertain request can be reconciled.');
        }
        if ($decision === 'release') {
            $this->closeWith($op, 'failed', 0, [], 'Reconciled: the provider did not process the request. Reserve released.');
        } else {
            $usd = $usage ? self::actualUsd($usage) : null;
            $charge = $usd === null ? $op->reserved_coins : min($op->reserved_coins, max(1, (int) Coins::of($usd)));
            $this->closeWith($op, 'completed', $charge, $usage ?? [], 'Reconciled by an administrator.');
        }

        return $op->fresh();
    }
}
