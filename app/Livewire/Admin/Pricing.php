<?php

namespace App\Livewire\Admin;

use App\Models\PriceRevision;
use App\Services\CoinWallet;
use App\Support\Admin\Audit;
use App\Support\Admin\PriceBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Versioned provider prices (FI-04). A revision needs a reason and an effective date; it applies to every
 * quote from that time (PriceBook). An empty price records "unknown", which blocks paid generation —
 * Free is never a fallback. Quotes shown before a change are refused at submit (stale quote).
 */
class Pricing extends AdminPage
{
    protected string $page = 'pricing';

    public string $variant = '';

    public string $price = '';

    public string $effective = '';

    protected function prepare(string $dialog, ?string $subject): void
    {
        $this->variant = '';
        $this->price = '';
        $this->effective = now()->format('Y-m-d\TH:i');
    }

    public function saveRevision(): void
    {
        $this->authorizeWrite();
        $m = PriceBook::catalogue()[$this->subject] ?? abort(404);
        $variants = PriceBook::variants($m['cfg']);
        $this->validate([
            'variant' => ['nullable', 'string', fn ($a, $v, $fail) => $v === '' || in_array($v, $variants, true) ? null : $fail('Unknown variant.')],
            'price' => 'nullable|numeric|min:0|max:1000',
            'effective' => 'required|date|after_or_equal:'.now()->subMinutes(5)->format('Y-m-d H:i'),
        ], ['effective.after_or_equal' => 'The effective date cannot be in the past; prices are never changed retroactively.']);
        $reason = $this->requireReason();
        $new = $this->price === '' ? null : round((float) $this->price, 6);
        $old = PriceBook::current($this->subject, $this->variant ?: null);
        DB::transaction(function () use ($new, $old, $reason) {
            $rev = PriceRevision::create([
                'model_key' => $this->subject, 'variant' => $this->variant ?: null, 'old_price' => $old, 'new_price' => $new,
                'reason' => $reason, 'effective_at' => Carbon::parse($this->effective), 'created_by' => auth()->id(),
            ]);
            Audit::log('Price revision created', $this->subject.($this->variant ? ' ['.$this->variant.']' : ''), $reason,
                ['revision' => $rev->id, 'old' => $old, 'new' => $new, 'effective_at' => $rev->effective_at->toIso8601String()]);
        });
        PriceBook::apply();
        $this->done($new === null ? 'Price set to unknown — paid generation with this model is blocked from the effective date.' : 'Price revision saved; it applies to quotes from the effective date.');
    }

    protected function with(): array
    {
        $pack = CoinWallet::pack();

        return [
            'rows' => collect(PriceBook::catalogue())->filter(fn ($m) => $this->matches($m['id'], (string) ($m['cfg']['label'] ?? ''))),
            'live' => collect(PriceBook::GROUPS)->mapWithKeys(fn ($g, $k) => [$k => (array) config($g[0])])->all(),
            'revisions' => PriceRevision::with('author:id,name')->latest('id')->limit(100)->get(),
            'coin' => $pack['coins'] ? $pack['price'] / $pack['coins'] : 0,
            'coinsPerUsd' => (float) config('cgstudio.voice_studio.coins_per_usd', 137),
            'model' => $this->subject ? (PriceBook::catalogue()[$this->subject] ?? null) : null,
        ];
    }
}
