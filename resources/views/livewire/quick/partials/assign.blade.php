{{-- V1.40 UX amendment: "Assign to production" on a Quick Creation tool. Quick Creation never writes project data. --}}
<x-cgux-assign hint="Optional links" help="Optional links to the current project; Quick Creation assets can remain unassigned. Image and video links are reference associations, not automatic replacements.">
    <div class="c14grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">
        <label class="field">Assigned project<input type="text" value="Unassigned · Quick Creation" readonly aria-readonly="true"></label>
        <label class="field">Assigned shot<input type="text" value="None — standalone" readonly aria-readonly="true"></label>
    </div>
    <div class="row wrap" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
        <a class="btn" href="{{ route('quick.library') }}" wire:navigate>Open My creations</a>
        <a class="btn" href="{{ route('quick.library') }}" wire:navigate title="Select media in My creations, then Copy to a project (free)">Import to a project</a>
    </div>
</x-cgux-assign>
