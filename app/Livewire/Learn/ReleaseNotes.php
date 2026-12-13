<?php

namespace App\Livewire\Learn;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Release Notes · V1.40 (route merge-notes): what this build implements and what is still simulated or pending. */
#[Layout('layouts.app')]
#[Title('Release Notes · V1.40.1')]
class ReleaseNotes extends Component
{
    public function render()
    {
        return view('livewire.learn.release-notes');
    }
}
