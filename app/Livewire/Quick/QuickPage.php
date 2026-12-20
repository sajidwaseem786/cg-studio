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

    /** V1.41 AM-013: the open server quote (coins only on the client). */
    public ?string $quoteId = null;

    public ?int $quoteCoins = null;

    /** V1.41 AM-001 / AM-012: instant review focus + latest media filmstrip. */
    public ?int $focus = null;

    public int $stripPage = 1;

    public int $perPage = 8;

    public string $stripQ = '';

    public string $stripPrefix = '';

    /** Properties whose change makes an open quote stale (re-quote required). */
    protected array $quoted = [];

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
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());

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
        $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        $this->quoting = false;
        $this->quoteId = null;
    }

    public function updated(string $name): void
    {
        if (in_array(explode('.', $name)[0], $this->quoted, true)) {
            $this->quoting = false; // any material change needs a fresh quote
            $this->quoteId = null;
        }
        if (in_array($name, ['stripQ', 'stripPrefix', 'perPage'], true)) {
            $this->stripPage = 1;
        }
    }

    /** Issues a server quote for the current settings; the client only receives the coin amount. */
    protected function quote(string $purpose, string $model, array $inputs, ?float $usd, ?array $cfg = null, float $units = 1): bool
    {
        try {
            $q = app(\App\Services\Generation\QuoteService::class)->issue(auth()->user(), null, $purpose, $model, $inputs, $usd,
                \App\Services\Generation\QuoteService::coins($usd, $cfg, $units));
        } catch (RuntimeException $e) {
            $this->fail($e);

            return false;
        }
        $this->quoteId = $q->id;
        $this->quoteCoins = $q->coins;
        $this->quoting = true;

        return true;
    }

    /* ------------------------------------------------------------------ AM-001 instant review */

    public function focusOn(int $id): void
    {
        $this->focus = QuickCreation::where('user_id', auth()->id())->whereKey($id)->value('id');
    }

    public function reviewItem(int $id, string $status): void
    {
        $qc = QuickCreation::where('user_id', auth()->id())->findOrFail($id);
        try {
            $this->quick()->review($qc, $status);
            $this->notice = $status === 'approved' ? 'Approved.' : 'Rejected. The media is kept and stays selectable for comparison and reuse.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function rate(int $assetId, int $stars): void
    {
        $a = \App\Models\Asset::where('project_id', $this->quick()->workspace(auth()->user())->id)->findOrFail($assetId);
        $a->update(['rating' => $a->rating === $stars ? null : max(1, min(5, $stars))]);
    }

    public function stripGo(int $page): void
    {
        $this->stripPage = max(1, $page);
    }

    /** AM-012 latest media of one kind: [items, total, pages, prefixes]. */
    protected function strip(array $kinds): array
    {
        $per = in_array($this->perPage, config('cgstudio.media.page_sizes', [8, 12, 24, 48]), true) ? $this->perPage : 8;
        $q = QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())->whereIn('kind', $kinds)->whereNotNull('asset_id')
            ->when(trim($this->stripQ) !== '', function ($x) {
                $t = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->stripQ)).'%';
                $x->where(fn ($w) => $w->where('title', 'like', $t)->orWhereHas('asset', fn ($a) => $a->where('display_name', 'like', $t)->orWhere('original_filename', 'like', $t)));
            })
            ->when($this->stripPrefix !== '', fn ($x) => $x->whereHas('asset', fn ($a) => $a->where('display_name', 'like', str_replace(['%', '_'], ['\%', '\_'], $this->stripPrefix).'\_%')));
        $total = (clone $q)->count();
        $pages = max(1, (int) ceil($total / $per));
        $this->stripPage = min(max(1, $this->stripPage), $pages);
        $items = $q->latest('id')->skip(($this->stripPage - 1) * $per)->take($per)->get();
        $prefixes = \App\Models\Asset::where('project_id', $this->quick()->workspace(auth()->user())->id)->whereNotNull('display_name')->pluck('display_name')
            ->map(fn ($n) => explode('_', $n)[0])->unique()->sort()->values()->all();

        return [$items, $total, $pages, $prefixes];
    }

    /** The creation shown in instant review: the chosen one, else the newest finished result. */
    protected function focused(array $kinds): ?QuickCreation
    {
        $q = QuickCreation::with('asset.currentVersion', 'generation')->where('user_id', auth()->id())->whereIn('kind', $kinds);

        return ($this->focus ? (clone $q)->find($this->focus) : null)
            ?? $q->whereNotNull('asset_id')->whereNotIn('status', ['generating', 'failed', 'cancelled'])->latest('id')->first();
    }

    /** Running or recently failed jobs of this tool (AM-002 progress survives navigation and reload). */
    protected function activeJobs(array $kinds)
    {
        return QuickCreation::with('generation')->where('user_id', auth()->id())->whereIn('kind', $kinds)->whereNotNull('ai_generation_id')
            ->where(fn ($w) => $w->where('status', 'generating')->orWhere(fn ($f) => $f->whereIn('status', ['failed', 'cancelled'])->where('updated_at', '>=', now()->subHour())))
            ->latest('id')->limit(4)->get()->each->syncStatus()->pluck('generation')->filter();
    }
}
