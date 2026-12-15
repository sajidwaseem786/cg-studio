<?php

namespace App\Livewire\Admin;

use App\Models\VisualCatalogueEntry;
use App\Models\VisualCatalogueRevision;
use App\Support\Admin\VisualRevisions;
use Livewire\Attributes\Url;
use RuntimeException;

/** Visual Catalogue revisions: draft → approve & publish (VC-04), reject, and rollback as a new revision (VC-05). */
class VisualCatalogue extends AdminPage
{
    protected string $page = 'visual-catalogue';

    #[Url(as: 'category')]
    public string $category = '';

    #[Url(as: 'entry')]
    public string $entry = '';

    public array $form = ['svg' => '', 'visual_status' => '', 'definition' => '', 'instructions' => ''];

    public function select(string $vc): void
    {
        $this->entry = $vc;
        $this->closeDialog();
    }

    protected function prepare(string $dialog, ?string $subject): void
    {
        if ($dialog === 'draft' && ($e = VisualCatalogueEntry::where('vc_id', $this->entry)->first())) {
            $this->form = ['svg' => (string) $e->svg, 'visual_status' => (string) $e->status, 'definition' => (string) $e->definition, 'instructions' => (string) $e->instructions];
        }
    }

    private function run(callable $fn, string $ok): void
    {
        $this->authorizeWrite();
        $reason = $this->requireReason();
        try {
            $fn($reason);
        } catch (RuntimeException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        $this->done($ok);
    }

    public function saveDraft(): void
    {
        $this->validate(['form.definition' => 'nullable|string|max:5000', 'form.instructions' => 'nullable|string|max:5000', 'form.visual_status' => 'nullable|string|max:60']);
        $e = VisualCatalogueEntry::where('vc_id', $this->entry)->firstOrFail();
        $this->run(fn ($reason) => VisualRevisions::draft($e, $this->form, $reason), 'Draft revision saved. The Studio is unchanged until it is approved and published.');
    }

    public function publish(): void
    {
        $r = $this->revision();
        $this->run(fn ($reason) => VisualRevisions::publish($r, $reason), 'Revision '.$r->revision.' published — the Studio now shows it.');
    }

    public function reject(): void
    {
        $r = $this->revision();
        $this->run(fn ($reason) => VisualRevisions::reject($r, $reason), 'Draft revision '.$r->revision.' rejected.');
    }

    public function rollback(): void
    {
        $r = $this->revision();
        $this->run(fn ($reason) => VisualRevisions::rollback($r, $reason), 'Revision '.$r->revision.' restored as a new published revision.');
    }

    private function revision(): VisualCatalogueRevision
    {
        return VisualCatalogueRevision::where('vc_id', $this->entry)->findOrFail((int) $this->subject);
    }

    protected function with(): array
    {
        $q = VisualCatalogueEntry::query()->select(['id', 'vc_id', 'name', 'category', 'status', 'revision']);
        if ($this->category !== '') {
            $q->where('category', $this->category);
        }
        if (($s = trim($this->search)) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('vc_id', 'like', $like));
        }

        return [
            'total' => (clone $q)->count(),
            'entries' => $q->orderBy('category')->orderBy('name')->limit(60)->get(),
            'categories' => VisualCatalogueEntry::select('category')->distinct()->orderBy('category')->pluck('category'),
            'current' => $this->entry !== '' ? VisualCatalogueEntry::where('vc_id', $this->entry)->first() : null,
            'revisions' => $this->entry !== '' ? VisualCatalogueRevision::with('author:id,name')->where('vc_id', $this->entry)->orderByDesc('revision')->get() : collect(),
            'drafts' => VisualCatalogueRevision::where('state', 'draft')->count(),
        ];
    }
}
