<?php

namespace App\Livewire\Admin;

use App\Models\ModelOverride;
use App\Support\Admin\Audit;
use App\Support\Admin\PriceBook;

/** Capability profiles derived from each endpoint's configuration; admins record schema review and notes. */
class Capabilities extends AdminPage
{
    protected string $page = 'capabilities';

    public bool $schemaReviewed = false;

    public string $notes = '';

    public static function native(array $cfg): string
    {
        $out = [];
        if (! empty($cfg['durations'])) {
            $out[] = implode('/', (array) $cfg['durations']).' s';
        }
        if (! empty($cfg['adapter'])) {
            $out[] = $cfg['adapter'];
        }
        if (! empty($cfg['method'])) {
            $out[] = $cfg['method'];
        }

        return $out ? implode(' · ', $out) : 'Declared in configuration';
    }

    public static function refs(array $cfg): string
    {
        return match (true) {
            ($cfg['needs_references'] ?? null) === true => 'Reference-guided (required)',
            ($cfg['needs_references'] ?? null) === false => 'Prompt-guided',
            isset($cfg['adapter']) && str_contains((string) $cfg['adapter'], 't2v') => 'Prompt-guided',
            default => 'Input media per task',
        };
    }

    protected function prepare(string $dialog, ?string $subject): void
    {
        $o = ModelOverride::where('model_key', $subject)->first();
        $this->schemaReviewed = (bool) $o?->schema_reviewed;
        $this->notes = (string) $o?->notes;
    }

    public function saveCapability(): void
    {
        $this->authorizeWrite();
        abort_unless(isset(PriceBook::catalogue()[$this->subject]), 404);
        $this->validate(['notes' => 'nullable|string|max:1000']);
        $reason = $this->requireReason();
        $o = ModelOverride::firstOrNew(['model_key' => $this->subject]);
        $before = ['schema_reviewed' => (bool) $o->schema_reviewed, 'notes' => $o->notes];
        $o->fill(['status' => $o->status ?? 'enabled', 'schema_reviewed' => $this->schemaReviewed, 'notes' => $this->notes ?: null, 'updated_by' => auth()->id()])->save();
        Audit::log('Capability profile updated', $this->subject, $reason, ['before' => $before, 'after' => ['schema_reviewed' => $this->schemaReviewed, 'notes' => $this->notes]]);
        $this->done('Capability profile saved.');
    }

    protected function with(): array
    {
        return [
            'rows' => collect(PriceBook::catalogue())->filter(fn ($m) => $this->matches($m['id'], (string) ($m['cfg']['label'] ?? ''))),
            'over' => ModelOverride::get()->keyBy('model_key'),
            'model' => $this->subject ? (PriceBook::catalogue()[$this->subject] ?? null) : null,
        ];
    }
}
