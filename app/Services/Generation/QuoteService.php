<?php

namespace App\Services\Generation;

use App\Models\GenerationQuote;
use App\Models\Project;
use App\Models\User;
use App\Support\Admin\PriceBook;
use App\Support\Coins;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.41 generation flow: server quote → explicit confirmation → atomic redemption (one quote = one job).
 * Filmmakers only ever receive the coin amount; the USD estimate stays in the quote row (hidden attribute).
 * Any material change of the settings changes the input hash, so the old quote no longer matches (re-quote).
 */
class QuoteService
{
    public static function hash(string $purpose, string $model, array $inputs): string
    {
        ksort($inputs);

        return hash('sha256', json_encode([$purpose, $model, $inputs], JSON_UNESCAPED_SLASHES));
    }

    /** Coins for a USD estimate, using a fixed catalogue coin price per unit when an administrator set one. */
    public static function coins(?float $usd, ?array $cfg = null, float $units = 1): ?int
    {
        if (isset($cfg['coins_per_unit']) && is_numeric($cfg['coins_per_unit'])) {
            return (int) ceil((float) $cfg['coins_per_unit'] * max(1, $units));
        }

        return Coins::of($usd);
    }

    public function issue(User $user, ?Project $project, string $purpose, string $model, array $inputs, ?float $usd, ?int $coins = null): GenerationQuote
    {
        if ($usd === null) {
            throw new RuntimeException('No price is set for this model, so it cannot run. Nothing was charged.');
        }

        return GenerationQuote::create([
            'user_id' => $user->id, 'project_id' => $project?->id, 'purpose' => $purpose, 'model' => $model,
            'input_hash' => self::hash($purpose, $model, $inputs), 'usd' => $usd, 'coins' => $coins ?? Coins::of($usd),
            'price_fingerprint' => PriceBook::fingerprint(), 'status' => 'open',
            'expires_at' => now()->addMinutes((int) config('cgstudio.coins.quote_minutes', 15)),
        ]);
    }

    /** Marks the quote used exactly once; refuses expired, foreign, stale or changed quotes. */
    public function redeem(?string $id, User $user, string $purpose, string $model, array $inputs): GenerationQuote
    {
        return DB::transaction(function () use ($id, $user, $purpose, $model, $inputs) {
            $q = $id ? GenerationQuote::whereKey($id)->lockForUpdate()->first() : null;
            if (! $q || $q->user_id !== $user->id) {
                throw new RuntimeException('Request a quote first.');
            }
            if ($q->status === 'used') {
                throw new RuntimeException('This quote was already used — the job was submitted once. Request a new quote to generate again.');
            }
            if ($q->expires_at->isPast()) {
                $q->update(['status' => 'expired']);
                throw new RuntimeException('This quote expired. Review the refreshed quote and confirm again — nothing was charged.');
            }
            if ($q->purpose !== $purpose || $q->model !== $model || ! hash_equals($q->input_hash, self::hash($purpose, $model, $inputs))) {
                throw new RuntimeException('The settings changed after the quote. Review the new quote and confirm again — nothing was charged.');
            }
            if ($q->price_fingerprint !== PriceBook::fingerprint()) {
                throw new RuntimeException('AI prices or models were updated after this quote was shown. Review the refreshed quote and confirm again — nothing was charged.');
            }
            $q->update(['status' => 'used', 'used_at' => now()]);

            return $q;
        });
    }
}
