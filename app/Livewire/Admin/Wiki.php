<?php

namespace App\Livewire\Admin;

use App\Models\VisualCatalogueEntry;
use App\Models\VisualCatalogueRevision;
use App\Support\Admin\VisualRevisions;
use RuntimeException;

/**
 * Mini Wiki & localization: learning text of catalogue entries. Text edits become draft revisions that are
 * approved and published in Visual Catalogue. Only English exists; FR / HT / ES need native-language review.
 */
class Wiki extends AdminPage
{
    protected string $page = 'wiki';

    public string $definition = '';

    public string $instructions = '';

    protected function prepare(string $dialog, ?string $subject): void
    {
        $e = VisualCatalogueEntry::where('vc_id', $subject)->first();
        $this->definition = (string) $e?->definition;
        $this->instructions = (string) $e?->instructions;
    }

    public function saveDraft(): void
    {
        $this->authorizeWrite();
        $this->validate(['definition' => 'required|string|max:5000', 'instructions' => 'nullable|string|max:5000']);
        $reason = $this->requireReason();
        $e = VisualCatalogueEntry::where('vc_id', $this->subject)->firstOrFail();
        try {
            VisualRevisions::draft($e, ['svg' => (string) $e->svg, 'visual_status' => $e->status, 'definition' => $this->definition, 'instructions' => $this->instructions], $reason);
        } catch (RuntimeException $ex) {
            $this->addError('reason', $ex->getMessage());

            return;
        }
        $this->done('Text draft saved. Approve and publish it in Visual Catalogue.');
    }

    protected function with(): array
    {
        $q = VisualCatalogueEntry::query()->select(['id', 'vc_id', 'name', 'category', 'revision', 'definition']);
        if (($s = trim($this->search)) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('category', 'like', $like));
        }
        $rows = $q->orderBy('category')->orderBy('name')->limit(60)->get();

        return [
            'rows' => $rows,
            'drafts' => VisualCatalogueRevision::where('state', 'draft')->whereIn('vc_id', $rows->pluck('vc_id'))->pluck('vc_id')->flip(),
            'missing' => VisualCatalogueEntry::whereNull('definition')->count(),
        ];
    }
}
