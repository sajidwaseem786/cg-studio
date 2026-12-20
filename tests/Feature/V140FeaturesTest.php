<?php

namespace Tests\Feature;

use App\Models\CoinTransaction;
use App\Models\FrameAnnotation;
use App\Models\Project;
use App\Models\Shot;
use App\Models\User;
use App\Services\CoinWallet;
use App\Services\Review\Annotations;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** V1.40 additions. Nothing here calls a paid provider (FAL_KEY is empty under phpunit). */
class V140FeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_grants_free_allowance_once(): void
    {
        $u = User::factory()->create();
        CoinWallet::grantRegistration($u);
        $this->assertSame(150, CoinWallet::balance($u->fresh()));
        $this->assertSame(1, CoinTransaction::where('user_id', $u->id)->count());
    }

    public function test_spend_uses_starter_coins_first_and_refuses_overdraft(): void
    {
        $u = User::factory()->create();
        CoinWallet::topUp($u);
        $this->assertSame(1150, CoinWallet::balance($u));
        $this->assertTrue(CoinWallet::spend($u, 200, 'test'));
        $this->assertSame(0, $u->starter_coins);
        $this->assertSame(950, $u->purchased_coins);
        $this->assertFalse(CoinWallet::spend($u, 5000, 'too much'));
        $this->assertSame(950, CoinWallet::balance($u));
    }

    public function test_plan_allowance_is_granted_only_once_per_tier(): void
    {
        $u = User::factory()->create();
        CoinWallet::changePlan($u, 1);
        CoinWallet::changePlan($u, 0);
        CoinWallet::changePlan($u, 1);
        $this->assertSame(1150, CoinWallet::balance($u));
        $this->assertTrue(CoinWallet::paid($u));
    }

    public function test_annotation_marks_are_cleaned_and_mask_is_white_on_black(): void
    {
        $marks = Annotations::clean([
            ['kind' => 'erase', 'x' => 100, 'y' => 60, 'x2' => 300, 'y2' => 240],
            ['kind' => 'erase', 'x' => 10, 'y' => 10, 'x2' => 12, 'y2' => 12],   // too small → dropped
            ['kind' => 'bogus', 'x' => 1],                                         // unknown → dropped
            ['kind' => 'movement', 'x' => -50, 'y' => 9999, 'x2' => 5, 'y2' => 5, 'note' => 'move'],
        ]);
        $this->assertCount(2, $marks);
        $this->assertSame([0, 600], [$marks[1]['x'], $marks[1]['y']]);

        $a = new FrameAnnotation(['marks' => $marks, 'source_width' => 100, 'source_height' => 100, 'asset_id' => 1, 'asset_version_id' => 1]);
        $this->assertSame('white-remove-black-preserve', Annotations::maskSpec($a)['polarity']);
        $img = imagecreatefromstring(Annotations::maskPng($a));
        $this->assertSame(0xFFFFFF, imagecolorat($img, 15, 20) & 0xFFFFFF);  // inside erase region
        $this->assertSame(0, imagecolorat($img, 90, 90) & 0xFFFFFF);         // outside → preserve
        $this->assertStringNotContainsString('Square X', Annotations::draft([$marks[1]]));
    }

    public function test_v140_pages_render_for_demo_project(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $user = User::where('email', 'demo@cgstudio.test')->first();
        $this->actingAs($user);
        $p = Project::where('user_id', $user->id)->whereHas('shots')->first();
        $shot = Shot::where('project_id', $p->id)->first();

        foreach ([route('wallet.index'), route('subscriptions.index'), route('wiki.index'), route('notes.index'), route('camera.library'),
            route('explanation.index', $p), route('protection.index', $p), route('collab.index', $p), route('spending.index', $p),
            route('generation.overview', $p), route('multicam.index', $p), route('dialogue.studio', [$p, $shot])] as $url) {
            $this->get($url)->assertOk();
        }
        $this->assertGreaterThan(500, \App\Models\VisualCatalogueEntry::count());
    }

    public function test_other_users_cannot_open_project_pages(): void
    {
        $owner = User::factory()->create();
        $p = $owner->projects()->create(['title' => 'Private', 'type' => 'short_film', 'duration_minutes' => 5, 'aspect_ratio' => '16:9']);
        $this->actingAs(User::factory()->create());
        $this->get(route('multicam.index', $p))->assertForbidden();
        $this->get(route('protection.index', $p))->assertForbidden();
    }

    public function test_v140_provider_estimates_follow_fal_list_prices(): void
    {
        $g = fn ($grp) => collect(\App\Services\Generation\GenerationService::models($grp))->first();
        $est = fn ($grp, $u) => round(\App\Services\Generation\GenerationService::estimate($g($grp), $u), 4);
        $this->assertSame(0.05, $est('fill_models', 1024 * 576 / 1e6));      // rounded up to 1 MP
        $this->assertSame(0.1, $est('fill_models', 1.5));                      // 2 MP
        $this->assertSame(0.07, $est('lipsync_models', 3));                    // billed as 5 s
        $this->assertSame(0.14, $est('lipsync_models', 7));                    // billed as 10 s
        $this->assertSame(0.8709, $est('reference_video_models', 6));
    }

    public function test_paid_v140_jobs_refuse_to_start_without_fal_key(): void
    {
        $u = User::factory()->create();
        $p = $u->projects()->create(['title' => 'P', 'type' => 'short_film', 'duration_minutes' => 5, 'aspect_ratio' => '16:9']);
        $a = new FrameAnnotation(['marks' => [['kind' => 'erase', 'x' => 1, 'y' => 1, 'x2' => 200, 'y2' => 200]], 'source_width' => 100, 'source_height' => 100]);
        $shot = new Shot(['project_id' => $p->id]);
        try {
            app(\App\Services\Ai\V140Generator::class)->startFill($a, $shot, 'start', $u, 'fal-ai/flux-pro/v1/fill');
            $this->fail('Expected the paid job to be refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('must connect the AI service', $e->getMessage());
        }
        $this->assertSame(0, \App\Models\AiGeneration::count());
    }

    public function test_studio_glossary_never_replaces_client_definitions(): void
    {
        $this->seed(\Database\Seeders\VisualCatalogueSeeder::class);
        $this->assertSame(0, \App\Models\VisualCatalogueEntry::where(fn ($q) => $q->whereNull('definition')->orWhere('definition', ''))->count());
        $this->assertSame(225, \App\Models\VisualCatalogueEntry::where('definition_source', 'studio')->count());
        $this->assertGreaterThan(0, \App\Models\VisualCatalogueEntry::where('definition_source', 'client')->count());
    }
}
