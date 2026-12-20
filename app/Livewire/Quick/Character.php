<?php

namespace App\Livewire\Quick;

use App\Models\QuickCreation;
use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use RuntimeException;

/** Route 05 — Character Creation: reusable cast identity; each save is a new version, approved separately. */
#[Layout('layouts.app')]
#[Title('Character Creation')]
class Character extends QuickPage
{
    #[Url(as: 'id')]
    public ?int $cid = null;

    public string $name = '';

    public string $wardrobe = '';

    public array $refs = ['portrait' => null, 'profile' => null, 'expression' => null];

    public string $slot = 'portrait';

    public int $version = 0;

    protected string $kind = 'character';

    public function mount(): void
    {
        $this->load();
    }

    protected function creation(): ?QuickCreation
    {
        return $this->cid ? QuickCreation::where('user_id', auth()->id())->where('kind', $this->kind)->find($this->cid) : null;
    }

    /** Shows the approved version, else the latest one. */
    protected function load(?int $v = null): void
    {
        $qc = $this->creation();
        $versions = collect($qc?->versions() ?? []);
        $row = $v ? $versions->firstWhere('v', $v) : ($versions->firstWhere('status', 'approved') ?? $versions->last());
        $this->version = (int) ($row['v'] ?? 0);
        $this->fill($this->fieldsFrom($row['fields'] ?? []));
        $this->refs = array_merge(array_fill_keys(array_keys($this->slots()), null), $row['refs'] ?? []);
    }

    protected function slots(): array
    {
        return QuickStudio::CHARACTER_SLOTS;
    }

    protected function fieldsFrom(array $f): array
    {
        return ['name' => $f['name'] ?? '', 'wardrobe' => $f['wardrobe'] ?? ''];
    }

    protected function fields(): array
    {
        return ['name' => $this->name, 'wardrobe' => $this->wardrobe];
    }

    public function open(?int $id): void
    {
        $this->cid = $id ?: null;
        $this->notice = '';
        $this->load();
    }

    public function showVersion(int $v): void
    {
        $this->load($v);
    }

    public function pickRef(int $assetId): void
    {
        try {
            $this->quick()->ownedAsset(auth()->user(), $assetId, 'image');
            $this->refs[array_key_exists($this->slot, $this->slots()) ? $this->slot : array_key_first($this->slots())] = $assetId;
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function clearRef(string $slot): void
    {
        $this->refs[$slot] = null;
    }

    public function uploadRef(): void
    {
        if ($qc = $this->storeUpload('image')) {
            $this->pickRef($qc->asset_id);
            $this->notice = 'Reference saved to My creations (free).';
        }
    }

    public function save(): void
    {
        try {
            $qc = $this->quick()->saveVersion(auth()->user(), $this->kind, $this->creation(), $this->fields(), $this->refs);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->cid = $qc->id;
        $this->version = count($qc->versions());
        $this->notice = "Saved as version {$this->version} (pending). The previously approved look stays available; approve this version when it is right.";
    }

    public function approve(): void
    {
        $qc = $this->creation();
        if (! $qc || ! $this->version) {
            return;
        }
        $this->quick()->approveVersion($qc, $this->version);
        $this->notice = "Version {$this->version} approved · identity locked. Earlier approved versions are archived, not deleted.";
    }

    public function render()
    {
        $qc = $this->creation();

        return view('livewire.quick.'.$this->kind, [
            'qc' => $qc, 'versions' => $qc?->versions() ?? [], 'slots' => $this->slots(),
            'images' => $this->quick()->media(auth()->user(), 'image'),
            'mine' => QuickCreation::where('user_id', auth()->id())->where('kind', $this->kind)->latest()->get(['id', 'title', 'status']),
            'film' => $this->filmProject(),
        ]);
    }
}
