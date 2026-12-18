<?php

namespace App\Livewire\Admin;

use App\Models\ResolveExport;
use App\Support\Admin\Audit;
use App\Support\Admin\Platform;

/**
 * Export monitor (DaVinci Resolve and, V1.41 AM-008E, InVideo AI packages): manifest metadata only — no admin
 * download of private footage. Integration switches and the default InVideo editing-objectives template.
 * Neither integration has a direct API connection: both are packages the filmmaker imports themselves.
 */
class Exports extends AdminPage
{
    protected string $page = 'exports';

    public bool $resolve = true;

    public bool $invideo = true;

    public string $objectives = '';

    public function mount(): void
    {
        $i = (array) Platform::get('integrations');
        $this->resolve = (bool) ($i['resolve'] ?? true);
        $this->invideo = (bool) ($i['invideo'] ?? true);
        $this->objectives = (string) ($i['invideo_objectives'] ?? '');
    }

    public function saveIntegrations(): void
    {
        $this->authorizeWrite();
        $this->validate(['resolve' => 'boolean', 'invideo' => 'boolean', 'objectives' => 'nullable|string|max:2000']);
        $reason = $this->requireReason();
        $before = Platform::get('integrations');
        $after = ['resolve' => $this->resolve, 'invideo' => $this->invideo, 'invideo_objectives' => trim($this->objectives)];
        Platform::set('integrations', $after);
        Audit::log('Export integrations updated', 'policy:integrations', $reason, ['before' => $before, 'after' => $after]);
        $this->done('Export integrations saved.');
    }

    protected function with(): array
    {
        return [
            'exports' => ResolveExport::with('project:id,title,frame_rate')->latest('id')->limit(200)->get(),
            'inspect' => $this->dialog === 'inspect' ? ResolveExport::with('project:id,title')->find((int) $this->subject) : null,
        ];
    }
}
