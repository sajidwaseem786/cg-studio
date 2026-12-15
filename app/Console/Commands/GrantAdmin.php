<?php

namespace App\Console\Commands;

use App\Models\AdminAudit;
use App\Models\User;
use App\Support\Admin\Access;
use Illuminate\Console\Command;

/** Grants (or removes) an Admin Panel role from the server console — the bootstrap for the first Super Admin. */
class GrantAdmin extends Command
{
    protected $signature = 'cgstudio:admin {email : Account email} {role? : One of the admin roles; omit with --revoke} {--revoke : Remove the admin role}';

    protected $description = 'Grant or revoke a CG Studio Admin Panel role';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No account with this email.');

            return self::FAILURE;
        }
        $role = $this->option('revoke') ? null : $this->argument('role');
        if (! $this->option('revoke') && ! in_array($role, Access::ROLES, true)) {
            $this->error('Role must be one of: '.implode(', ', Access::ROLES));

            return self::FAILURE;
        }
        $old = $user->admin_role;
        $user->forceFill(['admin_role' => $role])->save();
        AdminAudit::create(['user_id' => null, 'role' => 'Console', 'action' => $role ? 'Admin role granted' : 'Admin role revoked',
            'target' => 'user:'.$user->id, 'reason' => 'Server console (cgstudio:admin)', 'changes' => ['role' => [$old, $role]]]);
        $this->info($role ? "{$user->name} is now {$role}." : "{$user->name} no longer has an admin role.");

        return self::SUCCESS;
    }
}
