<?php

namespace App\Services\Ai\Providers;

use App\Models\AiCatalogueModel;
use App\Models\AiGeneration;
use App\Support\Admin\Platform;
use App\Support\Admin\PriceBook;

/**
 * V1.41 AM-005 provider routing. Modes (Admin Panel → Providers):
 *   single    every job goes to the selected provider (no failover to another provider)
 *   balanced  the provider with fewer active jobs first
 *   cost      the cheaper route first (catalogue route costs)
 *   speed     the provider with the shorter recent completion time first
 * A category override (e.g. Videos → Runware) is applied before the mode. A route is skipped when its provider
 * is disabled, has no server credential, is over its daily spending limit, cannot run this kind of job, or is a
 * Runware route without a recorded capability check. Failover happens only when the provider definitely did
 * not accept the request; an unanswered submission is reconciled first and never resent to another provider.
 */
class ProviderRouter
{
    public function __construct(private FalAdapter $fal, private RunwareAdapter $runware) {}

    public function adapter(string $provider): ProviderAdapter
    {
        return $provider === 'runware' ? $this->runware : $this->fal;
    }

    /** @return ProviderAdapter[] */
    public function adapters(): array
    {
        return ['fal' => $this->fal, 'runware' => $this->runware];
    }

    public static function catalogueEntry(string $model): ?AiCatalogueModel
    {
        try {
            return AiCatalogueModel::whereIn('model_key', array_map(fn ($g) => $g.'|'.$model, array_keys(PriceBook::GROUPS)))->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Ordered usable routes for a job: [[provider, endpoint, reason], ...]. */
    public function candidates(AiGeneration $gen): array
    {
        $entry = self::catalogueEntry($gen->model);
        $routes = $entry ? $entry->routes() : [['fal', $gen->model]];
        $routing = (array) Platform::get('routing') + ['mode' => 'single', 'provider' => 'fal', 'overrides' => []];
        $mode = in_array($routing['mode'], ['single', 'balanced', 'cost', 'speed'], true) ? $routing['mode'] : 'single';
        $out = [];
        foreach ($routes as [$provider, $endpoint]) {
            $why = $this->unusable($provider, $gen, $entry);
            if ($why === null) {
                $out[] = [$provider, $endpoint];
            }
        }
        $preferred = ($entry && ($o = $routing['overrides'][$entry->category] ?? null)) ? $o : null;
        usort($out, function ($a, $b) use ($mode, $routing, $preferred, $entry) {
            if ($preferred && ($a[0] === $preferred) !== ($b[0] === $preferred)) {
                return $a[0] === $preferred ? -1 : 1;
            }

            return match ($mode) {
                'single' => ($a[0] === $routing['provider'] ? 0 : 1) <=> ($b[0] === $routing['provider'] ? 0 : 1),
                'balanced' => $this->active($a[0]) <=> $this->active($b[0]),
                'cost' => $this->cost($entry, $a[0]) <=> $this->cost($entry, $b[0]),
                'speed' => $this->speed($a[0]) <=> $this->speed($b[0]),
            };
        });
        if ($mode === 'single' && ! $preferred) {
            $only = array_values(array_filter($out, fn ($r) => $r[0] === $routing['provider']));
            $out = $only ?: array_slice($out, 0, 1); // a model the selected provider cannot run keeps its own primary route
        }

        return $out;
    }

    /** Why a provider cannot take this job now, or null. */
    public function unusable(string $provider, AiGeneration $gen, ?AiCatalogueModel $entry): ?string
    {
        $cfg = (array) (Platform::get('providers')[$provider] ?? []);
        $a = $this->adapter($provider);

        return match (true) {
            ! ($cfg['enabled'] ?? true) => 'disabled by an administrator',
            ! $a->configured() => 'no server credential',
            ! $a->supports($gen->purpose) => 'cannot run this kind of job',
            $provider === 'runware' && ! $entry?->verified_at => 'capabilities not verified',
            $this->overLimit($provider, (float) $gen->estimated_cost) => 'daily spending limit reached',
            default => null,
        };
    }

    public function overLimit(string $provider, float $add = 0): bool
    {
        $limit = Platform::get('providers')[$provider]['daily_limit_usd'] ?? null;
        if (! is_numeric($limit)) {
            return false;
        }

        return $this->spentToday($provider) + $add > (float) $limit + 1e-9;
    }

    public function spentToday(string $provider): float
    {
        return (float) AiGeneration::where('provider', $provider)->where('submitted_at', '>=', now()->utc()->startOfDay())
            ->whereNotIn('status', ['queued'])->sum('estimated_cost');
    }

    private function active(string $provider): int
    {
        return AiGeneration::where('provider', $provider)->whereIn('status', ['submitted', 'running'])->count();
    }

    private function cost(?AiCatalogueModel $entry, string $provider): float
    {
        $c = $entry?->constraints['route_costs'][$provider] ?? $entry?->unit_cost;

        return is_numeric($c) ? (float) $c : PHP_FLOAT_MAX;
    }

    private function speed(string $provider): float
    {
        $rows = AiGeneration::where('provider', $provider)->where('status', 'completed')->whereNotNull('submitted_at')->whereNotNull('finished_at')
            ->latest('id')->limit(20)->get(['submitted_at', 'finished_at']);

        return $rows->isEmpty() ? PHP_FLOAT_MAX / 2 : (float) $rows->avg(fn ($r) => $r->finished_at->diffInSeconds($r->submitted_at, true));
    }

    /** Assigns the first usable route before submission. Returns false when no provider can take the job. */
    public function assign(AiGeneration $gen): bool
    {
        $c = $this->candidates($gen);
        if (! $c) {
            return false;
        }
        [$provider, $endpoint] = $c[0];
        $mode = ((array) Platform::get('routing'))['mode'] ?? 'single';
        $gen->forceFill(['provider' => $provider, 'route_mode' => $mode,
            'route_log' => array_merge($gen->route_log ?? [], [['provider' => $provider, 'endpoint' => $endpoint, 'at' => now()->toIso8601String(), 'event' => 'routed']])])->save();

        return true;
    }

    /** Next route after a definite refusal (never after an ambiguous submission). Single-provider mode never fails over. */
    public function failover(AiGeneration $gen, string $reason): bool
    {
        if ((((array) Platform::get('routing'))['mode'] ?? 'single') === 'single') {
            return false;
        }
        $tried = collect($gen->route_log ?? [])->pluck('provider')->all();
        foreach ($this->candidates($gen) as [$provider, $endpoint]) {
            if (! in_array($provider, $tried, true)) {
                $gen->forceFill(['provider' => $provider, 'params' => array_merge($gen->params ?? [], ['submit_tries' => 0]),
                    'route_log' => array_merge($gen->route_log ?? [], [['provider' => $provider, 'endpoint' => $endpoint, 'at' => now()->toIso8601String(), 'event' => 'failover', 'reason' => mb_substr($reason, 0, 200)]])])->save();

                return true;
            }
        }

        return false;
    }

    public static function endpoint(AiGeneration $gen): string
    {
        return collect($gen->route_log ?? [])->last()['endpoint'] ?? $gen->model;
    }
}
