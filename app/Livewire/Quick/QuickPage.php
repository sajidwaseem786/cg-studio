<?php

namespace App\Livewire\Quick;

use App\Models\Project;
use App\Models\QuickCreation;
use App\Services\Quick\QuickStudio;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

/** Shared behaviour of the Quick Creation screens (routes 02–08, My creations). */
abstract class QuickPage extends Component
{
    use WithFileUploads;

    public string $notice = '';

    public bool $quoting = false;

    public $upload = null;

    public function boot(): void
    {
        abort_unless(QuickStudio::enabled(), 404);
    }

    protected function quick(): QuickStudio
    {
        return app(QuickStudio::class);
    }

    /** Stores the pending upload as a creation (free). */
    protected function storeUpload(string $type, array $data = []): ?QuickCreation
    {
        $this->notice = '';
        if (! $this->upload) {
            $this->notice = 'Choose a file first.';

            return null;
        }
        $this->validate(['upload' => 'file|max:'.(config('cgstudio.max_upload_mb', 128) * 1024)]);
        try {
            $qc = $this->quick()->upload(auth()->user(), $this->upload, $type, $data);
        } catch (RuntimeException $e) {
            $this->notice = $e->getMessage();

            return null;
        } finally {
            $this->upload = null;
        }

        return $qc;
    }

    /** Latest creations of a kind, with failed jobs shown as failed. */
    protected function recent(string $kind, int $n = 6): Collection
    {
        return QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())->where('kind', $kind)
            ->latest()->limit($n)->get()->each->syncStatus();
    }

    protected function filmProject(): ?Project
    {
        $id = session('cg_active_project');

        return ($id ? Project::where('user_id', auth()->id())->where('kind', 'film')->find($id) : null)
            ?? Project::where('user_id', auth()->id())->where('kind', 'film')->latest('updated_at')->first();
    }

    protected function fail(RuntimeException $e): void
    {
        $this->notice = $e->getMessage();
        $this->quoting = false;
    }
}
