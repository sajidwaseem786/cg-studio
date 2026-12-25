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
    if ($op->status === 'uncertain') {
        $this->warn('Uncertain outcome: do NOT run again. Check the OpenAI usage dashboard, then: php artisan cgstudio:writing-reconcile '.$op->id.' release|charge --reason="…"');
    }
    $this->call('cgstudio:writing-report', ['operation' => $op->id, '--write' => true]);   // the owner's evidence record

    return 0;
})->purpose('V1.43 live writing smoke test (disabled by default; synthetic screenplay; one run, hard USD cap; needs explicit owner authorization)');

// ---------------------------------------------------------------- V1.43 OpenAI administration (server console only)

\Illuminate\Support\Facades\Artisan::command('cgstudio:openai-check', function () {
    // Free check: lists the configured model (GET /models/{id}); no text is generated and nothing is charged.
    $key = (string) config('services.openai.key');
    $model = \App\Services\Writing\WritingAssistant::modelConfig()['model'] ?? null;
    $p = \App\Services\Writing\WritingAssistant::modelConfig()['prices'] ?? [];
    $this->line('Key: '.($key !== '' ? 'set (…'.substr($key, -4).')' : 'not set').' · model: '.($model ?: '—').' · live mode: '.(config('v143.writing.live') ? 'on' : 'off')
        .' · prices per 1M tokens: '.($p['input'] ?? '—').' / '.($p['output'] ?? '—').' USD');
    if ($key === '' || ! $model) {
        $this->warn('Not checked: add OPENAI_API_KEY (and OPENAI_TEXT_MODEL) to the server .env, then run php artisan config:clear.');

        return 0;
    }
    try {
        $res = \Illuminate\Support\Facades\Http::withToken($key)->timeout(20)->acceptJson()->get(rtrim((string) config('services.openai.url'), '/').'/models/'.rawurlencode($model));
    } catch (\Illuminate\Http\Client\ConnectionException) {
        $this->error('Could not reach OpenAI (network). Nothing was charged.');

        return 1;
    }
    if ($res->successful()) {
        $this->info("OK: the key works and model “{$model}” is available to this account. Nothing was generated or charged.");

        return 0;
    }
    $this->error(match ($res->status()) {
        401 => 'The key was rejected (401). Check OPENAI_API_KEY.',
        403 => 'The key has no access to this model or project (403).',
        404 => "Model “{$model}” is not available to this account (404). Check OPENAI_TEXT_MODEL.",
        429 => 'Rate limit or quota reached (429). Check the OpenAI account billing.',
        default => 'OpenAI answered '.$res->status().'.',
    });

    return 1;
})->purpose('V1.43: verify the OpenAI key and model without generating anything (free)');

\Illuminate\Support\Facades\Artisan::command('cgstudio:writing-report {operation} {--write}', function () {
    // The owner's evidence record for an integrated request: quote, confirmation, redacted request id, actual USD,
    // CG Coins reconciliation, field mapping and review result.
    $op = \App\Models\AiTextOperation::findOrFail((int) $this->argument('operation'));
    $q = \App\Models\GenerationQuote::find($op->quote_id);
    $imp = $op->prepared_import_id ? \App\Models\PreparedImport::find($op->prepared_import_id) : null;
    $ledger = \App\Models\CoinTransaction::where('user_id', $op->user_id)->where('created_at', '>=', $op->created_at->copy()->subMinute())
        ->where('created_at', '<=', ($op->finished_at ?? now())->copy()->addMinute())->orderBy('id')->get(['id', 'kind', 'source', 'amount', 'detail']);
    $lines = [
        '# V1.43 integrated writing request #'.$op->id, '',
        '- Model / driver: '.$op->model.' / '.$op->driver.' · operation: '.$op->operation,
        '- Quote: '.($q ? $q->id.' · '.$q->coins.' coins max · USD max '.number_format((float) $q->usd, 4).' · issued '.$q->created_at.' · status '.$q->status.($q->used_at ? ' · confirmed (redeemed) '.$q->used_at : '') : 'not found'),
        '- Request id (redacted): '.($op->provider_response_id ? substr($op->provider_response_id, 0, 8).'…'.substr($op->provider_response_id, -4) : '—'),
        '- Status: '.$op->status.' · sent '.($op->sent_at ?? '—').' · finished '.($op->finished_at ?? '—'),
        '- Usage: '.json_encode($op->usage ?? []),
        '- USD estimate (max) '.($op->usd_estimate ?? '—').' · USD actual '.($op->usd_actual ?? '—'),
        '- CG Coins: reserved '.$op->reserved_coins.' · charged '.$op->charged_coins.' · released '.max(0, $op->reserved_coins - $op->charged_coins),
        '- Ledger rows: '.($ledger->isEmpty() ? 'none' : $ledger->map(fn ($t) => "#{$t->id} {$t->kind} {$t->amount} ({$t->detail})")->implode('; ')),
        '- Error / note: '.($op->error ?: '—'), '',
        '## Field mapping and review',
    ];
    if ($imp) {
        foreach (\App\Services\Writing\ImportContract::groups() as $g => $_) {
            $n = count($imp->document[$g] ?? []);
            if ($n) {
                $lines[] = "- {$g}: {$n}";
            }
        }
        $items = $imp->items()->get();
        $lines[] = '- Preview #'.$imp->id.' · status '.$imp->status.' · prepared items '.$items->count().' · approved '.$items->where('status', 'approved')->count().' (must be 0 unless the director approved)';
        $lines[] = '- Warnings: '.count($imp->warnings['messages'] ?? []).' · uncertain cues '.count($imp->warnings['uncertain_cues'] ?? []);
    } else {
        $lines[] = '- No preview (the response was not imported).';
    }
    foreach ($lines as $l) {
        $this->line($l);
    }
    if ($this->option('write')) {
        $path = 'v143/writing-request-'.$op->id.'.md';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path, implode("\n", $lines)."\n");
        $this->info('Saved to storage/app/'.$path.' (no key, no full request id, no output text).');
    }

    return 0;
})->purpose('V1.43: evidence record of one integrated writing request (quote, confirmation, usage, coins, mapping)');

\Illuminate\Support\Facades\Artisan::command('cgstudio:writing-reimport {operation} {--source=}', function () {
    // Re-validates the answer already received and stored for a completed request (e.g. after a validation fix).
    // Nothing is sent to the provider and no coins move: this is never a resubmission.
    $op = \App\Models\AiTextOperation::findOrFail((int) $this->argument('operation'));
    if ($op->status !== 'completed' || $op->prepared_import_id || trim((string) $op->output) === '') {
        $this->error('Only a completed request with a stored answer and no preview yet can be re-imported.');

        return 1;
    }
    $src = $this->option('source') ? file_get_contents(base_path((string) $this->option('source'))) : null;
    $op = app(\App\Services\Writing\WritingAssistant::class)->importOutput($op, $src ?: null);
    if (! $op->prepared_import_id) {
        $this->error('Still not valid: '.$op->error);

        return 1;
    }
    if ($project = \App\Models\Project::find($op->project_id)) {
        \App\Models\Activity::log($project, 'writing.reimported', 'Writing request #'.$op->id.' re-imported from its stored answer (no new request, no coins).');
    }
    $this->info("Preview #{$op->prepared_import_id} created from the stored answer of request #{$op->id}. No request sent, no coins moved. Nothing is approved.");

    return 0;
})->purpose('V1.43: re-import the stored answer of a completed writing request (free, never resubmits)');

\Illuminate\Support\Facades\Artisan::command('cgstudio:writing-reconcile {operation} {decision : release|charge} {--input-tokens=} {--output-tokens=} {--reason=}', function () {
    // An uncertain request is never resubmitted: an administrator checks the OpenAI usage dashboard, then either
    // releases the reserve (not processed) or charges actual usage (processed), capped at the reserve.
    $op = \App\Models\AiTextOperation::findOrFail((int) $this->argument('operation'));
    $decision = (string) $this->argument('decision');
    if (! in_array($decision, ['release', 'charge'], true) || trim((string) $this->option('reason')) === '') {
        $this->error('Use release or charge, and give --reason="what the OpenAI usage dashboard shows".');

        return 1;
    }
    $usage = $decision === 'charge' && is_numeric($this->option('input-tokens')) && is_numeric($this->option('output-tokens'))
        ? ['input_tokens' => (int) $this->option('input-tokens'), 'output_tokens' => (int) $this->option('output-tokens')] : null;
    try {
        $op = app(\App\Services\Writing\WritingAssistant::class)->reconcile($op, $decision, $usage);
    } catch (\RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    if ($project = \App\Models\Project::find($op->project_id)) {
        \App\Models\Activity::log($project, 'writing.reconciled', 'Writing request #'.$op->id.' reconciled ('.$decision.'): '.mb_substr((string) $this->option('reason'), 0, 200));
    }
    $this->info("Reconciled #{$op->id}: {$op->status} · charged {$op->charged_coins} of {$op->reserved_coins} reserved coins. Not resubmitted.");

    return 0;
})->purpose('V1.43: administrator reconciliation of an uncertain writing request (never resubmits)');
