<?php

namespace App\Livewire\Admin;

use App\Models\Project;

/** Project registry: operational metadata, quota and readiness only — no access to private media. */
class Projects extends AdminPage
{
    protected string $page = 'projects';

    protected function with(): array
    {
        $rows = Project::with('user:id,name')->withCount(['shots', 'shots as approved_count' => fn ($q) => $q->where('status', 'approved')])->latest('id')->limit(300)->get()
            ->filter(fn ($p) => $this->matches($p->code(), $p->title, (string) $p->user?->name, (string) $p->status));

        return ['rows' => $rows, 'inspect' => $this->dialog === 'inspect' ? Project::with('user:id,name')->withCount(['shots', 'assets', 'characters'])->find((int) $this->subject) : null];
    }
}
