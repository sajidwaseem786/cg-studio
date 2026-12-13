<?php

namespace App\Livewire\Quick;

use App\Models\QuickCreation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/** My creations: browse, inspect, review and reuse standalone creations. */
#[Layout('layouts.app')]
#[Title('My creations')]
class Library extends QuickPage
{
    #[Url]
    public string $kind = '';

    #[Url]
    public ?int $open = null;

    public function show(?int $id): void
    {
        $this->open = $id;
    }

    public function review(int $id, string $status): void
    {
        $qc = QuickCreation::where('user_id', auth()->id())->findOrFail($id);
        try {
            $this->quick()->review($qc, $status);
            $this->notice = $status === 'approved' ? 'Approved.' : 'Rejected. It stays in your library and can still be inspected.';
        } catch (RuntimeException $e) {
            $this->notice = $e->getMessage();
        }
    }

    public function render()
    {
        $items = QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())
            ->when($this->kind !== '' && isset(QuickCreation::KINDS[$this->kind]), fn ($q) => $q->where('kind', $this->kind))
            ->latest()->limit(200)->get()->each->syncStatus();
        $item = $this->open ? QuickCreation::with('asset.versions', 'asset.currentVersion', 'generation')->where('user_id', auth()->id())->find($this->open) : null;

        return view('livewire.quick.library', ['items' => $items, 'item' => $item]);
    }
}
