<?php

namespace App\Livewire\Admin;

use App\Models\ResolveExport;

/** DaVinci Resolve export monitor: manifest metadata only — no admin download of private footage. */
class Exports extends AdminPage
{
    protected string $page = 'exports';

    protected function with(): array
    {
        return [
            'exports' => ResolveExport::with('project:id,title,frame_rate')->latest('id')->limit(200)->get(),
            'inspect' => $this->dialog === 'inspect' ? ResolveExport::with('project:id,title')->find((int) $this->subject) : null,
        ];
    }
}
