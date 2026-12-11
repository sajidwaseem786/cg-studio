{{-- Team & Collaboration — V1.40 route collab (v29 team panel + b30 section locks). --}}
<div>
    <x-pagehead title="Team & Collaboration" lead="See who is working, coordinate access and prevent conflicting edits." :project="$project" />
    <aside class="cg25-pageguide" aria-label="How it works"><span class="cg25-i" aria-hidden="true">i</span><div><strong>How it works</strong><p>Invite collaborators by department, assign tasks with Director Vision notes and take an editing lock before changing a section. Invitations are recorded but no email is sent yet, and invited people do not get account access until multi-user access is connected.</p></div></aside>
    <div class="toolbar" style="margin:12px 0">
        <a class="btn" href="{{ route('projects.overview', $project) }}" wire:navigate>Production coverage map</a>
        <a class="btn" href="{{ route('projects.show', $project) }}" wire:navigate>Dashboard</a>
    </div>
    @if ($notice)<p class="v27hint" role="status">ⓘ {{ $notice }}</p>@endif

    <section class="v29" id="v29-team">
        <div class="v29-kicker">TEAM MANAGEMENT / {{ $project->title }}</div>
        <h2>Email invitations &amp; production roles</h2>
        <p>{{ $l['name'] }} · {{ 1 + $members->count() }}/{{ $l['team'] }} seats used (owner included) · {{ $l['dept'] }} people maximum per department</p>
        <small>Multiple roles use one team seat; each distinct department counts once. Pending invitations reserve seats. No email is sent yet.</small>
        <div class="v29-grid">
            <div class="v29-sub">
                <form wire:submit="sendInvite">
                    <label>Email<input type="email" wire:model="invite.email" required placeholder="artist@example.com">@error('invite.email')<span class="error">{{ $message }}</span>@enderror</label>
                    <label>Department<select wire:model.live="invite.dept">@foreach (array_keys(\App\Models\ProjectMember::ROLES) as $d)<option>{{ $d }}</option>@endforeach</select></label>
                    <label>Role<select wire:model="invite.role">@foreach (\App\Models\ProjectMember::ROLES[$invite['dept']] ?? [] as $r)<option>{{ $r }}</option>@endforeach</select></label>
                    <label>Authority<select wire:model="invite.level">@foreach (\App\Models\ProjectMember::LEVELS as $x)<option>{{ $x }}</option>@endforeach</select></label>
                    <button class="primary" @disabled(! $paid)>Invite / add role</button>
                </form>
                <small>Use the same email to add a role. One Master per department.@if (! $paid) <a href="{{ route('subscriptions.index') }}" wire:navigate>A paid plan is required.</a>@endif</small>
            </div>
            <div class="v29-sub">
                <h3>Preview as collaborator</h3>
                <select wire:model.live="identity" aria-label="Preview as collaborator"><option value="owner">Director / Project Owner</option>@foreach ($accepted as $m)<option value="{{ $m->id }}">{{ $m->email }}</option>@endforeach</select>
                <p>{{ $roleName ?: 'Director' }}</p>
                <small>Preview only — server-side enforcement per collaborator arrives with multi-user access.</small>
                <h3>Department capacity</h3>
                @foreach (array_keys(\App\Models\ProjectMember::ROLES) as $d)
                    <small style="display:block">{{ $d }} · {{ $members->filter(fn ($m) => collect($m->grants)->contains('dept', $d))->count() }}/{{ $l['dept'] }}</small>
                @endforeach
            </div>
        </div>
        <h3>Invitations and members</h3>
        @forelse ($members as $m)
            <div class="v29-assignment" wire:key="m-{{ $m->id }}">
                <b>{{ $m->email }}</b> · {{ $m->status }}@if ($m->status === 'Pending') · expires {{ $m->expires_at?->format('n/j/Y') }}@endif
                <div>
                    @foreach ($m->grants as $i => $g)
                        <div class="v29-row"><span>{{ $g['dept'] }} · {{ $g['role'] }} · {{ $g['level'] }}</span><button type="button" wire:click="memberAction({{ $m->id }}, 'remove-role', {{ $i }})">Remove role</button></div>
                    @endforeach
                </div>
                <div class="v29-row">
                    @if ($m->status === 'Pending')
                        <button type="button" wire:click="memberAction({{ $m->id }}, 'accept')">Simulate acceptance</button>
                        <button type="button" wire:click="memberAction({{ $m->id }}, 'resend')">Simulate resend</button>
                    @endif
                    <button type="button" wire:click="memberAction({{ $m->id }}, 'cancel')" wire:confirm="{{ $m->status === 'Pending' ? 'Cancel this invitation?' : 'Remove this member?' }}">{{ $m->status === 'Pending' ? 'Cancel' : 'Remove member' }}</button>
                </div>
            </div>
        @empty
            <p>No invited members.</p>
        @endforelse

        <div class="v29-sub">
            <h3>Assignment &amp; Director Vision Notes</h3>
            <form wire:submit="assignTask">
                <label>Member<select wire:model="assign.member" required><option value="">Choose accepted member</option>@foreach ($accepted as $m)<option value="{{ $m->id }}">{{ $m->email }}</option>@endforeach</select>@error('assign.member')<span class="error">{{ $message }}</span>@enderror</label>
                <label>Task<select wire:model="assign.task">@foreach (\App\Models\ProjectMember::TASKS as $x)<option>{{ $x }}</option>@endforeach</select></label>
                <label>Scene / shot<input wire:model="assign.scope" required maxlength="120">@error('assign.scope')<span class="error">{{ $message }}</span>@enderror</label>
                <label>Director Vision Notes<textarea wire:model="assign.notes" required maxlength="5000"></textarea>@error('assign.notes')<span class="error">{{ $message }}</span>@enderror</label>
                <label><span><input type="checkbox" wire:model="assign.protect" style="width:auto"> Don't Spoil the Story</span></label>
                <button @disabled(! $paid)>Assign task</button>
            </form>
            <div>
                @foreach ($assignments as $a)
                    <div class="v29-assignment"><b>{{ $a->task }}</b> · {{ $a->scope }}<small style="display:block">{{ $members->firstWhere('id', $a->project_member_id)?->email ?? 'Removed member' }} · {{ $a->notes }}</small><small style="display:block">{{ $a->protect ? 'Story protection requested' : 'Normal access' }} · {{ $a->status }}</small></div>
                @endforeach
            </div>
        </div>
    </section>

    <div class="toolbar" style="margin:12px 0">
        <a class="btn primary" href="{{ route('protection.index', $project) }}" wire:navigate>Don’t Spoil the Story · Department Briefs</a>
        <a class="btn" href="{{ route('wallet.index') }}" wire:navigate>Team Wallet</a>
        <small class="muted">Control which information and purchased coins each collaborator receives.</small>
    </div>

    <div id="collab30-root">
        <section class="b30panel">
            <div class="b30head">
                <div><small>PROJECT WORKSPACE / COLLABORATION</small><h2>Team editing &amp; section locks</h2><p>Exclusive editing leases are stored on the server. Other collaborators can hold them once multi-user access is connected.</p></div>
                <label class="b30toggle"><input type="checkbox" wire:click="toggleCollaboration" @checked($project->collaboration_enabled) @disabled(! $paid)> Collaboration mode</label>
            </div>
            <div class="b30grid">
                <div><h3>Current collaborator</h3><p>{{ auth()->user()->name }} — Director / Project Owner</p></div>
                <div><h3>Team members</h3>
                    <div class="b30row"><b>{{ auth()->user()->name }}</b><small> · Director / Project Owner · You</small></div>
                    @foreach ($accepted as $m)<div class="b30row"><b>{{ $m->email }}</b><small> · {{ collect($m->grants)->pluck('role')->implode(', ') }}</small></div>@endforeach
                </div>
            </div>
        </section>
        <section class="b30panel" wire:poll.30s>
            <h2>Section availability · {{ $project->title }}</h2>
            <p>Exclusive editing leases by project and workflow section. Only the project Director or Project Owner may force an unlock. Done / Finish work releases your lock immediately; a five-minute lease provides a fallback after an unexpected disconnect.</p>
            @foreach (\App\Models\ProjectMember::SECTIONS as [$key, $label, $screens])
                @php $lk = $locks[$key] ?? null; $mine = $lk && $lk->user_id === auth()->id(); @endphp
                <div class="b30lockrow" wire:key="sec-{{ $key }}">
                    <div><b>{{ $label }}</b><small>{{ $screens }} connected screens</small></div>
                    <div>
                        <span class="b30state {{ $lk ? ($mine ? 'mine' : 'other') : 'free' }}">{{ $lk ? '🔒 '.($users[$lk->user_id] ?? '—') : '○ Available' }}</span>
                        <small>{{ $lk ? 'Lease active · '.max(1, (int) ceil(now()->diffInSeconds($lk->until, false) / 60)).' min remaining' : 'No editor holding lock' }}</small>
                    </div>
                    <div class="b30actions">
                        @if ($mine)
                            <button type="button" wire:click="release('{{ $key }}')">Done / Finish work</button>
                        @elseif ($lk)
                            <button type="button" wire:click="$set('forcing', '{{ $key }}')" style="color:#f2c489">Force unlock</button>
                        @else
                            <button type="button" wire:click="acquire('{{ $key }}')" @disabled(! $project->collaboration_enabled)>Start editing</button>
                        @endif
                    </div>
                </div>
                @if ($forcing === $key)
                    <form wire:submit="forceUnlock" class="v29-row"><label>Reason (unsaved work may be affected)<input wire:model="forceReason" required maxlength="200">@error('forceReason')<span class="error">{{ $message }}</span>@enderror</label><button class="primary">Force unlock</button><button type="button" wire:click="$set('forcing', null)">Cancel</button></form>
                @endif
            @endforeach
            <h3>Lock activity history</h3>
            @forelse ($events as $e)
                <div class="b30row"><b>{{ $e->reason }}</b> · {{ $e->section }} · {{ $e->owner }}<small> · {{ $e->actor }} · {{ $e->created_at->format('n/j/Y, g:i A') }}{{ $e->note ? ' · '.$e->note : '' }}</small></div>
            @empty
                <p>No release events yet.</p>
            @endforelse
        </section>
    </div>
</div>
