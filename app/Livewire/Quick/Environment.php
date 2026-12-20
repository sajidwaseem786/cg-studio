<?php

namespace App\Livewire\Quick;

use App\Services\Quick\QuickStudio;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use RuntimeException;

/** Route 06 — Environment Creation: reusable locations. "Approve location" saves a new approved version. */
#[Layout('layouts.app')]
#[Title('Environment Creation')]
class Environment extends Character
{
    public string $location = '';

    public string $atmosphere = 'Dusk';

    public string $note = '';

    public array $refs = ['day' => null, 'dusk' => null, 'rain' => null];

    public string $slot = 'day';

    protected string $kind = 'environment';

    protected function slots(): array
    {
        return QuickStudio::ENVIRONMENT_SLOTS;
    }

    protected function fieldsFrom(array $f): array
    {
        return ['location' => $f['location'] ?? '', 'atmosphere' => in_array($f['atmosphere'] ?? '', QuickStudio::ATMOSPHERES, true) ? $f['atmosphere'] : 'Dusk', 'note' => $f['note'] ?? ''];
    }

    protected function fields(): array
    {
        return ['location' => $this->location, 'atmosphere' => in_array($this->atmosphere, QuickStudio::ATMOSPHERES, true) ? $this->atmosphere : 'Dusk', 'note' => $this->note];
    }

    public function approveLocation(): void
    {
        try {
            $qc = $this->quick()->saveVersion(auth()->user(), 'environment', $this->creation(), $this->fields(), $this->refs, true);
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

            return;
        }
        $this->cid = $qc->id;
        $this->version = count($qc->versions());
        $this->notice = "Location approved as version {$this->version}. Earlier versions are kept.";
    }
}
