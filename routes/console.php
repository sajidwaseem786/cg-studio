<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Module 7: resume long upscale jobs whose queue worker stopped (needs `php artisan schedule:work` or a cron entry).
\Illuminate\Support\Facades\Schedule::command('cgstudio:post-watchdog')->everyMinute()->withoutOverlapping();

// V1.41 AM-017: rolling five-year job history retention (only scopes with automatic deletion ON).
\Illuminate\Support\Facades\Schedule::command('cgstudio:history-retention')->dailyAt('03:15')->withoutOverlapping();

// V1.41.2 AM-040: stop and reconcile H3 Max Reference Director sessions whose page disconnected (never restarted).
\Illuminate\Support\Facades\Artisan::command('cgstudio:realtime-sweep', function () {
    $this->info(app(\App\Services\Realtime\ReferenceDirector::class)->sweep().' session(s) stopped.');
})->purpose('Stop disconnected real-time sessions and release unused coins');
\Illuminate\Support\Facades\Schedule::command('cgstudio:realtime-sweep')->everyMinute()->withoutOverlapping();

// V1.43 §06 / §12: writes the versioned import contract artefacts (JSON schema, instructions, example) from the ONE definition.
\Illuminate\Support\Facades\Artisan::command('cgstudio:import-contract {--dir=docs/v1.43}', function () {
    $dir = base_path($this->option('dir'));
    @mkdir($dir, 0775, true);
    $c = \App\Services\Writing\ImportContract::class;
    file_put_contents("{$dir}/import-contract.schema.json", json_encode($c::jsonSchema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    file_put_contents("{$dir}/import-contract.instructions.txt", $c::instructions()."\n");
    $text = file_get_contents(base_path('tests/Fixtures/v143/example.txt'));
    $doc = $c::fromRecognized((new \App\Services\Screenplay\ScreenplayRecognizer)->recognize($text), $text);
    file_put_contents("{$dir}/example-response.json", json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    $this->info('Wrote '.$c::version()." schema, instructions and example to {$this->option('dir')}.");
})->purpose('Export the V1.43 import contract (schema, instructions, example response)');

// V1.43 §11: disabled-by-default live smoke test with a SYNTHETIC screenplay only. Without every gate it only prints what it
// would do and skips the live call. Running it needs: CG_WRITING_LIVE=true, OPENAI_API_KEY, an admin price, a separate
// written owner authorization for this exact test (--authorize="OWNER-AUTH <date> <model> <max coins>") and the normal
// quote confirmation (--quote=<id> from a first run). Never uses project scripts; never retries.
\Illuminate\Support\Facades\Artisan::command('cgstudio:writing-smoke {--authorize=} {--max-usd=} {--quote=} {--user=}', function () {
    // V1.43 owner authorization of 22 Dec 2026: ONE synthetic analysis, total cost enforceably capped at US$1.40,
    // no retries, normal quote + separate confirmation. Without every gate the live call is skipped (never a pass).
    $ownerCap = 1.40;
    $wa = app(\App\Services\Writing\WritingAssistant::class);
    $cfg = \App\Services\Writing\WritingAssistant::modelConfig();
    $text = file_get_contents(base_path('tests/Fixtures/v143/demo-example.txt'));   // the client's synthetic demo/example.txt
    $instructions = config('v143.template_seeds.analyse');
    $input = "<<<SOURCE\n{$text}\nSOURCE>>>";
    $cap = is_numeric($this->option('max-usd')) ? (float) $this->option('max-usd') : null;
    $hard = $cap !== null ? \App\Services\Writing\WritingAssistant::hardCap($instructions, $input, $cap) : null;
    if ($hard && $hard['ok']) {
        config(['v143.writing.max_output_tokens' => $hard['max_output_tokens']]);   // the same bound for the quote and the request
    }
    $usd = \App\Services\Writing\WritingAssistant::estimateUsd($instructions.$input);
    $this->line('Operation: analyse · synthetic screenplay tests/Fixtures/v143/demo-example.txt ('.strlen($text).' bytes) · no project or private data');
    $this->line('Model: '.($cfg['model'] ?? 'not configured').' · prices per 1M tokens (admin): input '.($cfg['prices']['input'] ?? '—').' / output '.($cfg['prices']['output'] ?? '—').' USD');
    $this->line('Billable components: input tokens (instructions + screenplay + output schema) and output tokens (all generated tokens, bounded by max_output_tokens). No tools, files, storage (store=false) or retries.');
    if ($hard) {
        $this->line('Hard bound: input ≤ '.$hard['input_bound'].' tokens (byte length + framing) · max output '.$hard['max_output_tokens'].' tokens · worst case USD '
            .($hard['worst_usd'] ?? '—').' ≤ cap '.$cap.($hard['reason'] ? ' · '.$hard['reason'] : ''));
    }
    $this->line('Quote basis: maximum provider cost USD '.($usd === null ? 'no price set' : number_format($usd, 4)).' · maximum CG Coins '.($usd === null ? '—' : \App\Support\Coins::of($usd)));
    $gates = ['live mode (CG_WRITING_LIVE)' => (bool) config('v143.writing.live'), 'server key (OPENAI_API_KEY)' => filled(config('services.openai.key')),
        'admin price' => $usd !== null, 'owner authorization (--authorize)' => (bool) preg_match('/^OWNER-AUTH \d{4}-\d{2}-\d{2} \S+ \d+$/', (string) $this->option('authorize')),
        'enforceable cap (--max-usd ≤ '.$ownerCap.')' => $cap !== null && $cap <= $ownerCap && $hard && $hard['ok']];
    foreach ($gates as $g => $okay) {
        $this->line(($okay ? '  ✓ ' : '  ✗ ').$g);
    }
    if (in_array(false, $gates, true)) {
        $this->warn('SKIPPED: the live call was not made (a gate is closed). This is not a pass.');

        return 0;
    }
    $user = \App\Models\User::findOrFail((int) $this->option('user'));
    $project = \App\Models\Project::quickFor($user);
    $inputs = \App\Services\Writing\WritingAssistant::inputs('analyse', $instructions."\n".$input, ['template' => 'seed:analyse'], 0);
    if (! $this->option('quote')) {
        $q = $wa->quote($user, $project, 'analyse', $instructions."\n".$input, $inputs);
        $this->info("Quote {$q->id}: {$q->coins} coins maximum, valid until {$q->expires_at}. Confirm separately by re-running with --quote={$q->id} (sent once, never retried).");

        return 0;
    }
    if (\App\Models\AiTextOperation::where('quote_id', $this->option('quote'))->exists()) {
        $this->error('This quote was already submitted. It is never resubmitted — reconcile the original request in the Admin Panel.');

        return 1;
    }
    $op = $wa->send($user, $project, $this->option('quote'), 'analyse', $instructions, $input, $inputs, 'smoke-'.$this->option('quote'), $text, ['template' => 'seed:analyse']);
    $this->line("Result: {$op->status} · request ".($op->provider_response_id ? substr($op->provider_response_id, 0, 8).'…' : '—')
        ." · charged {$op->charged_coins} of {$op->reserved_coins} reserved coins · actual USD ".($op->usd_actual ?? '—').' · preview '.($op->prepared_import_id ?: 'none').($op->error ? ' · '.$op->error : ''));
    $this->line('Approvals created: '.\App\Models\PreparedItem::where('project_id', $project->id)->where('status', 'approved')->count().' (must be 0)');

    return 0;
})->purpose('V1.43 live writing smoke test (disabled by default; synthetic screenplay; one run, hard USD cap; needs explicit owner authorization)');
