<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Services\Post\Timeline;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Scene Review Player: plays every take of a scene back to back, in edit order (straight cuts). */
#[Layout('layouts.app')]
#[Title('Scene review')]
class ScenePlayer extends Component
{
    public Project $project;

    public string $scene;

    /** approved = approved takes (the cut as it will be exported); current = the newest take of every clip. */
    public string $which = 'current';

    public function mount(Project $project, string $scene): void
    {
        $this->authorize('view', $project);
        abort_unless($project->shots()->where('scene_number', $scene)->exists(), 404);
    }

    public function render(Timeline $t)
    {
        $clips = $t->entries($this->project, 'scene', ['scene' => $this->scene])->map(function ($e) {
            $m = $e['model'];
            $v = $this->which === 'approved' ? Timeline::approvedTake($m) : $m->videoAsset?->currentVersion;

            return [
                'label' => $e['label'], 'type' => $e['type'], 'planned' => $e['planned'],
                'src' => $v ? route('assets.file', $v) : null, 'version' => $v?->version, 'status' => $m->videoAsset?->status,
                'review' => $e['type'] === 'shot' ? route('post.review.shot', [$this->project, $m]) : route('post.review.bridge', [$this->project, $m]),
                'action' => $e['type'] === 'shot' ? $m->action : $m->notes,
            ];
        })->values();
        $scenes = $this->project->shots()->pluck('scene_number')->unique()->values();
        $i = $scenes->search($this->scene);

        return view('livewire.post.scene-player', [
            'clips' => $clips,
            'prevScene' => $i > 0 ? $scenes[$i - 1] : null,
            'nextScene' => $i !== false && $i < $scenes->count() - 1 ? $scenes[$i + 1] : null,
        ]);
    }
}
