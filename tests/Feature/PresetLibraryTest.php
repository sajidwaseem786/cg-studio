<?php

namespace Tests\Feature;

use App\Livewire\Presets\Library;
use App\Models\LibraryPreset;
use App\Models\User;
use Database\Seeders\LibraryPresetSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PresetLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_library_shows_the_prototype_categories_and_standard_presets(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        $user = User::factory()->create();

        $this->assertSame(982, LibraryPreset::whereNull('user_id')->count());
        $this->actingAs($user)->get('/presets')->assertOk()
            ->assertSee('PRESET CATEGORIES')->assertSee('Camera angle')->assertSee('Eye level')->assertSee('Standard · free')
            ->assertSee('Names, tags &amp; labels', false);

        Livewire::actingAs($user)->test(Library::class)
            ->call('setCategory', 'voice')->assertSee('Emotion')->assertSee('Whisper')
            ->set('search', 'whisp')->assertSee('Whisper')->assertDontSee('Canadian English');
    }

    public function test_custom_presets_are_private_until_shared(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        [$owner, $other] = User::factory()->count(2)->create();

        Livewire::actingAs($owner)->test(Library::class)
            ->call('create')
            ->set('form.name', 'Rainy dutch')->set('form.tags', 'rain, tense')->set('form.value', 'Dutch tilt 15° in the rain')
            ->call('save')->assertHasNoErrors();

        $p = LibraryPreset::where('name', 'Rainy dutch')->firstOrFail();
        $this->assertSame(['camera', 'camera|angle', ['rain', 'tense']], [$p->category, $p->field, $p->tags]);

        Livewire::actingAs($other)->test(Library::class)->assertDontSee('Rainy dutch');
        $p->update(['is_public' => true]);
        // PR-10: sharing submits the preset for moderation; others see it only after a moderator publishes it.
        Livewire::actingAs($other)->test(Library::class)->assertDontSee('Rainy dutch');
        $p->forceFill(['moderation_status' => 'public'])->save();
        $view = Livewire::actingAs($other)->test(Library::class)->assertSee('Rainy dutch');
        try {
            $view->call('delete', $p->id);
            $this->fail('Another user could delete the preset.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }
        $this->assertModelExists($p);

        Livewire::actingAs($owner)->test(Library::class)->call('delete', $p->id);
        $this->assertModelMissing($p);
    }

    public function test_custom_preset_must_target_a_control_of_the_category(): void
    {
        $this->seed(LibraryPresetSeeder::class);
        Livewire::actingAs(User::factory()->create())->test(Library::class)
            ->call('create')->set('form.field', 'asset|voice|emotion')->set('form.name', 'x')->set('form.value', 'y')
            ->call('save')->assertHasErrors('form.field');
    }
}
