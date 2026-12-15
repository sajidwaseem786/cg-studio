<?php

namespace App\Livewire\Admin;

use App\Models\ModelOverride;
use App\Support\Admin\Audit;
use App\Support\Admin\PriceBook;

/** Model catalogue: every configured fal.ai endpoint; disabling one removes it from the Studio (PriceBook). */
class Models extends AdminPage
{
    protected string $page = 'models';

    public string $category = 'All';

    public string $execution = 'enabled';

    public const CATEGORIES = ['All', 'Images', 'Videos', 'Voice & Dialogue', 'Sound & Audio', 'Music', '3D & Worlds', 'Analysis & Text', 'Model Training', 'Other Tools'];

    protected function prepare(string $dialog, ?string $subject): void
    {
        $this->execution = ModelOverride::where('model_key', $subject)->value('status') ?? 'enabled';
    }

    public function saveModel(): void
    {
        $this->authorizeWrite();
        abort_unless(isset(PriceBook::catalogue()[$this->subject]), 404);
        $this->validate(['execution' => 'required|in:enabled,disabled']);
        $reason = $this->requireReason();
        $o = ModelOverride::firstOrNew(['model_key' => $this->subject]);
        $old = $o->status ?? 'enabled';
        $o->fill(['status' => $this->execution, 'updated_by' => auth()->id()])->save();
        Audit::log('Model execution '.$this->execution, $this->subject, $reason, ['status' => [$old, $this->execution]]);
        PriceBook::apply();
        $this->done(explode('|', $this->subject)[1].' '.($this->execution === 'enabled' ? 'enabled' : 'disabled — hidden from the Studio').'.');
    }

    protected function with(): array
    {
        $over = ModelOverride::pluck('status', 'model_key');
        $rows = collect(PriceBook::catalogue())->filter(fn ($m) => ($this->category === 'All' || $m['category'] === $this->category)
            && $this->matches($m['id'], (string) ($m['cfg']['label'] ?? ''), $m['category']));

        return ['rows' => $rows, 'over' => $over, 'model' => $this->subject ? (PriceBook::catalogue()[$this->subject] ?? null) : null];
    }
}
