<?php

namespace App\Livewire\Admin;

use App\Models\LockEvent;
use App\Models\Project;
use App\Models\SectionLock;
use App\Models\User;

/** Read-only lease monitor: no admin force-unlock (only the project Owner / Director may release a lease). */
class Collaboration extends AdminPage
{
    protected string $page = 'collaboration';

    protected function with(): array
    {
        $locks = SectionLock::latest('id')->limit(300)->get();
        $events = LockEvent::latest('id')->limit(50)->get();
        $titles = Project::withTrashed()->whereIn('id', $locks->pluck('project_id')->merge($events->pluck('project_id')))->pluck('title', 'id');
        $names = User::whereIn('id', $locks->pluck('user_id'))->pluck('name', 'id');
        $locks = $locks->filter(fn ($l) => $this->matches('LCK-'.$l->id, (string) ($titles[$l->project_id] ?? ''), $l->section, (string) ($names[$l->user_id] ?? '')));

        return ['locks' => $locks, 'events' => $events, 'titles' => $titles, 'names' => $names, 'active' => SectionLock::where('until', '>', now())->count()];
    }
}
