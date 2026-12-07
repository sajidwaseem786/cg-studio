<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetLink;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoProductionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_builds_complete_example_productions_and_is_idempotent(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // second run must not duplicate

        $user = User::where('email', 'demo@cgstudio.test')->first();
        $this->assertSame(6, $user->projects()->count());

        $main = $user->projects()->where('title', 'The Last Harbour (Demo)')->first();
        $this->assertGreaterThanOrEqual(30, $main->assets()->count());
        foreach (array_keys(Asset::STATUSES) as $status) {
            $this->assertTrue($main->assets()->where('status', $status)->exists(), "missing status {$status}");
        }
        foreach (array_keys(config('cgstudio.asset_types')) as $type) {
            $this->assertTrue($main->assets()->where('type', $type)->exists(), "missing type {$type}");
        }
        $this->assertTrue($main->assets()->whereHas('versions', fn ($q) => $q->where('version', 3))->exists());
        $this->assertGreaterThan(15, AssetLink::count());

        foreach ($main->assets()->with('currentVersion')->get() as $asset) {
            Storage::disk('local')->assertExists($asset->currentVersion->path);
        }

        $this->actingAs($user)->get(route('projects.show', $main))->assertOk()->assertSee('Recent activity');

        // The 2-minute farm demo runs through every module, once.
        $farm = $user->projects()->where('title', "Toffee's Big Tractor Day (Demo)")->sole();
        $this->assertSame(21, $farm->shots()->count());
        $this->assertSame(8, $farm->shots()->whereNotNull('master_asset_id')->count());
        $this->assertSame(2, $farm->upscaleJobs()->count());
        $this->assertSame(1, $farm->resolveExports()->where('status', 'ready')->count());
        $this->assertSame(2, $farm->titleAnimations()->count());
        $this->actingAs($user)->get(route('post.index', $farm))->assertOk()->assertSee('upscaled masters');
    }
}
