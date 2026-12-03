<?php

namespace App\Livewire\Projects;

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

    public function render()
    {
        $projects = auth()->user()->projects()
            ->with('stages')
            ->when($this->status, fn($q, $s) => $q->where('status', $s))
            ->latest()
            ->get();

        return view('livewire.projects.index', compact('projects'));
    }
}