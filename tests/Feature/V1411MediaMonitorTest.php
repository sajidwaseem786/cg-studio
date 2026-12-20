<?php

namespace Tests\Feature;

use App\Livewire\Media\QuickLoad;
use App\Livewire\Quick\Video;
use App\Models\Shot;
use App\Models\User;
use App\Services\Quick\QuickStudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * V1.41.1 (AM-018 … AM-021): media monitor & audio timeline on the prototype routes, Quick Load clear and
 * auto-clear on navigation. Playback, frame accuracy and audio sync are browser behaviour (developer functional testing).
 */
class V1411MediaMonitorTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function projectWithShot(): array
    {
        $project = $this->user->projects()->create(['title' => 'Monitor test', 'type' => 'short_film', 'duration_minutes' => 8]);
        $shot = Shot::create(['project_id' => $project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1,
            'framing' => 'ms', 'angle' => 'eye', 'movement' => 'static', 'duration_seconds' => 4]);
        session(['cg_active_project' => $project->id]);

        return [$project, $shot];
    }

    private function image(): int
    {
        $img = imagecreatetruecolor(32, 18);
        $path = tempnam(sys_get_temp_dir(), 'v1411').'.png';
        imagepng($img, $path);

        return app(QuickStudio::class)->upload($this->user, new UploadedFile($path, 'frame.png', 'image/png', null, true), 'image')->asset_id;
    }

    public function test_monitor_renders_on_the_prototype_routes_only(): void
    {
        [$p, $shot] = $this->projectWithShot();
        $with = [
            '04' => route('quick.video'), '07' => route('quick.performance'), '08' => route('quick.sound'),
            '17' => route('shots.show', [$p, $shot, 'tab' => 'camera']),
            '21' => route('generation.voices', $p), '22' => route('generation.shot', [$p, $shot, 'tab' => 'video']),
            '23' => route('post.review', $p), '24' => route('post.index', $p), '25' => route('post.export', $p),
            'multicam' => route('multicam.index', $p), 'continuity' => route('shots.bridges', $p),
        ];
        foreach ($with as $r => $url) {
            $this->get($url)->assertOk()
                ->assertSee('V1.41.1 · Media monitor &amp; audio timeline', false)
                ->assertSee('data-route="'.$r.'"', false)
                ->assertSee('x-data="cgMonitor"', false)
                ->assertSee('Auto-clear on navigation')
                ->assertSee('Reference FPS')
                ->assertSee('Add audio track')
                ->assertSee('Clear all temporary media');
        }
        foreach ([route('quick.image'), route('quick.character'), route('shots.show', [$p, $shot, 'tab' => 'frames']), route('projects.index')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('x-data="cgMonitor"', false);
        }
    }

    public function test_quick_load_clear_resets_only_quick_load(): void
    {
        $id = $this->image();
        Livewire::test(QuickLoad::class)->call('show', 'refs', 'image', true)
            ->set('q', 'frame')->set('sort', 'old')->call('pick', $id)->assertSet('picked', [$id])
            ->assertSee('Clear Quick Load')->assertSee('Auto-clear on navigation')
            ->call('clear')
            ->assertSet('q', '')->assertSet('sort', 'new')->assertSet('picked', [])->assertSet('preview', null)
            ->assertSet('open', true)        // stays open; nothing was loaded into the page
            ->assertNotDispatched('quick-loaded');
        $this->assertNull(session('cg141.quickload'));
    }

    public function test_remembered_filters_follow_to_another_page_only_with_auto_clear_off(): void
    {
        session(['cg141.quickload' => ['q' => 'harbour', 'status' => '', 'model' => '', 'sort' => 'name', 'page' => '/create/image']]);

        // Auto-clear on (default): another page starts with empty filters.
        Livewire::test(QuickLoad::class)->call('show', 'refs')->assertSet('q', '')->assertSet('sort', 'new');

        // Auto-clear off: the remembered filters are restored.
        Livewire::test(QuickLoad::class)->set('autoClear', false)->call('show', 'refs')->assertSet('q', 'harbour')->assertSet('sort', 'name');
    }

    public function test_quick_video_clears_only_the_target_frame_input(): void
    {
        $a = $this->image();
        $b = $this->image();
        Livewire::test(Video::class)->set('slot', 'start')->call('pickFrame', $a)->set('slot', 'end')->call('pickFrame', $b)
            ->call('clearStart')->assertSet('start', null)->assertSet('end', $b)
            ->set('slot', 'start')->call('pickFrame', $a)->call('clearEnd')->assertSet('start', $a)->assertSet('end', null);
    }
}
