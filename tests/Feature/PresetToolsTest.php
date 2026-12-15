<?php

namespace Tests\Feature;

use App\Livewire\Presets\AiModels;
use App\Livewire\Presets\Library;
use App\Livewire\Presets\Picker;
use App\Models\AiModelPreset;
use App\Models\LibraryPreset;
use App\Models\Project;
use App\Models\Shot;
use App\Models\User;
use Database\Seeders\LibraryPresetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PresetToolsTest extends TestCase
{
    use RefreshDatabase;

    private function projectWithShot(User $user): array
    {
        $project = $user->projects()->create(['title' => 'Preset test', 'type' => 'short_film', 'duration_minutes' => 8]);
        $shot = Shot::create(['project_id' => $project->id, 'scene_number' => 1, 'shot_number' => '1', 'position' => 1,
            'framing' => 'ms', 'angle' => 'eye', 'movement' => 'static', 'duration_seconds' => 4]);
        session(['cg_active_project' => $project->id]);

        return [$project, $shot];
    }

    public function test_camera_preset_is_applied_to_a_shot_from_the_library(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        $user = User::factory()->create();
        [$project, $shot] = $this->projectWithShot($user);
        $low = LibraryPreset::whereNull('user_id')->where('field', 'camera|angle')->where('name', 'Low angle')->firstOrFail();
        $tele = LibraryPreset::whereNull('user_id')->where('field', 'camera|optics')->where('name', 'Telephoto')->firstOrFail();
        $comp = LibraryPreset::whereNull('user_id')->where('field', 'camera|composition')->where('name', 'Rule of thirds')->firstOrFail();

        foreach ([$low, $tele, $comp] as $p) {
            Livewire::actingAs($user)->test(Library::class)
                ->call('openDetail', $p->id)->set('targetShot', (string) $shot->id)->call('applyToShot')->assertRedirect();
        }
        $shot->refresh();
        $this->assertSame(['low', 135.0], [$shot->angle, (float) $shot->lens_mm]);
        $this->assertStringContainsString('Camera composition: Rule of thirds', $shot->director_notes);
    }

    public function test_director_vision_profile_round_trip(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        $user = User::factory()->create();
        [$project, $shot] = $this->projectWithShot($user);
        $shot->update(['framing' => 'cu', 'angle' => 'high', 'movement' => 'crane', 'lens_mm' => 85]);

        Livewire::actingAs($user)->test(Library::class)
            ->call('openProfile')->set('profile.shot', (string) $shot->id)->set('profile.name', 'Close crane')
            ->call('saveProfile')->assertHasNoErrors()->assertSee('Saved Director Vision profiles')->assertSee('Close crane');

        $profile = LibraryPreset::where('field', 'camera|profile')->firstOrFail();
        $other = Shot::create(['project_id' => $project->id, 'scene_number' => 1, 'shot_number' => '2', 'position' => 2,
            'framing' => 'ws', 'angle' => 'eye', 'movement' => 'static', 'duration_seconds' => 4]);
        Livewire::actingAs($user)->test(Library::class)
            ->call('openDetail', $profile->id)->set('targetShot', (string) $other->id)->call('applyToShot');
        $other->refresh();
        $this->assertSame(['cu', 'high', 'crane', 85.0], [$other->framing, $other->angle, $other->movement, (float) $other->lens_mm]);
    }

    public function test_cannot_apply_to_another_users_shot(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        [$owner, $intruder] = User::factory()->count(2)->create();
        [, $shot] = $this->projectWithShot($owner);
        session(['cg_active_project' => $shot->project_id]);
        $low = LibraryPreset::where('name', 'Low angle')->firstOrFail();

        Livewire::actingAs($intruder)->test(Library::class)
            ->call('openDetail', $low->id)->set('targetShot', (string) $shot->id)->call('applyToShot')->assertHasErrors('targetShot');
        $this->assertSame('eye', $shot->fresh()->angle);
    }

    public function test_custom_preset_reference_media_is_private(): void
    {
        Storage::fake('local');
        $this->seed(LibraryPresetSeeder::class);
        [$owner, $other] = User::factory()->count(2)->create();

        Livewire::actingAs($owner)->test(Library::class)
            ->call('create')->set('form.name', 'Foggy dock')->set('form.value', 'Thick fog')
            ->set('uploads.image', UploadedFile::fake()->image('fog.jpg', 320, 180))
            ->call('save')->assertHasNoErrors();
        $p = LibraryPreset::where('name', 'Foggy dock')->firstOrFail();
        Storage::disk('local')->assertExists($p->media['image']);

        $this->actingAs($owner)->get(route('presets.media', [$p, 'image']))->assertOk();
        $this->actingAs($other)->get(route('presets.media', [$p, 'image']))->assertNotFound();
        $p->update(['is_public' => true]); // PR-10: pending moderation — still private
        $this->actingAs($other)->get(route('presets.media', [$p, 'image']))->assertNotFound();
        $p->forceFill(['moderation_status' => 'public'])->save();
        $this->actingAs($other)->get(route('presets.media', [$p, 'image']))->assertOk();
    }

    public function test_picker_sends_mapped_keys_back_to_the_field(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        $low = LibraryPreset::where('field', 'camera|angle')->where('name', 'Low angle')->firstOrFail();

        Livewire::actingAs(User::factory()->create())->test(Picker::class)
            ->dispatch('open-preset-picker', fields: ['camera|angle'], target: 'pf1')
            ->assertSee('Low angle')->assertSee('SELECT · NO PROMPT REQUIRED')
            ->call('pick', $low->id)
            ->assertDispatched('preset-picked', target: 'pf1', value: 'Low angle', name: 'Low angle', keys: ['angle' => 'low']);
    }

    public function test_saved_ai_model_becomes_the_default(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/presets/ai-models?group=video&task=final')->assertOk()->assertSee('Kling O3 Standard');

        Livewire::actingAs($user)->test(AiModels::class, ['group' => 'video', 'task' => 'final'])
            ->call('selectModel', 'fal-ai/kling-video/o3/standard/image-to-video')->call('save');
        $this->assertSame('fal-ai/kling-video/o3/standard/image-to-video', AiModelPreset::where('user_id', $user->id)->where('task', 'final')->value('model'));

        $this->actingAs($user);
        $this->assertSame('fal-ai/kling-video/o3/standard/image-to-video',
            AiModelPreset::pick('final', \App\Services\Generation\GenerationService::models('video_models')));

        Livewire::actingAs($user)->test(AiModels::class)->set('model', 'not-a-model')->call('save')->assertHasErrors('model');
    }
}
