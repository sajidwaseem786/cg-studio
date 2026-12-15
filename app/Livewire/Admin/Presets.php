<?php

namespace App\Livewire\Admin;

use App\Models\LibraryPreset;
use App\Support\Admin\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Presets & public moderation (PR-10). Filmmakers' public submissions arrive as "pending"; only a moderator
 * makes them public. Unpublishing never deletes the preset or work already made with it.
 * Official CG Studio presets are standard presets (no owner) created here.
 */
class Presets extends AdminPage
{
    protected string $page = 'presets';

    public string $decision = 'public';

    public array $draftPreset = ['field' => '', 'name' => '', 'value' => ''];

    public const DECISIONS = ['public' => 'Approve · publish', 'rejected' => 'Reject', 'flagged' => 'Flag for review', 'private' => 'Unpublish (keep private)'];

    protected function prepare(string $dialog, ?string $subject): void
    {
        $this->decision = 'public';
        $this->draftPreset = ['field' => '', 'name' => '', 'value' => ''];
    }

    public function decide(): void
    {
        $this->authorizeWrite();
        $this->validate(['decision' => 'required|in:'.implode(',', array_keys(self::DECISIONS))]);
        $reason = $this->requireReason();
        $p = LibraryPreset::whereNotNull('user_id')->findOrFail((int) $this->subject);
        abort_if($p->user_id === auth()->id(), 403, 'You cannot moderate your own preset.');
        $old = $p->moderation_status;
        $p->forceFill(['moderation_status' => $this->decision, 'is_public' => $this->decision === 'public',
            'moderation_note' => $reason, 'moderated_by' => auth()->id(), 'moderated_at' => now()])->save();
        Audit::log('Preset moderation: '.self::DECISIONS[$this->decision], 'preset:'.$p->id, $reason, ['status' => [$old, $this->decision]]);
        $this->done('“'.$p->name.'” — '.LibraryPreset::MODERATION[$this->decision].'.');
    }

    public function createOfficial(): void
    {
        $this->authorizeWrite();
        $fields = self::fields();
        $this->validate([
            'draftPreset.field' => ['required', fn ($a, $v, $fail) => isset($fields[$v]) ? null : $fail('Choose a control.')],
            'draftPreset.name' => 'required|string|max:120', 'draftPreset.value' => 'required|string|max:4000',
        ]);
        $reason = $this->requireReason();
        $f = $fields[$this->draftPreset['field']];
        $p = DB::transaction(fn () => LibraryPreset::create([
            'user_id' => null, 'category' => $f->category, 'field' => $f->field, 'field_label' => $f->field_label,
            'name' => trim($this->draftPreset['name']), 'value' => trim($this->draftPreset['value']), 'is_public' => false,
            'position' => (int) LibraryPreset::whereNull('user_id')->where('field', $f->field)->max('position') + 1,
        ]));
        Audit::log('Official preset created', 'preset:'.$p->id, $reason, ['field' => $f->field, 'name' => $p->name]);
        $this->done('Official preset “'.$p->name.'” added to the Studio library.');
    }

    /** Controls official presets can target: field => {category, field, field_label}. */
    public static function fields(): array
    {
        return LibraryPreset::whereNull('user_id')->select('category', 'field', 'field_label')->distinct()->orderBy('category')->orderBy('field_label')->get()->keyBy('field')->all();
    }

    protected function with(): array
    {
        $queue = LibraryPreset::with('user:id,name')->whereNotNull('user_id')->where('moderation_status', '!=', 'private')
            ->orderByRaw("CASE moderation_status WHEN 'pending' THEN 0 WHEN 'flagged' THEN 1 WHEN 'public' THEN 2 ELSE 3 END")->latest('updated_at')->limit(300)->get()
            ->filter(fn ($p) => $this->matches($p->name, $p->category, $p->field_label, (string) $p->user?->name, 'PRS-'.$p->id));

        return [
            'queue' => $queue,
            'pending' => LibraryPreset::where('moderation_status', 'pending')->count(),
            'official' => LibraryPreset::whereNull('user_id')->latest('id')->limit(12)->get(),
            'review' => $this->dialog === 'review' ? LibraryPreset::with('user:id,name')->find((int) $this->subject) : null,
            'fields' => $this->dialog === 'official' ? self::fields() : [],
        ];
    }
}
