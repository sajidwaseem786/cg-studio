<?php

namespace App\Livewire\Admin;

use App\Models\PrevizWorld;
use App\Models\Project;
use App\Support\Admin\Platform;

/** 3D world sessions: the Studio's worlds are local geometric rehearsal (free); no paid realtime session exists yet. */
class Worlds extends AdminPage
{
    protected string $page = 'worlds';

    protected function with(): array
    {
        $worlds = PrevizWorld::latest('id')->limit(200)->get();
        $titles = Project::withTrashed()->whereIn('id', $worlds->pluck('project_id'))->pluck('title', 'id');

        return ['worlds' => $worlds, 'titles' => $titles, 'cap' => (int) Platform::get('world_cap')];
    }
}
