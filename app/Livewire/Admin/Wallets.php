<?php

namespace App\Livewire\Admin;

use App\Models\CoinAllocation;
use App\Models\CoinRequest;
use App\Models\Project;

/** Team wallet oversight: read-only. No privileged transfer, reclaim or force unlock from the Admin Panel. */
class Wallets extends AdminPage
{
    protected string $page = 'wallets';

    protected function with(): array
    {
        $rows = CoinAllocation::latest('id')->limit(300)->get();
        $requests = CoinRequest::latest('id')->limit(50)->get();
        $titles = Project::withTrashed()->whereIn('id', $rows->pluck('project_id')->merge($requests->pluck('project_id')))->pluck('title', 'id');

        return ['rows' => $rows->filter(fn ($a) => $this->matches('ALC-'.$a->id, (string) ($titles[$a->project_id] ?? ''), $a->recipient, $a->kind)), 'requests' => $requests, 'titles' => $titles];
    }
}
