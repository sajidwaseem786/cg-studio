<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Services\Post\ResolveExporter;
use App\Services\Post\ReviewService;
use App\Services\Post\Timeline;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Module 7 overview: where the film stands between generation and the DaVinci Resolve edit. */
#[Layout('layouts.app')]
#[Title('Review & post-production')]
class Index extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function render(ReviewService $review, Timeline $timeline)
    {
        $entries = $timeline->entries($this->project);
        $approved = $entries->filter(fn ($e) => Timeline::approvedTake($e['model']));
        $masters = $approved->filter(fn ($e) => ResolveExporter::masterFor($e['model'], Timeline::approvedTake($e['model']))[0]);
        $planned = $entries->sum('planned');

        return view('livewire.post.index', [
            'counts' => $review->counts($this->project),
            'clips' => $entries->count(),
            'approved' => $approved->count(),
            'masters' => $masters->count(),
            'planned' => $planned,
            'titles' => $this->project->titleAnimations()->with('asset')->get(),
            'jobs' => $this->project->upscaleJobs()->limit(3)->get(),
            'exports' => $this->project->resolveExports()->limit(3)->get(),
        ]);
    }
}
