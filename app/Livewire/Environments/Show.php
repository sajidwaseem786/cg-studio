<?php

namespace App\Livewire\Environments;

use App\Models\Asset;
use App\Models\Environment;
use App\Models\Project;
use App\Services\Environments\EnvironmentService;
use App\Support\Coins;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/** V1.41.2 AM-022: one environment — settings, master reference, the 28-view catalogue, review and batch quotation. */
#[Layout('layouts.app')]
#[Title('Environment')]
class Show extends Component
{
    use WithFileUploads;

    public Project $project;

    public Environment $environment;

    public array $settings = [];

    public string $description = '';

    public array $uploads = [];

    public ?array $quote = null;

    public bool $regenerate = false;

    public string $notice = '';

    public string $error = '';

    public function mount(Project $project, Environment $environment): void
    {
        $this->authorize('view', $project);
        abort_unless($environment->project_id === $project->id, 404);
        $this->settings = $environment->settings ?? [];
        $this->description = (string) $environment->description;
    }

    private function run(callable $fn, ?string $ok = null): void
    {
        $this->authorize('update', $this->project);
        $this->notice = $this->error = '';
        try {
            $fn();
            if ($ok) {
                $this->notice = $ok;
            }
        } catch (\RuntimeException $e) {
            $this->error = \App\Support\ProviderText::neutral($e->getMessage());
        }
        $this->environment->refresh();
    }

    public function saveSettings(): void
    {
        $this->validate(['settings.*' => 'nullable|string|max:300', 'description' => 'nullable|max:3000']);
        $this->run(function () {
            $allowed = array_intersect_key($this->settings, array_flip(config('v1412.environment_settings')));
            $origin = $this->environment->origin ?? [];
            foreach ($allowed as $k => $v) {
                if (($this->environment->settings[$k] ?? null) !== $v) {
                    $origin['settings.'.$k] = 'manual';   // AM-030: a hand edit is never replaced by the screenplay
                }
            }
            if ($this->description !== (string) $this->environment->description) {
                $origin['description'] = 'manual';
            }
            $this->environment->update(['settings' => array_filter($allowed, 'filled'), 'description' => $this->description ?: null, 'origin' => $origin]);
        }, 'Settings saved.');
    }

    public function select(string $mode): void
    {
        $this->run(fn () => app(EnvironmentService::class)->select($this->environment, $mode, $this->environment->selected_views ?? []));
        $this->quote = null;
    }

    public function toggle(string $key): void
    {
        $sel = $this->environment->selected_views ?? [];
        $sel = in_array($key, $sel, true) ? array_values(array_diff($sel, [$key])) : array_merge($sel, [$key]);
        $this->run(fn () => app(EnvironmentService::class)->select($this->environment, 'custom', $sel));
        $this->quote = null;
    }

    public function updatedUploads($value, $key): void
    {
        $this->validate(["uploads.{$key}" => 'image|max:'.(config('cgstudio.max_upload_mb') * 1024)]);
        $this->run(fn () => app(EnvironmentService::class)->attach(auth()->user(), $this->environment, $key, $this->uploads[$key]), 'Added as a new version, pending review.');
        unset($this->uploads[$key]);
    }

    #[On('quick-loaded')]
    public function quickLoaded(string $target, array $ids): void
    {
        if (! str_starts_with($target, 'envview:') || ! $ids) {
            return;
        }
        $key = substr($target, 8);
        $this->run(fn () => app(EnvironmentService::class)->attachAsset(auth()->user(), $this->environment, $key, Asset::findOrFail($ids[0])), 'Loaded as a new version, pending review.');
    }

    public function review(string $key, string $decision): void
    {
        $this->run(fn () => app(EnvironmentService::class)->review(auth()->user(), $this->environment, $key, $decision), $decision === 'approved' ? 'Approved.' : 'Rejected.');
    }

    public function requestQuote(): void
    {
        $this->run(function () {
            $q = app(EnvironmentService::class)->quote(auth()->user(), $this->environment, $this->regenerate);
            $this->quote = ['id' => $q->id, 'coins' => Coins::labelCoins((int) $q->coins)];
        });
    }

    public function generate(): void
    {
        $this->run(fn () => app(EnvironmentService::class)->generate(auth()->user(), $this->environment, $this->quote['id'] ?? ''));
    }

    public function saveAsPreset(): void
    {
        $this->run(fn () => app(EnvironmentService::class)->saveAsLocationPreset(auth()->user(), $this->environment), 'Saved as a reusable location preset in the Universal Preset Manager.');
    }

    public function render()
    {
        $views = $this->environment->views()->with('asset.currentVersion', 'asset.approvedVersion')->get()->keyBy('view_key');

        return view('livewire.environments.show', ['catalogue' => EnvironmentService::catalogue(), 'views' => $views,
            'pending' => app(EnvironmentService::class)->pending($this->environment, $this->regenerate)]);
    }
}
