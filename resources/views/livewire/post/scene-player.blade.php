<div>
    <div class="pagehead">
        <div>
            <div class="eyebrow">PROJECT / {{ strtoupper($project->title) }} / REVIEW</div>
            <h1>Scene SC{{ \App\Models\StoryboardPanel::pad($scene) }}</h1>
            <p class="muted">Plays the scene clip after clip with straight cuts, as it will reach DaVinci Resolve. Missing takes are shown as a black hold of the planned length.</p>
        </div>
        <div class="row">
            @if ($prevScene !== null)<a class="btn" href="{{ route('post.review.scene', [$project, $prevScene]) }}" wire:navigate>← SC{{ \App\Models\StoryboardPanel::pad((string) $prevScene) }}</a>@endif
            @if ($nextScene !== null)<a class="btn" href="{{ route('post.review.scene', [$project, $nextScene]) }}" wire:navigate>SC{{ \App\Models\StoryboardPanel::pad((string) $nextScene) }} →</a>@endif
        </div>
    </div>
    <x-cgux-bar />
    @include('partials.post-nav')

    <div class="row wrap">
        <label class="field">Play<select wire:model.live="which"><option value="current">Newest take of each clip</option><option value="approved">Approved takes only (the export cut)</option></select></label>
    </div>

    <div class="review-layout" wire:key="scene-{{ $which }}"
         x-data="{ clips: @js($clips), i: 0, playing: false, hold: null,
            get clip() { return this.clips[this.i] || null },
            go(n) { clearTimeout(this.hold); this.i = n; this.$nextTick(() => this.start()); },
            start() { const c = this.clip; if (!c) { this.playing = false; return; }
                if (c.src) { const v = this.$refs.v; v.src = c.src; v.play().catch(() => {}); }
                else { this.hold = setTimeout(() => this.ended(), c.planned * 1000); } },
            ended() { if (this.i < this.clips.length - 1) { this.go(this.i + 1); } else { this.playing = false; } },
            playAll() { this.playing = true; this.go(0); } }">
        <div class="panel">
            <div class="scene-screen">
                <video x-ref="v" x-show="clip && clip.src" x-on:ended="playing && ended()" controls playsinline></video>
                <div class="scene-hold" x-show="clip && !clip.src"><span x-text="clip ? 'MISSING · ' + clip.label : ''"></span></div>
            </div>
            <div class="row between wrap">
                <span><b x-text="clip ? clip.label : ''"></b> <small class="muted" x-text="clip && clip.version ? 'take v' + clip.version : ''"></small></span>
                <span class="row"><button type="button" class="primary" x-on:click="playAll()">▶ Play scene</button><a class="btn" x-bind:href="clip ? clip.review : '#'" wire:navigate>Review this clip →</a></span>
            </div>
            <p class="small-text muted" x-text="clip ? clip.action : ''"></p>
        </div>
        <aside class="panel">
            <h4 style="margin-top:0">Clips</h4>
            <ol class="scene-list">
                @foreach ($clips as $n => $c)
                    <li><button type="button" class="link" x-bind:class="{ on: i === {{ $n }} }" x-on:click="go({{ $n }})">{{ $c['label'] }}</button>
                        @if ($c['status'])@include('partials.status-chip', ['status' => $c['status']])@else<span class="muted small-text">no take</span>@endif</li>
                @endforeach
            </ol>
        </aside>
    </div>
</div>
