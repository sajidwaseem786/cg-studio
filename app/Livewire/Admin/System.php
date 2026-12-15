<?php

namespace App\Livewire\Admin;

use App\Support\Admin\Audit;
use App\Support\Admin\Platform;

/** Platform settings, including the emergency paid-generation stop (enforced in FalClient before any submit). */
class System extends AdminPage
{
    protected string $page = 'system';

    public array $form = [];

    public function mount(): void
    {
        $this->form = [
            'catalogue_sync_hours' => Platform::get('catalogue_sync_hours'), 'world_cap' => Platform::get('world_cap'),
            'budget_warning' => Platform::get('budget_warning'), 'kill_switch' => (bool) Platform::get('kill_switch'), 'public_sharing' => (bool) Platform::get('public_sharing'),
        ];
    }

    private function check(): void
    {
        $this->validate(['form.catalogue_sync_hours' => 'required|integer|between:1,168', 'form.world_cap' => 'required|integer|between:0,1000000',
            'form.budget_warning' => 'required|integer|between:1,100', 'form.kill_switch' => 'boolean', 'form.public_sharing' => 'boolean']);
        $this->form = array_intersect_key($this->form, array_flip(['catalogue_sync_hours', 'world_cap', 'budget_warning', 'kill_switch', 'public_sharing']));
    }

    public function confirmSave(): void
    {
        $this->authorizeWrite();
        $this->check();
        $this->open('save');
    }

    public function save(): void
    {
        $this->authorizeWrite();
        $this->check();
        $reason = $this->requireReason();
        $before = [];
        foreach ($this->form as $k => $v) {
            $before[$k] = Platform::get($k);
            Platform::set($k, in_array($k, ['kill_switch', 'public_sharing'], true) ? (bool) $v : (int) $v);
        }
        $after = array_map(fn ($v) => is_bool($v) ? $v : (int) $v, $this->form);
        Audit::log(($before['kill_switch'] ?? false) !== $after['kill_switch'] ? ($after['kill_switch'] ? 'Emergency stop ON' : 'Emergency stop OFF') : 'Platform settings updated', 'policy:system', $reason, ['before' => $before, 'after' => $after]);
        $this->done($after['kill_switch'] ? 'Settings saved. Paid generation is stopped for every Studio user.' : 'Platform settings saved.');
    }
}
