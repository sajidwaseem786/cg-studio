<?php

namespace Tests\Feature;

use App\Livewire\Presets\Drawer;
use App\Models\AiGeneration;
use App\Models\AiModelPreset;
use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\Shot;
use App\Models\User;
use App\Services\CoinWallet;
use App\Support\Workspaces;
use Database\Seeders\LibraryPresetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * V1.40 responsive UX amendment: sticky "Apply an existing preset" launcher + preset drawer (Universal Preset
 * Manager) and "Assign to production". Layout / scrolling behaviour is covered by tests/browser (Playwright).
 */
class PresetDrawerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LibraryPresetSeeder::class);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function projectWithShot(): array
    {
        $project = $this->user->projects()->create(['title' => 'Drawer test', 'type' => 'short_film', 'duration_minutes' => 8]);
        $shot = Shot::create(['project_id' => $project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1,
            'framing' => 'ms', 'angle' => 'eye', 'movement' => 'static', 'duration_seconds' => 4]);
        session(['cg_active_project' => $project->id]);

        return [$project, $shot];
    }

    public function test_launcher_and_drawer_render_on_quick_and_project_workspaces_only(): void
    {
        [$project, $shot] = $this->projectWithShot();
        foreach ([route('quick.image'), route('quick.sound'), route('shots.show', [$project, $shot, 'tab' => 'frames']), route('generation.shot', [$project, $shot, 'tab' => 'video']), route('post.index', $project)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Apply an existing preset')
                ->assertSee('Universal Preset Manager · Free application')
                ->assertSee('id="cgux-drawer"', false)
                ->assertSee('Close preset drawer');
        }
        // Not a preset workspace: Quick Creation hub, project list, shot details tab.
        foreach ([route('quick.index'), route('projects.index'), route('shots.show', [$project, $shot])] as $url) {
            $this->get($url)->assertOk()->assertDontSee('id="cgux-drawer"', false)->assertDontSee('cgux-presetbar');
        }
    }

    public function test_assign_to_production_is_collapsed_and_placed_on_the_prototype_routes(): void
    {
        [$project, $shot] = $this->projectWithShot();
        $this->get(route('quick.image'))->assertOk()->assertSee('Assign to production')->assertSee('Unassigned · Quick Creation')
            ->assertSee('<details class="cgux-assign" wire:ignore.self>', false); // collapsed by default (no "open")
        $this->get(route('shots.show', [$project, $shot, 'tab' => 'frames']))->assertOk()->assertSee('Current shot context')->assertSee('Shot assignment follows the selected production shot');
        $this->get(route('generation.shot', [$project, $shot, 'tab' => 'video']))->assertOk()->assertSee('Current shot context');
        $this->get(route('post.index', $project))->assertOk()->assertDontSee('Assign to production');
    }

    public function test_only_compatible_presets_are_listed(): void
    {
        $c = Livewire::test(Drawer::class, ['workspace' => 'quick.sound']);
        $cats = $c->viewData('presets')->pluck('category')->unique()->values()->all();
        $this->assertNotEmpty($cats);
        $this->assertEmpty(array_diff($cats, Workspaces::get('quick.sound')['categories']));
        $c->set('category', 'camera'); // not compatible with Sound & Music: falls back to the workspace categories
        $this->assertEmpty(array_diff($c->viewData('presets')->pluck('category')->unique()->all(), Workspaces::get('quick.sound')['categories']));
    }

    public function test_quick_drawer_is_standalone(): void
    {
        $projects = Project::count();
        Livewire::test(Drawer::class, ['workspace' => 'quick.image'])
            ->assertSet('context', 'Standalone · Image Creation · No project or shot required')
            ->assertSee('Project shot data is not imported.')
            ->assertViewHas('libraries', ['All', 'CG Studio', 'Personal', 'Public']);
        $this->assertSame($projects, Project::count());
    }

    public function test_applying_a_preset_is_free_and_only_fills_the_page(): void
    {
        $balance = CoinWallet::balance($this->user);
        $preset = LibraryPreset::whereNull('user_id')->where('category', 'visual')->firstOrFail();
        $before = LibraryPreset::count();
        $c = Livewire::test(Drawer::class, ['workspace' => 'quick.image'])
            ->call('setTargets', [['key' => 'ta:prompt', 'fields' => [], 'label' => 'Describe the image', 'kind' => 'text'],
                ['key' => 'pf:x', 'fields' => [$preset->field], 'label' => 'Style', 'kind' => 'loader']])
            ->set('presetId', $preset->id)
            ->call('apply')
            // automatic mapping prefers the matching preset loader over free text
            ->assertDispatched('cgux-apply', fn ($n, $p) => $p['targets'] === ['pf:x'] && $p['value'] === $preset->value && $p['mode'] === 'merge');
        $this->assertStringContainsString('free', $c->get('status'));
        $this->assertSame($balance, CoinWallet::balance($this->user));
        $this->assertSame(0, AiGeneration::count());
        $this->assertSame($before, LibraryPreset::count());
    }

    public function test_selective_mode_applies_only_ticked_inputs(): void
    {
        $preset = LibraryPreset::whereNull('user_id')->where('category', 'visual')->firstOrFail();
        Livewire::test(Drawer::class, ['workspace' => 'quick.image'])
            ->call('setTargets', [['key' => 'ta:a', 'label' => 'A', 'kind' => 'text'], ['key' => 'ta:b', 'label' => 'B', 'kind' => 'text']])
            ->set('presetId', $preset->id)->set('mode', 'Selective')->set('chosen', [])
            ->call('apply')->assertNotDispatched('cgux-apply')->assertSet('status', 'Tick at least one input.')
            ->set('chosen', ['ta:b'])->call('apply')
            ->assertDispatched('cgux-apply', fn ($n, $p) => $p['targets'] === ['ta:b'] && $p['mode'] === 'selective');
    }

    public function test_no_matching_input_is_reported_not_applied(): void
    {
        $preset = LibraryPreset::whereNull('user_id')->where('category', 'editorial')->firstOrFail();
        [$project] = $this->projectWithShot();
        Livewire::test(Drawer::class, ['workspace' => 'finishing'])
            ->call('setTargets', [])->set('presetId', $preset->id)->call('apply')
            ->assertNotDispatched('cgux-apply');
    }

    public function test_ai_model_choice_is_the_shared_ai_generation_preset_and_costs_nothing(): void
    {
        $balance = CoinWallet::balance($this->user);
        $models = \App\Support\AiCatalogue::models('image');
        $this->assertNotEmpty($models);
        $id = array_key_last($models);
        Livewire::test(Drawer::class, ['workspace' => 'quick.image'])->call('pickModel', $id)
            ->assertSee('Paid generation still needs a confirmed quote.');
        $this->assertSame($id, AiModelPreset::where('user_id', $this->user->id)->where('task', 'image')->value('model'));
        $this->assertSame($balance, CoinWallet::balance($this->user));
        $this->assertSame(0, AiGeneration::count());
    }

    public function test_unknown_workspace_is_rejected(): void
    {
        Livewire::test(Drawer::class, ['workspace' => 'nope'])->assertStatus(404);
    }
}
