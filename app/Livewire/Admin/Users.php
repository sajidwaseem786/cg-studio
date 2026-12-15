<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Services\CoinWallet;
use App\Support\Admin\Access;
use App\Support\Admin\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Users & workspaces: account status (suspend / reactivate) and administrator roles.
 * Only a Super Admin grants or removes admin roles; the last active Super Admin cannot be removed or suspended.
 */
class Users extends AdminPage
{
    protected string $page = 'users';

    public string $state = 'active';

    public string $role = '';

    protected function prepare(string $dialog, ?string $subject): void
    {
        $u = User::find((int) $subject);
        $this->state = $u?->suspended_at ? 'suspended' : 'active';
        $this->role = (string) $u?->admin_role;
    }

    public function isSuper(): bool
    {
        return auth()->user()->admin_role === 'Super Admin';
    }

    public function saveUser(): void
    {
        $this->authorizeWrite();
        $this->validate(['state' => 'required|in:active,suspended', 'role' => 'nullable|in:'.implode(',', Access::ROLES)]);
        $reason = $this->requireReason();
        $u = User::findOrFail((int) $this->subject);
        $role = $this->role === '' ? null : $this->role;
        if ($role !== $u->admin_role && ! $this->isSuper()) {
            abort(403, 'Only a Super Admin can change administrator roles.');
        }
        if ($u->id === auth()->id() && ($this->state === 'suspended' || $role !== $u->admin_role)) {
            $this->addError('reason', 'You cannot suspend yourself or change your own role.');

            return;
        }
        $error = DB::transaction(function () use ($u, $role, $reason) {
            $u = User::whereKey($u->id)->lockForUpdate()->first();
            $losesSuper = $u->admin_role === 'Super Admin' && ($role !== 'Super Admin' || $this->state === 'suspended');
            if ($losesSuper && User::where('admin_role', 'Super Admin')->whereNull('suspended_at')->whereKeyNot($u->id)->lockForUpdate()->count() === 0) {
                return 'At least one active Super Admin must remain.';
            }
            $before = ['state' => $u->suspended_at ? 'suspended' : 'active', 'role' => $u->admin_role];
            $u->forceFill(['admin_role' => $role, 'suspended_at' => $this->state === 'suspended' ? ($u->suspended_at ?? now()) : null])->save();
            if ($this->state === 'suspended') {
                DB::table('sessions')->where('user_id', $u->id)->delete(); // sign the account out everywhere
            }
            Audit::log('User updated', 'user:'.$u->id, $reason, ['before' => $before, 'after' => ['state' => $this->state, 'role' => $role]]);

            return null;
        });
        if ($error) {
            $this->addError('reason', $error);

            return;
        }
        $this->done('Account updated.');
    }

    protected function with(): array
    {
        $rows = User::withCount('projects')->orderBy('id')->limit(500)->get()
            ->filter(fn ($u) => $this->matches('U'.$u->id, $u->name, $u->email, (string) $u->admin_role));

        return ['rows' => $rows, 'edit' => $this->dialog === 'user' ? User::find((int) $this->subject) : null];
    }
}
