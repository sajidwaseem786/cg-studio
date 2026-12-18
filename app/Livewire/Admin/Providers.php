<?php

namespace App\Livewire\Admin;

use App\Models\AiCatalogueModel;
use App\Models\AiGeneration;
use App\Services\Ai\FalClient;
use App\Services\Ai\Providers\ProviderRouter;
use App\Services\Ai\Providers\RunwareClient;
use App\Support\Admin\Audit;
use App\Support\Admin\ModelCatalogue;
use App\Support\Admin\Platform;

/**
 * Provider connections (V1.41 AM-005): fal.ai and Runware. Shows only whether a server credential exists — keys are
 * never displayed, stored or sent from this panel. Routing mode (single provider, balanced, lowest cost, fastest),
 * per-category provider preference, per-provider enable switch and daily spending limit (USD, admin only).
 * No network call is made from this page.
 */
class Providers extends AdminPage
{
    protected string $page = 'providers';

    public string $mode = 'single';

    public string $provider = 'fal';

    public array $overrides = [];

    public array $enabled = ['fal' => true, 'runware' => true];

    public array $limits = ['fal' => '', 'runware' => ''];

    public const MODES = ['single' => 'Single provider', 'balanced' => 'Balanced (fewest active jobs)', 'cost' => 'Lowest cost', 'speed' => 'Fastest (recent average)'];

    public function mount(): void
    {
        $r = (array) Platform::get('routing') + ['mode' => 'single', 'provider' => 'fal', 'overrides' => []];
        $this->mode = (string) $r['mode'];
        $this->provider = (string) $r['provider'];
        $this->overrides = array_map('strval', (array) $r['overrides']);
        foreach (AiCatalogueModel::PROVIDERS as $k => $l) {
            $p = (array) (Platform::get('providers')[$k] ?? []);
            $this->enabled[$k] = (bool) ($p['enabled'] ?? true);
            $this->limits[$k] = is_numeric($p['daily_limit_usd'] ?? null) ? (string) $p['daily_limit_usd'] : '';
        }
    }

    public function saveRouting(): void
    {
        $this->authorizeWrite();
        $providers = implode(',', array_keys(AiCatalogueModel::PROVIDERS));
        $this->validate([
            'mode' => 'required|in:'.implode(',', array_keys(self::MODES)),
            'provider' => 'required|in:'.$providers,
            'overrides.*' => 'nullable|in:'.$providers,
            'enabled.*' => 'boolean',
            'limits.*' => 'nullable|numeric|min:0|max:100000',
        ]);
        $reason = $this->requireReason();
        $before = ['routing' => Platform::get('routing'), 'providers' => Platform::get('providers')];
        $routing = ['mode' => $this->mode, 'provider' => $this->provider,
            'overrides' => array_filter(array_intersect_key($this->overrides, ModelCatalogue::CATEGORY_LABELS))];
        $providers = [];
        foreach (AiCatalogueModel::PROVIDERS as $k => $l) {
            $providers[$k] = ['enabled' => (bool) ($this->enabled[$k] ?? true), 'daily_limit_usd' => ($this->limits[$k] ?? '') !== '' ? (float) $this->limits[$k] : null];
        }
        Platform::set('routing', $routing);
        Platform::set('providers', $providers);
        Audit::log('Provider routing updated', 'policy:providers', $reason, ['before' => $before, 'after' => ['routing' => $routing, 'providers' => $providers]]);
        $this->done('Routing saved. New jobs use it; running jobs keep their provider.');
    }

    protected function with(): array
    {
        $router = app(ProviderRouter::class);
        $stats = [];
        foreach (AiCatalogueModel::PROVIDERS as $k => $l) {
            $stats[$k] = [
                'spent' => $router->spentToday($k),
                'active' => AiGeneration::where('provider', $k)->whereIn('status', ['submitted', 'running'])->count(),
                'over' => $router->overLimit($k),
            ];
        }

        return [
            'falKey' => filled(config('cgstudio.ai.fal.key')),
            'runwareKey' => filled(config('cgstudio.ai.runware.key')),
            'aiEnabled' => (bool) config('cgstudio.ai.enabled'),
            'live' => FalClient::configured(),
            'runwareLive' => RunwareClient::configured(),
            'kill' => Platform::killSwitch(),
            'stats' => $stats,
            'runwareRoutes' => AiCatalogueModel::where(fn ($q) => $q->where('primary_provider', 'runware')->orWhere('secondary_provider', 'runware'))->count(),
            'runwareVerified' => AiCatalogueModel::where(fn ($q) => $q->where('primary_provider', 'runware')->orWhere('secondary_provider', 'runware'))->whereNotNull('verified_at')->count(),
            'categories' => ModelCatalogue::CATEGORY_LABELS,
        ];
    }
}
