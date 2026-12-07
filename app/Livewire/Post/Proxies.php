<?php

namespace App\Livewire\Post;

use App\Models\Project;
use App\Services\Post\ResolveExporter;
use App\Services\Post\Timeline;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Proxy Replacement (Method A). The handover says "Method A only, as previously selected" without describing it.
 * Working assumption implemented here (to be confirmed by the Product Owner): the approved take is the proxy;
 * the upscaled master replaces it 1:1 — same clip name, same in/out, same timeline position — and only when the
 * master was made from the CURRENT approved take. No re-edit, no conform, no alternative methods.
 */
#[Layout('layouts.app')]
#[Title('Proxy replacement')]
class Proxies extends Component
{
    public Project $project;

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
    }

    public function render(Timeline $t)
    {
        $code = sprintf('P%03d', $this->project->id);
        $rows = $t->entries($this->project)->map(function ($e) use ($code) {
            $m = $e['model'];
            $take = Timeline::approvedTake($m);
            [$master, $conflict] = ResolveExporter::masterFor($m, $take);
            $state = match (true) {
                ! $take => 'no_take',
                (bool) $conflict => 'outdated',
                (bool) $master => 'replaced',
                default => 'proxy',
            };

            return $e + [
                'take' => $take, 'master' => $master, 'state' => $state,
                'name' => $e['type'] === 'shot' ? "{$code}_{$m->sceneCode()}_{$m->shotCode()}" : "{$code}_BR_…",
                'take_h' => $take ? Timeline::height($take) : null, 'master_h' => $master ? Timeline::height($master) : null,
            ];
        });

        return view('livewire.post.proxies', [
            'rows' => $rows,
            'counts' => $rows->countBy('state')->all(),
        ]);
    }
}
