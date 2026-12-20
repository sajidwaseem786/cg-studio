<?php

namespace Tests\Feature;

use App\Models\AiGeneration;
use App\Models\Project;
use App\Models\Shot;
use App\Models\User;
use App\Models\VoiceProfile;
use App\Services\Voice\VoiceStudio;
use App\Support\ProviderText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * V1.41.2 (reference/v1.41.2/Implementation_and_Acceptance.md), phase 1: AM-043 Production Toolbox and menu
 * navigation, AM-040 provider branding removed from the filmmaker UI, AM-023 120-second recording cap, AM-042 / AM-039
 * carousel / list and watch-in-monitor (watching never changes the current or approved take).
 */
class V1412WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Shot $shot;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->project = $this->user->projects()->create(['title' => 'The Last Harbour', 'type' => 'short_film', 'duration_minutes' => 8]);
        $this->shot = Shot::create(['project_id' => $this->project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1,
            'framing' => 'ms', 'angle' => 'eye', 'movement' => 'static', 'duration_seconds' => 4]);
    }

    public function test_am043_production_toolbox_groups_helper_tools_in_prototype_order(): void
    {
        $html = $this->get(route('story.index', $this->project))->assertOk()->getContent();
        $nav = substr($html, strpos($html, 'class="docnav"'), strpos($html, '</nav>', strpos($html, 'class="docnav"')) - strpos($html, 'class="docnav"'));
        $toolbox = substr($nav, strpos($nav, 'PRODUCTION TOOLBOX'));
        $toolbox = substr($toolbox, 0, strpos($toolbox, 'PRESET SETTINGS'));
        $order = ['Asset Library', 'Storage', 'Project Folders', 'Assignments &amp; Assets', '3D World, Blocking &amp; Camera Rehearsal', 'Multi-Camera Studio'];
        $last = -1;
        foreach ($order as $label) {
            $pos = strpos($toolbox, $label);
            $this->assertNotFalse($pos, $label.' is in the Production Toolbox');
            $this->assertGreaterThan($last, $pos, $label.' keeps the prototype order');
            $last = $pos;
        }
        // Each helper tool appears once in the menu (moved, not duplicated); no route was lost.
        $this->assertSame(1, substr_count($nav, '>3D World, Blocking'));
        $this->assertSame(1, substr_count($nav, 'Multi-Camera Studio'));
        foreach (['Workspace Overview', 'Spending Watch', 'Story &amp; Synopsis', 'Director Vision', 'Final Video', 'Timeline &amp; Visual Guides', 'Delivery (optional)'] as $kept) {
            $this->assertStringContainsString($kept, $nav);
        }
    }

    public function test_am043_menu_footer_skips_the_toolbox_and_offers_a_return(): void
    {
        // Last workflow item: no "next" into the toolbox.
        $this->get(route('post.upscale', $this->project))->assertOk()
            ->assertSee('← Finishing (optional)', false)->assertDontSee('Asset Library →', false);
        // Menu navigation is labelled as such, not as stage completion.
        $this->get(route('story.index', $this->project))->assertOk()->assertDontSee('Next stage →')->assertSee('does not complete this stage');
        // A toolbox page returns to the last workflow page visited in this project.
        $this->get(route('multicam.index', $this->project))->assertOk()->assertSee('↩ Return to Story &amp; Synopsis', false)
            ->assertDontSee('Previous and next menu item');
    }

    public function test_am040_provider_text_is_neutral_for_filmmakers(): void
    {
        $this->assertSame('The AI service did not accept the API key. Check the service key in the .env file.',
            ProviderText::neutral('fal.ai did not accept the API key. Check FAL_KEY in the .env file.'));
        $this->assertSame('The AI service rejected the request: bad input', ProviderText::neutral('Runware rejected the request: bad input'));
        $this->assertSame('See [link removed] now', ProviderText::neutral('See https://fal.ai/models/x/playground now'));
        $this->assertSame('Kling 2.5 Turbo Pro — start + end frame', ProviderText::model('fal-ai/kling-video/v2.5-turbo/pro/image-to-video'));
        $this->assertSame('unknown/model', ProviderText::model('fal-ai/unknown/model'));
    }

    public function test_am040_filmmaker_pages_show_no_provider_branding_or_errors(): void
    {
        AiGeneration::create(['user_id' => $this->user->id, 'project_id' => $this->project->id, 'subject_type' => Shot::class, 'subject_id' => $this->shot->id,
            'purpose' => 'shot_video', 'model' => 'fal-ai/kling-video/v2.5-turbo/pro/image-to-video', 'status' => 'failed', 'prompt' => 'x',
            'error' => 'fal.ai did not accept the API key. Check FAL_KEY in the .env file.']);
        $urls = [
            route('quick.video'), route('quick.sound'), route('quick.performance'), route('quick.library'),
            route('generation.index', $this->project), route('generation.overview', $this->project), route('generation.jobs', $this->project),
            route('generation.shot', [$this->project, $this->shot, 'tab' => 'video']), route('generation.shot', [$this->project, $this->shot, 'tab' => 'audio']),
            route('shots.show', [$this->project, $this->shot, 'tab' => 'frames']), route('shots.bridges', $this->project),
            route('post.index', $this->project), route('post.titles', $this->project), route('post.upscale', $this->project),
            route('presets.ai'), route('screenplay.index', $this->project), route('notes.index'), route('multicam.index', $this->project),
        ];
        foreach ($urls as $url) {
            // Visible text only: catalogue keys in hidden form values are still provider ids (decision 62).
            $html = $this->get($url)->assertOk()->getContent();
            $text = strip_tags(preg_replace('~<(script|style)\b.*?</\1>~si', '', $html));
            foreach (['fal.ai', 'Runware', 'FAL_KEY', 'fal-ai/'] as $brand) {
                $this->assertStringNotContainsStringIgnoringCase($brand, $text, "{$brand} visible on {$url}");
            }
            $this->assertStringNotContainsString('playground', $html, $url);
        }
        $this->get(route('generation.jobs', $this->project))->assertSee('The AI service did not accept the API key');
    }

    public function test_am023_recording_is_capped_at_120_seconds_uploads_are_not(): void
    {
        $p = VoiceProfile::create(['user_id' => $this->user->id, 'project_id' => $this->project->id, 'name' => 'X']);
        $vs = app(VoiceStudio::class);
        try {
            $vs->addSample($p, $this->wav(121), null, ['source' => 'record', 'metrics' => ['duration' => 121]], $this->user);
            $this->fail('A 121-second recording must be refused.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('at most 120 seconds', $e->getMessage());
        }
        $this->assertSame(0, $p->samples()->count());
        $this->assertNotNull($vs->addSample($p, $this->wav(119), null, ['source' => 'record', 'metrics' => ['duration' => 119]], $this->user));
        $this->assertNotNull($vs->addSample($p, $this->wav(121), null, ['source' => 'upload', 'metrics' => ['duration' => 121]], $this->user)); // free upload, no recording cap
        $this->assertSame(VoiceStudio::MAX_RECORDING_SECONDS, 120);
    }

    public function test_am042_takes_have_layout_switch_and_watch_without_changing_the_take(): void
    {
        Storage::fake('local');
        $asset = app(\App\Services\AssetService::class)->createFromUpload($this->project, app(\App\Services\AssetService::class)->folderForType($this->project, 'video'),
            UploadedFile::fake()->create('take.mp4', 20, 'video/mp4'), $this->user);
        $this->shot->update(['video_asset_id' => $asset->id]);
        $before = [$asset->fresh()->current_version_id, $asset->fresh()->approved_version_id];
        $this->get(route('generation.shot', [$this->project, $this->shot, 'tab' => 'takes']))->assertOk()
            ->assertSee('x-data="cgLayout"', false)->assertSee('☰ Show as list')->assertSee('▷ Watch in monitor')
            ->assertSee("\$dispatch('cg-monitor-watch'", false)->assertSee('x-data="cgMonitor"', false);
        $this->assertSame($before, [$asset->fresh()->current_version_id, $asset->fresh()->approved_version_id]);
    }

    private function wav(float $seconds, int $rate = 8000): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'v1412');
        file_put_contents($path, VoiceStudio::wav(str_repeat(pack('v', 0), (int) ($seconds * $rate)), $rate, 1, 16));

        return new UploadedFile($path, 'take.wav', 'audio/wav', null, true);
    }
}
