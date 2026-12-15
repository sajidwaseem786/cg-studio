<?php

namespace App\Livewire\Admin;

use App\Models\AdminAudit;
use App\Models\User;
use App\Support\Admin\Access;
use App\Support\Admin\Audit;

/** Role matrix (least privilege) and the append-only admin audit trail. */
class Roles extends AdminPage
{
    protected string $page = 'roles';

    public function export()
    {
        Audit::log('Audit trail exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['utc', 'actor', 'role', 'action', 'target', 'reason', 'ip']);
            AdminAudit::with('user:id,name')->orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $a) {
                    fputcsv($out, [$a->created_at?->toIso8601String(), $a->user?->name, $a->role, $a->action, $a->target, $a->reason, $a->ip]);
                }
            });
            fclose($out);
        }, 'cg-studio-admin-audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function with(): array
    {
        return [
            'matrix' => collect(Access::WRITE)->map(fn ($areas) => $areas === ['*'] ? 'All areas' : ($areas ? implode(', ', array_map([Access::class, 'label'], $areas)) : 'Read-only')),
            'holders' => User::whereNotNull('admin_role')->get(['id', 'name', 'admin_role', 'suspended_at'])->groupBy('admin_role'),
            'audit' => AdminAudit::with('user:id,name')->latest('id')->limit(200)->get()->filter(fn ($a) => $this->matches((string) $a->user?->name, $a->action, (string) $a->target, (string) $a->reason)),
        ];
    }
}
