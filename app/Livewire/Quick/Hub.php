<?php

namespace App\Livewire\Quick;

use App\Models\QuickCreation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Route 02 — Quick Creation: create without opening a film project. */
#[Layout('layouts.app')]
#[Title('Quick Creation')]
class Hub extends QuickPage
{
    public function render()
    {
        return view('livewire.quick.hub', ['count' => QuickCreation::where('user_id', auth()->id())->count(),
            'quickProject' => \App\Models\Project::quickFor(auth()->user())]);
    }
}
