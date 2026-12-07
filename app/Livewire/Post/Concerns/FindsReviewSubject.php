<?php

namespace App\Livewire\Post\Concerns;

use App\Models\BridgeShot;
use App\Models\Shot;

trait FindsReviewSubject
{
    /** "shot:12" or "bridge:3", always inside this project. */
    protected function subject(string $key): Shot|BridgeShot
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, 0);

        return $type === 'bridge'
            ? BridgeShot::where('project_id', $this->project->id)->findOrFail((int) $id)
            : Shot::where('project_id', $this->project->id)->findOrFail((int) $id);
    }
}
