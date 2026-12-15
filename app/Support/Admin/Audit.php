<?php

namespace App\Support\Admin;

use App\Models\AdminAudit;

/** Writes the admin audit trail. Never pass secrets, passcodes or private dialogue in $changes. */
class Audit
{
    public static function log(string $action, ?string $target = null, ?string $reason = null, ?array $changes = null): AdminAudit
    {
        $u = auth()->user();

        return AdminAudit::create([
            'user_id' => $u?->id, 'role' => $u?->admin_role, 'action' => mb_substr($action, 0, 120),
            'target' => $target !== null ? mb_substr($target, 0, 190) : null, 'reason' => $reason, 'changes' => $changes,
            'ip' => request()?->ip(),
        ]);
    }
}
