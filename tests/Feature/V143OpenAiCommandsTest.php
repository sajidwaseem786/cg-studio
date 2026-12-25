<?php

namespace Tests\Feature;

use App\Models\AiTextOperation;
use App\Models\Project;
use App\Models\User;
use App\Services\CoinWallet;
use App\Services\Writing\Drivers\MockTextDriver;
use App\Services\Writing\ImportContract;
use App\Services\Writing\WritingAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * V1.43 OpenAI operator commands: the free key check, the owner's evidence record and the reconciliation of an
 * uncertain request. No test sends a real request: HTTP is faked and the writing driver is the simulation.
 */
class V143OpenAiCommandsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        MockTextDriver::$behaviour = 'ok';
        MockTextDriver::$calls = 0;
        config(['cgstudio.ai.text_models.openai/responses.prices' => ['input' => 2.0, 'output' => 10.0]]);
        $this->user = User::factory()->create(['starter_coins' => 5000]);
        $this->project = $this->user->projects()->create(['title' => 'Lighthouse', 'type' => 'short_film', 'duration_minutes' => 5, 'primary_language' => 'en']);
    }

    private function uncertain(): AiTextOperation
    {
        MockTextDriver::$behaviour = 'timeout';
        $wa = app(WritingAssistant::class);
        $src = file_get_contents(base_path('tests/Fixtures/v143/example.txt'));
        $input = "<<<SOURCE\n{$src}\nSOURCE>>>";
        $inputs = WritingAssistant::inputs('analyse', 'P', ['template' => 'analyse@v1'], 1);
        $q = $wa->quote($this->user, $this->project, 'analyse', 'Act as a script supervisor'.$input, $inputs);
        $op = $wa->send($this->user, $this->project, $q->id, 'analyse', 'Act as a script supervisor', $input, $inputs, 'cmd-timeout', $src);
        $this->assertSame('uncertain', $op->status);

        return $op;
    }

    public function test_openai_check_without_a_key_sends_nothing(): void
    {
        config(['services.openai.key' => '']);
        $this->artisan('cgstudio:openai-check')->expectsOutputToContain('Key: not set')->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_openai_check_reads_the_model_only_and_never_prints_the_key(): void
    {
        $key = 'sk-test-SECRETVALUE-1234';
        config(['services.openai.key' => $key, 'services.openai.url' => 'https://api.openai.com/v1']);
        Http::fake(['api.openai.com/v1/models/*' => Http::response(['id' => 'm', 'object' => 'model'], 200)]);
        $this->artisan('cgstudio:openai-check')
            ->expectsOutputToContain('set (…1234)')
            ->doesntExpectOutputToContain('SECRETVALUE')
            ->expectsOutputToContain('Nothing was generated or charged')
            ->assertExitCode(0);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_contains($r->url(), '/models/'));
    }

    public function test_openai_check_explains_a_rejected_key(): void
    {
        config(['services.openai.key' => 'sk-bad-0000']);
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad']], 401)]);
        $this->artisan('cgstudio:openai-check')->expectsOutputToContain('rejected (401)')->assertExitCode(1);
    }

    public function test_reconcile_release_returns_the_reserve_and_never_resubmits(): void
    {
        $before = CoinWallet::balance($this->user->fresh());
        $op = $this->uncertain();
        $this->assertSame($before - $op->reserved_coins, CoinWallet::balance($this->user->fresh()));
        $this->artisan('cgstudio:writing-reconcile', ['operation' => $op->id, 'decision' => 'release'])->assertExitCode(1);   // reason required
        $this->artisan('cgstudio:writing-reconcile', ['operation' => $op->id, 'decision' => 'release', '--reason' => 'Not in the usage dashboard'])
            ->expectsOutputToContain('Not resubmitted')->assertExitCode(0);
        $this->assertSame($before, CoinWallet::balance($this->user->fresh()));
        $this->assertSame(1, MockTextDriver::$calls, 'Reconciliation never sends the request again.');
        $this->assertDatabaseHas('activities', ['action' => 'writing.reconciled']);
        // A second reconciliation is refused.
        $this->artisan('cgstudio:writing-reconcile', ['operation' => $op->id, 'decision' => 'charge', '--reason' => 'again'])->assertExitCode(1);
    }

    public function test_reconcile_charge_uses_actual_usage_capped_at_the_reserve(): void
    {
        $before = CoinWallet::balance($this->user->fresh());
        $op = $this->uncertain();
        $this->artisan('cgstudio:writing-reconcile', ['operation' => $op->id, 'decision' => 'charge', '--input-tokens' => 1000, '--output-tokens' => 500, '--reason' => 'Dashboard shows it processed'])
            ->assertExitCode(0);
        $op->refresh();
        $this->assertSame('completed', $op->status);
        $this->assertGreaterThanOrEqual(1, $op->charged_coins);
        $this->assertLessThanOrEqual($op->reserved_coins, $op->charged_coins);
        $this->assertSame($before - $op->charged_coins, CoinWallet::balance($this->user->fresh()));
    }

    public function test_writing_report_records_quote_usage_coins_and_mapping_without_secrets(): void
    {
        MockTextDriver::$behaviour = 'ok';
        $wa = app(WritingAssistant::class);
        $src = file_get_contents(base_path('tests/Fixtures/v143/example.txt'));
        $input = "<<<SOURCE\n{$src}\nSOURCE>>>";
        $inputs = WritingAssistant::inputs('analyse', 'P', ['template' => 'analyse@v1'], 1);
        $q = $wa->quote($this->user, $this->project, 'analyse', 'Act as a script supervisor'.$input, $inputs);
        $op = $wa->send($this->user, $this->project, $q->id, 'analyse', 'Act as a script supervisor', $input, $inputs, 'cmd-ok', $src);
        $this->artisan('cgstudio:writing-report', ['operation' => $op->id, '--write' => true])
            ->expectsOutputToContain('Quote: '.$q->id)
            ->expectsOutputToContain('CG Coins: reserved')
            ->expectsOutputToContain('approved 0')
            ->assertExitCode(0);
        $path = 'v143/writing-request-'.$op->id.'.md';
        Storage::disk('local')->assertExists($path);
        $md = Storage::disk('local')->get($path);
        $this->assertStringContainsString('scenes: 3', $md);
        $this->assertStringNotContainsString('Act as a script supervisor', $md, 'No prompt or output text in the record.');
    }

    /** The answer received in the authorized live test of 23 Dec 2026 used descriptive ids (char_maya, scene_01). */
    public function test_the_live_answer_with_descriptive_ids_validates_and_maps_faithfully(): void
    {
        $raw = file_get_contents(base_path('tests/Fixtures/v143/live-response-2026-12-23.json'));
        $src = file_get_contents(base_path('tests/Fixtures/v143/demo-example.txt'));
        $v = ImportContract::validate(ImportContract::decode($raw)['json'], $src, 'analyse');
        $this->assertSame([], $v['errors']);
        $doc = $v['document'] ?? $v['doc'] ?? null;
        $doc ??= ImportContract::decode($raw)['json'];
        $this->assertSame(['MAYA', 'JONAS'], array_column($doc['characters'], 'name'));
        $this->assertCount(3, $doc['scenes']);
        $this->assertCount(4, $doc['dialogue']);
        $this->assertSame('voice_over', $doc['dialogue'][1]['mode']);
        // Unsafe or overlong ids are still refused; broken links are still reported.
        foreach (['', '1abc', 'a b', str_repeat('a', 41), 'x;drop'] as $bad) {
            $d = ImportContract::decode($raw)['json'];
            $d['characters'][0]['ref'] = $bad;
            $this->assertFalse(ImportContract::validate($d, $src, 'analyse')['ok'], "ref “{$bad}” must be refused");
        }
        $d = ImportContract::decode($raw)['json'];
        $d['scenes'][0]['characters'] = ['char_nobody'];
        $this->assertFalse(ImportContract::validate($d, $src, 'analyse')['ok']);
    }

    public function test_reimport_uses_the_stored_answer_without_a_request_or_coins(): void
    {
        $op = AiTextOperation::create(['user_id' => $this->user->id, 'project_id' => $this->project->id, 'idempotency_key' => 'live-1', 'driver' => 'live',
            'model' => 'gpt-6.3-astra', 'operation' => 'analyse', 'input_hash' => str_repeat('a', 64), 'status' => 'completed', 'reserved_coins' => 176,
            'charged_coins' => 17, 'output' => file_get_contents(base_path('tests/Fixtures/v143/live-response-2026-12-23.json')), 'error' => 'old validation error']);
        $balance = CoinWallet::balance($this->user->fresh());
        $this->artisan('cgstudio:writing-reimport', ['operation' => $op->id, '--source' => 'tests/Fixtures/v143/demo-example.txt'])
            ->expectsOutputToContain('No request sent')->assertExitCode(0);
        $op->refresh();
        $this->assertNotNull($op->prepared_import_id);
        $this->assertNull($op->error);
        $this->assertSame(0, MockTextDriver::$calls);
        Http::assertNothingSent();
        $this->assertSame($balance, CoinWallet::balance($this->user->fresh()));
        $this->assertSame(0, \App\Models\PreparedItem::where('status', 'approved')->count());
        $this->assertSame(0, \App\Models\Character::count(), 'A preview writes nothing to production before review.');
        // Only once.
        $this->artisan('cgstudio:writing-reimport', ['operation' => $op->id])->assertExitCode(1);
    }
}
