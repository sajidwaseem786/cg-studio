<?php

namespace App\Livewire\Director;

use App\Models\Activity;
use App\Models\LockEvent;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\ProjectMember;
use App\Models\SectionLock;
use App\Services\CoinWallet;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Team & Collaboration (V1.40 route collab): email invitations with department roles (seat and per-department
 * capacity from the plan, one Master per department), task assignments with Director Vision notes,
 * and exclusive section editing leases (5-minute lease, Done releases, Director may force unlock with a reason).
 * No email is sent; invited people do not get account access yet (multi-user access is a later phase).
 */
#[Layout('layouts.app')]
#[Title('Team & Collaboration')]
class Collaboration extends Component
{
    public Project $project;

    public array $invite = ['email' => '', 'dept' => 'VFX', 'role' => 'VFX Artist', 'level' => 'Helper'];

    public array $assign = ['member' => '', 'task' => 'VFX', 'scope' => '', 'notes' => '', 'protect' => true];

    public string $identity = 'owner';

    public ?string $forcing = null;

    public string $forceReason = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('update', $project);
        $this->project = $project;
        $first = $project->shots()->orderBy('position')->first();
        $this->assign['scope'] = $first ? 'Scene '.$first->scene_number.' / Shot '.$first->scene_number.'.'.$first->shot_number : '';
        $this->expire();
    }

    private function plan(): array
    {
        return CoinWallet::plan(auth()->user());
    }

    private function expire(): void
    {
        ProjectMember::where('project_id', $this->project->id)->where('status', 'Pending')->where('expires_at', '<', now())->update(['status' => 'Expired']);
    }

    public function updatedInviteDept($v): void
    {
        $this->invite['role'] = ProjectMember::ROLES[$v][0] ?? '';
    }

    public function sendInvite(): void
    {
        $this->validate([
            'invite.email' => 'required|email|max:190',
            'invite.dept' => ['required', Rule::in(array_keys(ProjectMember::ROLES))],
            'invite.role' => ['required', Rule::in(ProjectMember::ROLES[$this->invite['dept']] ?? [])],
            'invite.level' => ['required', Rule::in(ProjectMember::LEVELS)],
        ], [], ['invite.email' => 'email']);
        $l = $this->plan();
        $email = mb_strtolower(trim($this->invite['email']));
        $active = ProjectMember::where('project_id', $this->project->id)->whereIn('status', ['Pending', 'Accepted'])->get();
        $m = $active->firstWhere('email', $email);
        $d = $this->invite['dept'];
        if (! $l['shared'] || (! $m && $active->count() + 1 >= $l['team'])) {
            $this->notice = 'Subscription team capacity reached.';

            return;
        }
        $inDept = fn ($x) => collect($x->grants)->contains(fn ($g) => $g['dept'] === $d);
        if (! ($m && $inDept($m)) && $active->filter($inDept)->count() >= $l['dept']) {
            $this->notice = 'Department capacity reached.';

            return;
        }
        if ($this->invite['level'] === 'Master' && $active->contains(fn ($x) => $x->id !== $m?->id && collect($x->grants)->contains(fn ($g) => $g['dept'] === $d && $g['level'] === 'Master'))) {
            $this->notice = 'This department already has a Master.';

            return;
        }
        $m ??= ProjectMember::create(['project_id' => $this->project->id, 'email' => $email, 'status' => 'Pending', 'grants' => [], 'expires_at' => now()->addDays(7)]);
        $grants = collect($m->grants);
        $i = $grants->search(fn ($g) => $g['dept'] === $d && $g['role'] === $this->invite['role']);
        if ($i !== false) {
            $grants[$i] = array_merge($grants[$i], ['level' => $this->invite['level']]);
        } else {
            $grants->push(['dept' => $d, 'role' => $this->invite['role'], 'level' => $this->invite['level']]);
        }
        $m->update(['grants' => $grants->values()->all()]);
        Activity::log($this->project, 'team.invited', "Invitation recorded for {$email} ({$d} · {$this->invite['role']})");
        $this->invite['email'] = '';
        $this->notice = 'Invitation recorded. No email is sent yet.';
    }

    private function member(int $id): ProjectMember
    {
        return ProjectMember::where('project_id', $this->project->id)->findOrFail($id);
    }

    public function memberAction(int $id, string $a, ?int $index = null): void
    {
        $m = $this->member($id);
        match ($a) {
            'accept' => $m->update(['status' => 'Accepted']),
            'cancel' => $m->update(['status' => 'Cancelled']),
            'resend' => $m->update(['expires_at' => now()->addDays(7)]),
            'remove-role' => (function () use ($m, $index) {
                $g = $m->grants;
                array_splice($g, (int) $index, 1);
                $m->update(['grants' => $g, 'status' => $g ? $m->status : 'Cancelled']);
            })(),
            default => null,
        };
    }

    public function assignTask(): void
    {
        $this->validate([
            'assign.member' => ['required', Rule::exists('project_members', 'id')->where('project_id', $this->project->id)->where('status', 'Accepted')],
            'assign.task' => ['required', Rule::in(ProjectMember::TASKS)],
            'assign.scope' => 'required|string|max:120',
            'assign.notes' => 'required|string|max:5000',
        ], [], ['assign.member' => 'member', 'assign.notes' => 'Director Vision Notes', 'assign.scope' => 'scene / shot']);
        ProjectAssignment::create(['project_id' => $this->project->id, 'project_member_id' => $this->assign['member'], 'task' => $this->assign['task'],
            'scope' => $this->assign['scope'], 'notes' => $this->assign['notes'], 'protect' => (bool) $this->assign['protect']]);
        $this->assign['notes'] = '';
        $this->notice = 'Task assigned.';
    }

    /* ---- section locks ---- */
    private function sweep(): void
    {
        foreach (SectionLock::where('project_id', $this->project->id)->where('until', '<=', now())->get() as $l) {
            $this->event($l, 'Lease expired', 'System');
            $l->delete();
        }
    }

    private function event(SectionLock $l, string $reason, ?string $actor = null, ?string $note = null): void
    {
        LockEvent::create(['project_id' => $this->project->id, 'section' => $l->section, 'owner' => \App\Models\User::find($l->user_id)?->name ?? '—',
            'actor' => $actor ?? auth()->user()->name, 'reason' => $reason, 'note' => $note]);
    }

    public function toggleCollaboration(): void
    {
        if (! CoinWallet::paid(auth()->user())) {
            $this->notice = 'Collaboration mode requires a paid collaboration plan.';

            return;
        }
        $this->sweep();
        $on = ! $this->project->collaboration_enabled;
        if (! $on) {
            if (SectionLock::where('project_id', $this->project->id)->where('user_id', '!=', auth()->id())->exists()) {
                $this->notice = 'Finish or explicitly force-unlock other editing sessions before disabling collaboration.';

                return;
            }
            foreach (SectionLock::where('project_id', $this->project->id)->get() as $l) {
                $this->event($l, 'Collaboration disabled', 'System');
                $l->delete();
            }
        }
        $this->project->update(['collaboration_enabled' => $on]);
    }

    public function acquire(string $section): void
    {
        $this->sweep();
        if (! $this->project->collaboration_enabled || ! collect(ProjectMember::SECTIONS)->contains(fn ($s) => $s[0] === $section)) {
            return;
        }
        $l = SectionLock::where('project_id', $this->project->id)->where('section', $section)->first();
        if ($l && $l->user_id !== auth()->id()) {
            return;
        }
        SectionLock::updateOrCreate(['project_id' => $this->project->id, 'section' => $section], ['user_id' => auth()->id(), 'until' => now()->addMinutes(ProjectMember::LEASE_MINUTES)]);
    }

    public function release(string $section): void
    {
        $l = SectionLock::where('project_id', $this->project->id)->where('section', $section)->where('user_id', auth()->id())->first();
        if ($l) {
            $this->event($l, 'Work completed');
            $l->delete();
        }
    }

    public function forceUnlock(): void
    {
        $this->validate(['forceReason' => 'required|string|max:200'], [], ['forceReason' => 'reason']);
        $l = SectionLock::where('project_id', $this->project->id)->where('section', $this->forcing)->first();
        if ($l && $l->user_id !== auth()->id()) {
            $this->event($l, 'Director forced unlock', null, trim($this->forceReason));
            $l->delete();
        }
        $this->forcing = null;
        $this->forceReason = '';
    }

    public function render()
    {
        $this->sweep();
        $members = ProjectMember::where('project_id', $this->project->id)->whereNotIn('status', ['Cancelled', 'Expired'])->orderBy('id')->get();
        $accepted = $members->where('status', 'Accepted');
        $l = $this->plan();

        return view('livewire.director.collaboration', [
            'members' => $members, 'accepted' => $accepted, 'l' => $l, 'paid' => $l['shared'] && $l['team'] > 1,
            'assignments' => ProjectAssignment::where('project_id', $this->project->id)->latest('id')->get(),
            'locks' => SectionLock::where('project_id', $this->project->id)->get()->keyBy('section'),
            'events' => LockEvent::where('project_id', $this->project->id)->latest('id')->limit(12)->get(),
            'users' => \App\Models\User::whereIn('id', SectionLock::where('project_id', $this->project->id)->pluck('user_id'))->pluck('name', 'id'),
            'roleName' => $this->identity === 'owner' ? 'Director / Project Owner' : collect($accepted->firstWhere('id', (int) $this->identity)?->grants)->pluck('role')->implode(', '),
        ]);
    }
}
