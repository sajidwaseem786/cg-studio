<?php

namespace App\Services\Realtime;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Project;
use App\Models\RealtimeSession;
use App\Models\User;
use App\Services\CoinWallet;
use App\Support\Coins;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * V1.41.2 AM-040 — H3 Max Reference Director, natively inside CG Studio.
 * quote() → explicit confirmation → start() reserves the maximum coins for the authorized duration (≤ 30 s),
 * heartbeat() tracks consumption and stops at the limit or when the browser disappears, stop() reconciles:
 * the actual generated seconds are charged and the unused reservation is released exactly once.
 * The idempotency key makes a retried "Start" return the same session (no double reservation). Interrupted
 * sessions are never restarted automatically. The price comes from the admin price book (never hard-coded).
 */
class ReferenceDirector
{
    public function __construct(private RealtimeDriver $driver) {}

    public static function model(): string
    {
        return config('v1412.h3.model');
    }

    public static function liveEnabled(): bool
    {
        return (bool) config('v1412.h3.live') && ! \App\Support\Admin\Platform::killSwitch();
    }

    /** USD per generated second from the admin price book / model configuration (server only). */
    public static function usdPerSecond(): ?float
    {
        $p = config('v1412.h3.price_per_second');   // set by the administrator (FAL_PRICE_H3_DIRECTOR); never hard-coded

        return is_numeric($p) && $p > 0 ? (float) $p : null;
    }

    public function validate(User $user, Project $project, array $refs, array $settings): array
    {
        abort_unless($user->can('update', $project), 403);   // TEST-022: only an authorized project editor
        $max = config('v1412.h3.max_references');
        if (! $refs) {
            throw new RuntimeException('Add at least one reference image.');
        }
        if (count($refs) > $max) {
            throw new RuntimeException("Use at most {$max} reference images.");
        }
        $out = [];
        foreach (array_values($refs) as $i => $r) {
            $asset = Asset::whereKey($r['asset_id'] ?? 0)->where('project_id', $project->id)->where('type', 'image')->first();
            if (! $asset || ! $asset->approved_version_id && ! $asset->current_version_id) {
                throw new RuntimeException('Each reference must be an image from this project.');
            }
            $out[] = ['id' => 'ref-'.($i + 1), 'asset_id' => $asset->id, 'name' => mb_substr((string) ($r['name'] ?? $asset->title), 0, 64),
                'fidelity' => in_array($r['fidelity'] ?? 'high', ['high', 'medium', 'low'], true) ? ($r['fidelity'] ?? 'high') : 'high'];
        }
        $prompt = trim((string) ($settings['prompt'] ?? ''));
        if ($prompt === '' || mb_strlen($prompt) > 50000) {
            throw new RuntimeException('Write the direction prompt first.');
        }
        $aspect = in_array($settings['aspect_ratio'] ?? '16:9', config('v1412.h3.aspect_ratios'), true) ? ($settings['aspect_ratio'] ?? '16:9') : '16:9';
        $res = in_array($settings['resolution'] ?? '480p', config('v1412.h3.resolutions'), true) ? ($settings['resolution'] ?? '480p') : '480p';
        $seconds = (int) ($settings['seconds'] ?? 5);
        if ($seconds < 1 || $seconds > config('v1412.h3.max_seconds')) {
            throw new RuntimeException('A session can last at most '.config('v1412.h3.max_seconds').' generated seconds.');
        }

        return [$out, ['prompt' => $prompt, 'aspect_ratio' => $aspect, 'resolution' => $res, 'seconds' => $seconds]];
    }

    /** Maximum coin charge for the authorized duration. */
    public function quote(User $user, Project $project, array $refs, array $settings): array
    {
        [$refs, $settings] = $this->validate($user, $project, $refs, $settings);
        $usd = self::usdPerSecond();
        if ($usd === null) {
            throw new RuntimeException('No price is set for this tool yet, so it cannot run. Nothing was charged.');
        }
        $coins = (int) Coins::of($usd * $settings['seconds']);

        return ['max_seconds' => $settings['seconds'], 'max_coins' => $coins, 'balance' => CoinWallet::balance($user),
            'enough' => CoinWallet::balance($user) >= $coins, 'live' => self::liveEnabled() || $this->driver->name() === 'mock'];
    }

    public function start(User $user, Project $project, array $refs, array $settings, string $idempotencyKey, bool $confirmed): RealtimeSession
    {
        if (! $confirmed) {
            throw new RuntimeException('Confirm the quotation first.');
        }
        if ($this->driver->name() === 'live' && ! self::liveEnabled()) {
            throw new RuntimeException('Live sessions are switched off until the owner authorizes them. Nothing was charged.');
        }
        if ($existing = RealtimeSession::where('idempotency_key', $idempotencyKey)->first()) {
            abort_unless($existing->user_id === $user->id, 403);

            return $existing;   // TEST-023: a network retry returns the same session, nothing is reserved twice
        }
        if (RealtimeSession::where('user_id', $user->id)->whereIn('status', ['reserved', 'live'])->exists()) {
            throw new RuntimeException('Another session is still open. Stop it first.');
        }
        $q = $this->quote($user, $project, $refs, $settings);
        [$refs, $settings] = $this->validate($user, $project, $refs, $settings);

        $session = DB::transaction(function () use ($user, $project, $refs, $settings, $idempotencyKey, $q) {
            $split = CoinWallet::reserve($user, $q['max_coins'], config('v1412.h3.title').' (reserved)', $project);
            if ($split === null) {
                throw new RuntimeException('Not enough coins for this session. Nothing was charged.');
            }

            return RealtimeSession::create([
                'user_id' => $user->id, 'project_id' => $project->id, 'driver' => $this->driver->name(), 'idempotency_key' => $idempotencyKey,
                'status' => 'reserved', 'references' => $refs, 'settings' => $settings, 'max_seconds' => $settings['seconds'],
                'reserved_coins' => $q['max_coins'], 'reserve_split' => $split, 'usd_per_second' => self::usdPerSecond(),
            ]);
        });
        try {
            $id = $this->driver->open(['prompt' => $settings['prompt'], 'aspect_ratio' => $settings['aspect_ratio'], 'resolution' => $settings['resolution'],
                'reference_images' => $refs], $settings['seconds']);
            $session->update(['status' => 'live', 'provider_session_id' => $id, 'started_at' => now(), 'last_seen_at' => now()]);
        } catch (\Throwable $e) {
            $this->finish($session, 'failed', 'open_failed', 0.0);
            throw new RuntimeException(\App\Support\ProviderText::neutral($e->getMessage()));
        }
        Activity::log($project, 'realtime.started', config('v1412.h3.title')." session started (max {$settings['seconds']} s)");

        return $session->refresh();
    }

    /** Called by the open page every few seconds. Stops at the limit; stale sessions are stopped by sweep(). */
    public function heartbeat(RealtimeSession $s): RealtimeSession
    {
        if (! $s->isOpen()) {
            return $s;
        }
        $used = $s->provider_session_id ? $this->driver->consumed($s->provider_session_id) : 0.0;
        $s->update(['consumed_seconds' => $used, 'last_seen_at' => now()]);
        if ($used >= $s->max_seconds) {
            return $this->stop($s, 'limit_reached');
        }

        return $s;
    }

    public function stop(RealtimeSession $s, string $reason = 'stopped_by_user'): RealtimeSession
    {
        return DB::transaction(function () use ($s, $reason) {
            $s = RealtimeSession::whereKey($s->id)->lockForUpdate()->first();
            if (! $s->isOpen()) {
                return $s;   // already reconciled: never charge twice
            }
            if ($s->provider_session_id) {
                $this->driver->stop($s->provider_session_id);
            }
            $used = $s->provider_session_id ? $this->driver->consumed($s->provider_session_id) : 0.0;

            return $this->finish($s, 'stopped', $reason, $used);
        });
    }

    /** Charge actual seconds (capped at the authorized maximum), release the rest of the reservation. */
    private function finish(RealtimeSession $s, string $status, string $reason, float $used): RealtimeSession
    {
        $used = min((float) $s->max_seconds, max(0.0, $used));
        $charge = $s->max_seconds > 0 ? (int) min($s->reserved_coins, ceil($s->reserved_coins * $used / $s->max_seconds)) : 0;
        $refund = $s->reserved_coins - $charge;
        $split = $s->reserve_split ?? [];
        $back = ['purchased' => min($refund, (int) ($split['purchased'] ?? 0))];
        $back['starter'] = $refund - $back['purchased'];
        $user = User::find($s->user_id);
        if ($refund > 0) {
            CoinWallet::release($user, $back, config('v1412.h3.title').' (unused reservation)', $s->project_id ? Project::find($s->project_id) : null);
        }
        $s->update(['status' => $status, 'end_reason' => $reason, 'consumed_seconds' => $used, 'charged_coins' => $charge, 'ended_at' => now()]);
        if ($s->project_id) {
            Activity::log(Project::find($s->project_id), 'realtime.ended', config('v1412.h3.title')." session ended ({$reason}): {$used} s, ".Coins::labelCoins($charge));
        }

        return $s;
    }

    /** Stops sessions whose page stopped sending heartbeats (disconnect / timeout). Never restarts them. */
    public function sweep(): int
    {
        $n = 0;
        foreach (RealtimeSession::whereIn('status', ['reserved', 'live'])->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subSeconds(config('v1412.h3.idle_timeout_seconds'))))->get() as $s) {
            $this->stop($s, 'disconnected');
            $n++;
        }

        return $n;
    }
}
