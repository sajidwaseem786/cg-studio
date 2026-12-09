<?php

namespace App\Livewire\Projects;

use App\Models\Activity;
use App\Models\Asset;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Projects')]
class Index extends Component
{
    #[Url]
    public string $status = '';

    #[Url]
    public string $q = '';

    public function render()
    {
        $user = auth()->user();
        $term = trim($this->q);

        $projects = $user->projects()
            ->with('stages')
            ->withCount('assets')
            ->when($this->status, fn ($q, $s) => $q->where('status', $s))
            ->when($term !== '', fn ($q) => $q->where('title', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%'))
            ->latest('updated_at')
            ->get();

        return view('livewire.projects.index', ['projects' => $projects]);
    }
}
