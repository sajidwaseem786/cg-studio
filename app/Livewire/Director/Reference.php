<?php

namespace App\Livewire\Director;

use App\Models\Asset;
use App\Models\Project;
use App\Models\RealtimeSession;
use App\Services\CoinWallet;
use App\Services\Realtime\ReferenceDirector;
use App\Support\Coins;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * V1.41.2 AM-040: H3 Max Reference Director inside CG Studio. Credentials, provider id and USD stay on the server.
 * Quote → explicit confirmation → bounded session (≤ 30 s) → reconciliation. While the owner has not authorized
 * live sessions, sessions are simulated (clearly labelled) and nothing reaches a provider.
 */
#[Layout('layouts.app')]
#[Title('H3 Max Reference Director')]
class Reference extends Component
{
    public Project $project;

    public array $refs = [];          // [{asset_id, name, fidelity}]

    public string $prompt = '';

    public string $aspect = '16:9';

    public string $resolution = '480p';

    public int $seconds = 5;

    public ?array $quote = null;

    #[Locked]
    public ?string $key = null;      // idempotency key of the confirmed start

    #[Locked]
    public ?int $sessionId = null;

    public string $error = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->sessionId = RealtimeSession::where('user_id', auth()->id())->where('project_id', $project->id)->whereIn('status', ['reserved', 'live'])->value('id');
    }

    private function settings(): array
    {
        return ['prompt' => $this->prompt, 'aspect_ratio' => $this->aspect, 'resolution' => $this->resolution, 'seconds' => $this->seconds];
    }

    public function updated($prop): void
    {
        if (in_array(explode('.', $prop)[0], ['refs', 'prompt', 'aspect', 'resolution', 'seconds'], true)) {
            $this->quote = null;   // any billable change invalidates the quotation
            $this->key = null;
        }
    }

    #[On('quick-loaded')]
    public function quickLoaded(string $target, array $ids): void
    {
        if ($target !== 'h3refs') {
            return;
        }
        foreach (Asset::whereIn('id', $ids)->where('project_id', $this->project->id)->where('type', 'image')->get() as $a) {
            if (count($this->refs) < config('v1412.h3.max_references') && ! collect($this->refs)->contains('asset_id', $a->id)) {
                $this->refs[] = ['asset_id' => $a->id, 'name' => Str::limit($a->display_name ?: $a->title, 60, ''), 'fidelity' => 'high'];
            }
        }
        $this->quote = null;
    }

    public function removeRef(int $i): void
    {
        unset($this->refs[$i]);
        $this->refs = array_values($this->refs);
        $this->quote = null;
    }

    public function requestQuote(ReferenceDirector $d): void
    {
        $this->error = '';
        try {
            $q = $d->quote(auth()->user(), $this->project, $this->refs, $this->settings());
            $this->quote = ['max_seconds' => $q['max_seconds'], 'max_coins' => $q['max_coins'], 'label' => Coins::labelCoins($q['max_coins']),
                'balance' => Coins::labelCoins($q['balance']), 'enough' => $q['enough']];
            $this->key = (string) Str::uuid();
        } catch (\RuntimeException $e) {
            $this->error = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function start(ReferenceDirector $d): void
    {
        $this->error = '';
        if (! $this->quote || ! $this->key) {
            $this->error = 'Get a quotation first.';

            return;
        }
        try {
            $this->sessionId = $d->start(auth()->user(), $this->project, $this->refs, $this->settings(), $this->key, true)->id;
        } catch (\RuntimeException $e) {
            $this->error = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    private function session(): ?RealtimeSession
    {
        return $this->sessionId ? RealtimeSession::where('user_id', auth()->id())->find($this->sessionId) : null;
    }

    public function heartbeat(ReferenceDirector $d): void
    {
        if ($s = $this->session()) {
            $d->heartbeat($s);
        }
    }

    public function stop(ReferenceDirector $d): void
    {
        if ($s = $this->session()) {
            $d->stop($s);
        }
        $this->quote = null;
        $this->key = null;
    }

    public function render()
    {
        $s = $this->session();
        $history = RealtimeSession::where('user_id', auth()->id())->where('project_id', $this->project->id)->latest('id')->limit(10)->get();
        $assets = Asset::whereIn('id', collect($this->refs)->pluck('asset_id'))->with('currentVersion')->get()->keyBy('id');

        return view('livewire.director.reference', ['session' => $s, 'history' => $history, 'assets' => $assets,
            'live' => ReferenceDirector::liveEnabled(), 'balance' => Coins::labelCoins(CoinWallet::balance(auth()->user()))]);
    }
}
