<?php

namespace App\Console\Commands;

use App\Services\Ai\FalClient;
use App\Services\Generation\GenerationService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Checks the fal.ai setup without spending money: key present and accepted, every configured
 * model known to fal.ai, our prices next to fal.ai's current prices, queue worker settings,
 * and (with --upload) a tiny test upload to fal.ai file storage.
 */
class FalCheck extends Command
{
    protected $signature = 'cgstudio:fal-check {--upload : Also upload a tiny test file to fal.ai storage}';

    protected $description = 'Check the fal.ai key, models, prices and file uploads (free — nothing is generated)';

    public function handle(FalClient $fal): int
    {
        $ok = true;
        if (! filled(config('cgstudio.ai.fal.key'))) {
            $this->error('FAL_KEY is missing in .env — add the company fal.ai API key (fal.ai → Dashboard → API keys).');

            return self::FAILURE;
        }
        $this->line(FalClient::configured() ? '<info>✓</info> FAL_KEY is set and AI generation is ON.' : '<comment>!</comment> FAL_KEY is set but CGSTUDIO_AI_ENABLED=false switches AI generation off.');

        $groups = ['models' => 'Images', 'video_models' => 'Shot & bridge video', 'voice_models' => 'Voices', 'performance_models' => 'Performance capture'];
        $all = collect($groups)->flatMap(fn ($label, $g) => collect(GenerationService::models($g))->map(fn ($m, $id) => ['group' => $label, 'id' => $id, 'cfg' => $m]))->values();

        try {
            $prices = $fal->prices($all->pluck('id')->all());
            $this->line('<info>✓</info> fal.ai accepted the key.');
        } catch (Throwable $e) {
            $this->error('✗ '.$e->getMessage());

            return self::FAILURE;
        }

        $rows = $all->map(function ($m) use ($prices, &$ok) {
            $cfg = $m['cfg'];
            $ours = isset($cfg['prices']) ? collect($cfg['prices'])->map(fn ($p, $r) => "{$r}: \${$p}")->implode(', ') : ($cfg['price'] ?? null);
            $live = $prices[$m['id']] ?? null;
            if (! $live) {
                $ok = false;
            }

            return [
                $m['group'], $m['id'],
                is_string($ours) ? $ours.' /'.($cfg['price_unit'] ?? '') : (is_numeric($ours) ? '$'.$ours.' /'.($cfg['price_unit'] ?? '') : 'not set'),
                $live ? '$'.$live['unit_price'].' /'.$live['unit'].' '.$live['currency'] : 'NOT FOUND on fal.ai',
                ! empty($cfg['available_until']) ? 'removed by fal.ai on '.$cfg['available_until'] : '',
            ];
        });
        $this->table(['Use', 'fal.ai model', 'Price in CG Studio', 'fal.ai price now', 'Note'], $rows->all());
        $this->line('Prices are per unit as fal.ai bills them; compare and update FAL_PRICE_* in .env (or config/cgstudio.php) if fal.ai changed them.');

        if (config('queue.default') === 'sync') {
            $this->warn('QUEUE_CONNECTION=sync: generation would block the browser. Use QUEUE_CONNECTION=database and run `php artisan queue:work`.');
            $ok = false;
        } else {
            $this->line('<info>✓</info> Queue: '.config('queue.default').' — keep `php artisan queue:work` running so jobs are sent and checked.');
        }
        $this->line('Files reach fal.ai by: '.config('cgstudio.ai.media_input'));

        if ($this->option('upload')) {
            try {
                $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
                $url = $fal->upload($png, 'image/png', 'cgstudio-check.png');
                $this->line("<info>✓</info> Test upload to fal.ai storage worked: {$url}");
            } catch (Throwable $e) {
                $this->error('✗ Upload to fal.ai storage failed: '.$e->getMessage());
                $this->line('  Workaround: CGSTUDIO_AI_MEDIA_INPUT=data_uri in .env (files up to '.config('cgstudio.ai.max_inline_mb').' MB).');
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
