<?php

namespace App\Livewire\Camera;

use App\Models\Project;
use App\Models\Shot;
use App\Services\Generation\GenerationService;
use App\Services\Shots\ShotService;
use App\Support\CameraPresetMap;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Camera movements (V1.40 route camera-library): 66 animated schematic movement references (verbatim
 * prototype artwork) and the custom path intent. Browsing is free. "Use movement" sets the chosen shot's
 * movement and records the exact movement in its director notes. Whether a video model reproduces a
 * movement accurately is not verified per model.
 */
#[Layout('layouts.app')]
#[Title('Camera movements')]
class Library extends Component
{
    #[Url]
    public string $shot = '';

    public string $model = '';

    public string $task = 'video';

    public string $status = '';

    public ?string $last = null;

    public function mount(): void
    {
        $this->model = (string) array_key_first(GenerationService::models('video_models'));
        if ($this->shot === '' && ($p = $this->project())) {
            $this->shot = (string) ($p->shots()->orderBy('position')->value('id') ?? '');
        }
    }

    public function project(): ?Project
    {
        $id = session('cg_active_project');

        return $id ? Project::where('user_id', auth()->id())->find($id) : null;
    }

    private function target(): ?Shot
    {
        $p = $this->project();

        return $p ? $p->shots()->whereKey((int) $this->shot)->first() : null;
    }

    public function useMovement(string $name, ShotService $s): void
    {
        $name = mb_substr(trim($name), 0, 80);
        $shot = $this->target();
        if (! $shot) {
            $this->status = 'Choose a shot of the active project first.';

            return;
        }
        $this->authorize('update', $shot->project);
        $s->update($shot, CameraPresetMap::movementChanges($name, $shot));
        $this->last = $name;
        $this->status = "“{$name}” applied to shot {$shot->code()}.";
    }

    public function render()
    {
        $p = $this->project();

        return view('livewire.camera.library', [
            'p' => $p,
            'shots' => $p ? $p->shots()->orderBy('position')->get() : collect(),
            'models' => GenerationService::models('video_models'),
            'target' => $this->target(),
            'catalog' => file_get_contents(resource_path('views/livewire/camera/catalog.html')),
        ]);
    }
}
