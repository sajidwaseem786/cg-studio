{{-- Story Protection & Department Briefs — V1.40 route story-protection (v27 markup). --}}
<div>
    <x-pagehead title="Story Protection & Department Briefs" lead="Director-controlled information access and task-specific production briefs." eyebrow="CG STUDIO / V1.40" badge="Director only" />
    <div class="v27" id="v27-protection">
        @if ($notice)<p class="v27hint" role="status">ⓘ {{ $notice }}</p>@endif
        @if (! $paid)
            <div class="v27panel">
                <h2>Director-Controlled Collaboration</h2>
                <p class="v27hint">ⓘ Free plan: personal projects only. Choose a paid plan to enable shared project storage, departmental briefs and purchased-coin allocations.</p>
                <a class="btn" href="{{ route('subscriptions.index') }}" wire:navigate>View subscription plans</a>
            </div>
        @else
            <div class="v27panel">
                <div class="v27row"><span class="v27tag">DIRECTOR ONLY · {{ $project->title }}</span><span class="grow"></span><a class="btn" href="{{ route('collab.index', $project) }}" wire:navigate>Team &amp; Collaboration</a></div>
                <h2>Don't Spoil the Story</h2>
                <label class="v27check"><input type="checkbox" wire:click="toggleProtect" @checked($project->protect_story)> Protect narrative information in shared assignments</label>
                <p class="v27hint">ⓘ When enabled, start with task-specific defaults. Only reviewed fields are released. When disabled, normal project permissions still apply; an explicitly published brief is still required.</p>
                @include('livewire.director.partials.scope-selector')
                <div class="v27two">
                    <label>Department<select wire:model.live="dept">@foreach (\App\Models\DepartmentBrief::DEPARTMENTS as $i => $d)<option value="{{ $i }}">{{ $d[0] }}</option>@endforeach</select></label>
                    <label>Assigned member<input id="v27-member" wire:model="member" placeholder="Member name or email" maxlength="120">@error('member')<span class="error">{{ $message }}</span>@enderror</label>
                </div>
                <h3>Authorized information</h3>
                <div class="v27grid">
                    @foreach (\App\Models\DepartmentBrief::FIELDS as $k => $label)
                        <label class="v27check"><input type="checkbox" value="{{ $k }}" wire:model.live="allowed">{{ $label }}</label>
                    @endforeach
                </div>
                <p class="v27hint">ⓘ Dialogue is enabled by default for video shot creation, voice/performance and audio synchronization. Decoration and wardrobe do not receive dialogue by default. Review each excerpt, including asset names and notes, for spoilers.</p>
                <div class="v27row">
                    <button type="button" wire:click="fillBrief">Prepare brief from scene</button>
                    <button type="button" wire:click="$set('quoting', 'brief')">AI-assisted draft · 5<x-coin /> demo</button>
                    <a class="btn" href="{{ route('explanation.index', [$project, 'scene' => $scene, 'scope' => $scope, 'target' => $target]) }}" wire:navigate>Edit master explanation</a>
                </div>
                @if ($quoting)
                    <div class="v27panel" role="dialog" aria-label="Quote">
                        <b>Quote · Department brief assistance</b>
                        <p>5<x-coin /> from your local ledger. This prepares a local draft from the scene, not a live AI result.</p>
                        <div class="v27row"><button type="button" class="primary" wire:click="confirmAiBrief">Confirm · 5 coins</button><button type="button" wire:click="$set('quoting', null)">Cancel</button></div>
                    </div>
                @endif
            </div>

            <div class="v27panel">
                <h2>Department Production Brief</h2>
                <p class="v27hint">ⓘ Edit each excerpt before publishing. Master explanation and confidential notes are never copied automatically. Add only the context needed for this assignment.</p>
                @if ($exp?->approved)
                    <details><summary>Review approved master explanation (director only)</summary><p style="white-space:pre-wrap">{{ $exp->approved['text'] }}</p><button type="button" wire:click="copyExplanation">Copy to reviewed explanation field</button></details>
                @else
                    <small>No approved explanation at this scope. Add a reviewed explanation manually or approve one in Scene Explanation.</small>
                @endif
                @foreach ($allowed as $k)
                    <label wire:key="f-{{ $k }}">{{ \App\Models\DepartmentBrief::FIELDS[$k] }}<textarea rows="3" wire:model="draft.{{ $k }}" placeholder="Only task-relevant information" maxlength="10000"></textarea></label>
                @endforeach
                <div class="v27row">
                    <button type="button" wire:click="$set('preview', 'draft')">Preview as collaborator</button>
                    <button type="button" class="primary" wire:click="publish">Approve &amp; publish brief</button>
                </div>
            </div>

            <div class="v27panel">
                <h2>Published assignments</h2>
                @forelse ($briefs as $b)
                    <div class="v27list" wire:key="b-{{ $b->id }}"><div>
                        <b>{{ $b->department }} · {{ $b->member }}</b>
                        <p>{{ $b->scope }} · {{ $b->target_label }} · v{{ $b->version }} · {{ $b->created_at->format('n/j/Y, g:i:s A') }} @if ($b->scene_key && ($revs[$b->scene_key] ?? null) !== $b->scene_rev)· Scene changed; review again @endif</p>
                        <div class="v27row"><button type="button" wire:click="$set('preview', {{ $b->id }})">Preview assignment</button><button type="button" wire:click="withdraw({{ $b->id }})" wire:confirm="Withdraw this brief?">Withdraw brief</button></div>
                    </div></div>
                @empty
                    <p>No briefs published.</p>
                @endforelse
            </div>

            <div class="v27panel">
                <h2>Context requests</h2>
                @forelse ($requests as $r)
                    <div class="v27list" wire:key="r-{{ $r->id }}"><div>
                        <b>{{ $r->member }}</b><p>{{ $r->text }} · {{ $r->status }}</p>
                        @if ($r->status === 'Pending')<div class="v27row"><button type="button" wire:click="decide({{ $r->id }}, true)">Approve review</button><button type="button" wire:click="decide({{ $r->id }}, false)">Decline</button></div>@endif
                    </div></div>
                @empty
                    <p>Requests from collaborator previews will appear here.</p>
                @endforelse
                <p class="v27hint">ⓘ Approving a request authorizes review, not automatic disclosure. Edit and republish a brief to share additional content.</p>
            </div>
        @endif

        @if ($shown)
            <div class="cg24-dialog" role="dialog" aria-modal="true" aria-label="Collaborator preview" style="position:fixed;inset:5vh auto auto 50%;transform:translateX(-50%);z-index:80;background:var(--panel);border:1px solid var(--line);border-radius:12px;padding:18px"
                x-data x-on:keydown.escape.window="$wire.set('preview', null)">
                <div class="v27">
                    <div class="v27row"><span class="v27tag">COLLABORATOR PREVIEW</span><span class="grow"></span><button type="button" wire:click="$set('preview', null)">Close</button></div>
                    <h2>{{ $shown['dept'] }}</h2>
                    <p>{{ $shown['member'] ?: 'Unassigned' }} · {{ $shown['scope'] }} assignment · {{ $shown['published'] ? 'Published' : 'Draft preview' }}</p>
                    @forelse ($shown['data'] as $k => $v)
                        <div><h3>{{ \App\Models\DepartmentBrief::FIELDS[$k] ?? $k }}</h3><div class="v27brief" style="white-space:pre-wrap">{{ $v }}</div></div>
                    @empty
                        <p>No information selected.</p>
                    @endforelse
                    @if ($shown['published'])
                        <label>Request additional context<textarea wire:model="contextText" placeholder="What information is missing?" maxlength="2000"></textarea>@error('contextText')<span class="error">{{ $message }}</span>@enderror</label>
                        <button type="button" wire:click="sendContextRequest">Send context request</button>
                    @endif
                    <small>Preview simulates what the collaborator will see. Delivery to other accounts arrives with multi-user access.</small>
                </div>
            </div>
        @endif
    </div>
</div>
