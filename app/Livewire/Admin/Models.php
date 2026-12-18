<?php

namespace App\Livewire\Admin;

use App\Models\AiCatalogueModel;
use App\Models\ModelOverride;
use App\Services\CoinWallet;
use App\Support\Admin\Audit;
use App\Support\Admin\ModelCatalogue;
use App\Support\Admin\PriceBook;

/**
 * Model catalogue (V1.41 AM-004): one central entry per model — canonical ID, provider routes, category,
 * lifecycle, enabled/default, inputs, constraints, preview, subscription eligibility, cost and coins.
 * Enabled, active entries appear in the Studio tools automatically (PriceBook::apply → ModelCatalogue::apply).
 * A Runware route is used only after an administrator records its capability check against the provider docs.
 */
class Models extends AdminPage
{
    protected string $page = 'models';

    public string $category = 'All';

    public string $execution = 'enabled';

    // catalogue editor
    public string $label = '';

    public string $lifecycle = 'active';

    public bool $isDefault = false;

    public string $primaryProvider = 'fal';

    public string $primaryEndpoint = '';

    public string $secondaryProvider = '';

    public string $secondaryEndpoint = '';

    public array $inputs = [];

    public string $durations = '';

    public bool $cameraMotion = false;

    public bool $requiresEndFrame = false;

    public string $preview = '';

    public array $eligibility = [];

    public string $unitCost = '';

    public string $coins = '';

    public bool $verified = false;

    public string $verifiedNote = '';

    public const CATEGORIES = ['All', 'Images', 'Videos', 'Voice & Dialogue', 'Sound & Audio', 'Music', '3D & Worlds', 'Analysis & Text', 'Model Training', 'Other Tools'];

    public function mount(): void
    {
        ModelCatalogue::sync(); // every configured model has a catalogue entry (never overwrites admin edits)
    }

    private function entry(): ?AiCatalogueModel
    {
        return $this->subject ? AiCatalogueModel::where('model_key', $this->subject)->first() : null;
    }

    protected function prepare(string $dialog, ?string $subject): void
    {
        $this->execution = ModelOverride::where('model_key', $subject)->value('status') ?? 'enabled';
        $e = $subject ? AiCatalogueModel::where('model_key', $subject)->first() : null;
        if (! $e) {
            return;
        }
        if ($e->enabled === false) {
            $this->execution = 'disabled';
        }
        $this->label = $e->label;
        $this->lifecycle = $e->lifecycle;
        $this->isDefault = $e->is_default;
        $this->primaryProvider = $e->primary_provider;
        $this->primaryEndpoint = $e->primary_endpoint;
        $this->secondaryProvider = (string) $e->secondary_provider;
        $this->secondaryEndpoint = (string) $e->secondary_endpoint;
        $this->inputs = (array) $e->inputs;
        $this->durations = implode(', ', (array) ($e->constraints['durations'] ?? []));
        $this->cameraMotion = (bool) ($e->constraints['camera_motion'] ?? false);
        $this->requiresEndFrame = (bool) ($e->constraints['requires_end_frame'] ?? false);
        $this->preview = (string) $e->preview;
        $this->eligibility = array_map('strval', (array) $e->eligibility);
        $this->unitCost = $e->unit_cost !== null ? (string) $e->unit_cost : '';
        $this->coins = $e->coins !== null ? (string) $e->coins : '';
        $this->verified = $e->verified_at !== null;
        $this->verifiedNote = (string) $e->verified_note;
    }

    public function saveModel(): void
    {
        $this->authorizeWrite();
        $e = $this->entry();
        abort_unless($e || isset(PriceBook::catalogue()[$this->subject]), 404);
        $this->validate([
            'execution' => 'required|in:enabled,disabled',
            'label' => 'nullable|string|max:150',
            'lifecycle' => 'required|in:'.implode(',', array_keys(AiCatalogueModel::LIFECYCLES)),
            'primaryProvider' => 'required|in:'.implode(',', array_keys(AiCatalogueModel::PROVIDERS)),
            'primaryEndpoint' => $e ? 'required|string|max:191' : 'nullable',
            'secondaryProvider' => 'nullable|in:'.implode(',', array_keys(AiCatalogueModel::PROVIDERS)),
            'secondaryEndpoint' => 'nullable|string|max:191|required_with:secondaryProvider',
            'inputs.*' => 'in:'.implode(',', array_keys(AiCatalogueModel::INPUTS)),
            'durations' => ['nullable', 'regex:/^\s*\d+(\s*,\s*\d+)*\s*$/'],
            'preview' => 'nullable|string|max:300',
            'eligibility.*' => 'string|max:40',
            'unitCost' => 'nullable|numeric|min:0|max:1000',
            'coins' => 'nullable|integer|min:0|max:1000000',
            'verifiedNote' => 'nullable|string|max:500|required_if:verified,true',
        ], ['durations.regex' => 'Durations are whole seconds separated by commas, e.g. 5, 10.',
            'verifiedNote.required_if' => 'Record where the capability was verified (provider documentation link or test).']);
        $durations = collect(explode(',', $this->durations))->map(fn ($d) => (int) trim($d))->filter()->unique()->sort()->values()->all();
        if ($durations && (max($durations) > 30)) {
            $this->addError('durations', 'Generations are limited to 30 seconds; clips are never split automatically.');

            return;
        }
        $reason = $this->requireReason();

        // Execution status (V1.40 behaviour, kept): an override hides the model from the Studio.
        $o = ModelOverride::firstOrNew(['model_key' => $this->subject]);
        $oldExec = $o->status ?? 'enabled';
        $o->fill(['status' => $this->execution, 'updated_by' => auth()->id()])->save();
        $changes = $oldExec !== $this->execution ? ['status' => [$oldExec, $this->execution]] : [];

        if ($e) {
            $usesRunware = $this->primaryProvider === 'runware' || $this->secondaryProvider === 'runware';
            $before = $e->only(['label', 'lifecycle', 'enabled', 'is_default', 'primary_provider', 'primary_endpoint', 'secondary_provider', 'secondary_endpoint', 'coins', 'unit_cost', 'eligibility']);
            $e->fill([
                'label' => $this->label !== '' ? $this->label : $e->label,
                'lifecycle' => $this->lifecycle, 'enabled' => $this->execution === 'enabled', 'is_default' => $this->isDefault,
                'primary_provider' => $this->primaryProvider, 'primary_endpoint' => trim($this->primaryEndpoint),
                'secondary_provider' => $this->secondaryProvider ?: null, 'secondary_endpoint' => $this->secondaryProvider ? trim($this->secondaryEndpoint) : null,
                'inputs' => array_values($this->inputs),
                'constraints' => array_filter(array_merge((array) $e->constraints, [
                    'durations' => $durations ?: null, 'camera_motion' => $this->cameraMotion ?: null, 'requires_end_frame' => $this->requiresEndFrame ?: null,
                ]), fn ($v) => $v !== null) ?: null,
                'preview' => $this->preview ?: null,
                'eligibility' => $this->eligibility ? array_values($this->eligibility) : null,
                'unit_cost' => $this->unitCost !== '' ? (float) $this->unitCost : null,
                'coins' => $this->coins !== '' ? (int) $this->coins : null,
                'verified_at' => $usesRunware && $this->verified ? ($e->verified_at ?? now()) : null,
                'verified_note' => $this->verifiedNote ?: null,
            ]);
            if ($this->isDefault) {
                AiCatalogueModel::where('category', $e->category)->where('id', '!=', $e->id)->update(['is_default' => false]);
            }
            $e->save();
            foreach ($e->only(array_keys($before)) as $k => $v) {
                if ($before[$k] != $v) {
                    $changes[$k] = [$before[$k], $v];
                }
            }
        }
        Audit::log('Model catalogue updated', $this->subject, $reason, $changes);
        PriceBook::apply();
        $name = $e?->label ?? explode('|', $this->subject)[1];
        $this->done($name.' '.($this->execution === 'enabled' && (! $e || $e->usable()) ? 'saved — available in the Studio' : 'saved — hidden from the Studio').'.');
    }

    protected function with(): array
    {
        $over = ModelOverride::pluck('status', 'model_key');
        $label = fn (AiCatalogueModel $e) => ModelCatalogue::CATEGORY_LABELS[$e->category] ?? 'Other Tools';
        $rows = AiCatalogueModel::orderBy('category')->orderBy('label')->get()
            ->filter(fn ($e) => ($this->category === 'All' || $label($e) === $this->category) && $this->matches($e->primary_endpoint, $e->label, $e->canonical_id, $label($e)))
            ->keyBy('model_key');

        return ['rows' => $rows, 'over' => $over, 'catLabel' => $label, 'model' => $this->entry(),
            'plans' => array_column(CoinWallet::plans(), 'name'),
            'configured' => $this->subject ? (PriceBook::catalogue()[$this->subject] ?? null) : null];
    }
}
