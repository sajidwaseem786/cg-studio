<?php

namespace App\Services\Environments;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Environment;
use App\Models\EnvironmentView;
use App\Models\GenerationQuote;
use App\Models\Project;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Services\Generation\QuoteService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * V1.41.2 AM-022: environment creation starts with settings; the master reference is established (approved) before
 * dependent views. Views are versioned assets: an upload or Quick Load adds a Pending version, approval pins it,
 * a new version never replaces the approved one. View generation selection (ALL / NONE / CUSTOM) is separate from
 * continuity rules. One consolidated quotation covers a batch; approved views are excluded unless regeneration is
 * asked for explicitly. Paid generation stays off until the owner approves the 28-view catalogue.
 */
class EnvironmentService
{
    public const QUOTE_MODEL = 'fal-ai/flux-2-pro/edit';

    public function __construct(private AssetService $assets, private QuoteService $quotes) {}

    /** The proposed catalogue (config + admin overrides), each entry with every required attribute. */
    public static function catalogue(): array
    {
        $out = [];
        $n = 0;
        foreach (config('v1412.environment_views') as $key => [$name, $desc, $orientation, $camera, $categories]) {
            $n++;
            $out[$key] = [
                'id' => 'ENV-VIEW-'.str_pad($n, 2, '0', STR_PAD_LEFT), 'key' => $key, 'n' => $n, 'name' => $name, 'description' => $desc,
                'orientation' => $orientation, 'camera' => $camera, 'categories' => $categories,
                'requires' => $key === 'master' ? [] : ['master'],
                'instruction' => $key === 'master' ? 'Establish the location: '.$desc
                    : "Same location as the approved master reference, shown as: {$name}. Keep building geometry, doors, windows, furniture, roads, vegetation, landmarks, object positions, relative dimensions and orientation identical.",
                'tags' => ['env-view', str_replace('_', '-', $key)],
                'status' => config('v1412.environment_views_active') ? 'active' : 'pending owner approval',
            ];
        }

        return $out;
    }

    /** Small schematic SVG: a plan square with the camera position for oriented views. */
    public static function svg(array $view): string
    {
        $cam = '';
        if ($view['orientation'] !== null) {
            $a = deg2rad($view['orientation'] - 90);
            [$x, $y] = [50 + cos($a) * 38, 50 + sin($a) * 38];
            $cam = sprintf('<circle cx="%.1f" cy="%.1f" r="6" fill="#79dfc2"/><line x1="%.1f" y1="%.1f" x2="50" y2="50" stroke="#79dfc2" stroke-dasharray="3 3"/>', $x, $y, $x, $y);
        } elseif (in_array($view['key'], ['top', 'aerial', 'birds_eye_oblique', 'floor_plan'], true)) {
            $cam = '<circle cx="50" cy="50" r="6" fill="#79dfc2"/><text x="50" y="92" fill="#a4b9c5" font-size="10" text-anchor="middle">above</text>';
        }

        return '<svg viewBox="0 0 100 100" role="img" aria-label="'.e($view['name']).' diagram"><rect x="25" y="25" width="50" height="50" fill="none" stroke="#a4b9c5" stroke-width="2"/>'
            .'<rect x="44" y="71" width="12" height="4" fill="#a4b9c5"/>'.$cam.'</svg>';
    }

    private function can(User $user, Project $project): void
    {
        abort_unless($user->can('update', $project), 403);
    }

    public function create(User $user, Project $project, string $name, ?string $description, array $settings): Environment
    {
        $this->can($user, $project);
        if (trim($name) === '') {
            throw new RuntimeException('Give the environment a name.');
        }
        $settings = array_intersect_key($settings, array_flip(config('v1412.environment_settings')));
        $env = Environment::create(['project_id' => $project->id, 'name' => Str::limit(trim($name), 150, ''), 'description' => $description,
            'settings' => array_filter($settings, 'filled'), 'origin' => array_fill_keys(array_keys(array_filter($settings, 'filled')), 'manual'),
            'view_selection' => 'custom', 'selected_views' => ['master']]);
        Activity::log($project, 'environment.created', "Environment {$env->label()} created");

        return $env;
    }

    /** ALL / NONE / CUSTOM — which views to generate. Does not touch continuity rules. */
    public function select(Environment $env, string $mode, array $keys = []): void
    {
        $all = array_keys(self::catalogue());
        $selected = match ($mode) {
            'all' => $all,
            'none' => [],
            'custom' => array_values(array_intersect($all, $keys)),
            default => throw new RuntimeException('Unknown selection.'),
        };
        $env->update(['view_selection' => $mode, 'selected_views' => $selected]);
    }

    public function view(Environment $env, string $key): ?EnvironmentView
    {
        return $env->views()->with('asset')->where('view_key', $key)->first();
    }

    /** Upload or Quick Load a file for a view: a new Pending version (the approved version stays pinned). */
    public function attach(User $user, Environment $env, string $key, UploadedFile $file): Asset
    {
        $this->can($user, $env->project);
        $cat = self::catalogue();
        abort_unless(isset($cat[$key]), 422);
        if ($key !== 'master' && ! $env->masterApproved()) {
            throw new RuntimeException('Approve the master reference first. Every other view must match it.');
        }
        if ($err = $this->assets->validate($file, $user)) {
            throw new RuntimeException($err);
        }
        return DB::transaction(function () use ($user, $env, $key, $file, $cat) {
            $existing = $this->view($env, $key);
            if ($existing) {
                $this->assets->addVersion($existing->asset, $file, $user, 'Environment view: '.$cat[$key]['name']);
                $asset = $existing->asset->refresh();
            } else {
                $project = $env->project;
                $asset = $this->assets->createFromUpload($project, $this->assets->folderForType($project, 'image'), $file, $user);
                $asset->update(['title' => Str::limit("{$env->display_code} {$env->name} — {$cat[$key]['name']}", 150, ''), 'tags' => array_merge($cat[$key]['tags'], [$env->display_code]),
                    'context' => 'reference', 'description' => $cat[$key]['description']]);
                $env->views()->create(['view_key' => $key, 'asset_id' => $asset->id]);
            }
            if ($key === 'master') {
                $env->update(['master_asset_id' => $asset->id]);
            }
            $this->assets->changeStatus($asset, 'under_review', true);   // Pending review — never auto-approved

            return $asset;
        });
    }

    /** Quick Load: copies the chosen file into a new Pending version; the source asset is never changed. */
    public function attachAsset(User $user, Environment $env, string $key, Asset $source): Asset
    {
        abort_unless($source->project_id === $env->project_id || $source->user_id === $user->id, 403);
        $v = $source->approvedVersion ?? $source->currentVersion;
        abort_unless($v && $source->type === 'image', 422, 'Choose an image.');
        $tmp = tempnam(sys_get_temp_dir(), 'cgenv');
        file_put_contents($tmp, \Illuminate\Support\Facades\Storage::disk($v->disk)->get($v->path));
        try {
            return $this->attach($user, $env, $key, new UploadedFile($tmp, $v->original_filename ?: "view.{$v->extension}", $v->mime_type, null, true));
        } finally {
            @unlink($tmp);
        }
    }

    public function review(User $user, Environment $env, string $key, string $decision): void
    {
        $this->can($user, $env->project);
        $view = $this->view($env, $key) ?? throw new RuntimeException('Nothing to review for this view yet.');
        abort_unless(in_array($decision, ['approved', 'rejected'], true), 422);
        if ($view->asset->status !== 'under_review') {
            $this->assets->changeStatus($view->asset, 'under_review', true);
        }
        $this->assets->changeStatus($view->asset, $decision);
        Activity::log($env->project, 'environment.view_'.$decision, "{$env->label()}: {$key} {$decision}");
    }

    /** Selected views that still need generation (approved ones only when regeneration is explicit). */
    public function pending(Environment $env, bool $regenerate = false, ?array $keys = null): array
    {
        $keys ??= $env->selected_views ?? [];
        $approved = $env->views()->with('asset')->get()->filter(fn ($v) => $v->asset?->approved_version_id)->pluck('view_key')->all();

        return array_values(array_filter($keys, fn ($k) => $k !== 'custom' && ($regenerate || ! in_array($k, $approved, true))));
    }

    /** One consolidated coin quotation for the batch (USD stays server-side). */
    public function quote(User $user, Environment $env, bool $regenerate = false, ?array $keys = null): GenerationQuote
    {
        $this->can($user, $env->project);
        $keys = $this->pending($env, $regenerate, $keys);
        $keys = array_values(array_diff($keys, ['master']));
        if (! $env->masterApproved()) {
            throw new RuntimeException('Approve the master reference first. Views are generated from it.');
        }
        if (! $keys) {
            throw new RuntimeException('No views need generating. Approved views are skipped unless you choose Regenerate.');
        }
        $cfg = config('cgstudio.ai.models.'.self::QUOTE_MODEL);
        $each = GenerationService::estimate($cfg, 1);
        $usd = $each === null ? null : round($each * count($keys), 4);

        return $this->quotes->issue($user, $env->project, 'environment_views', self::QUOTE_MODEL,
            ['environment' => $env->id, 'views' => $keys, 'master' => $env->master?->approved_version_id, 'regenerate' => $regenerate], $usd,
            $usd === null ? null : QuoteService::coins($each, $cfg) * count($keys));
    }

    /** Generation waits for the owner's approval of the view catalogue; nothing is charged meanwhile. */
    public function generate(User $user, Environment $env, string $quoteId): never
    {
        $this->can($user, $env->project);
        if (! config('v1412.environment_views_active')) {
            throw new RuntimeException('Environment view generation opens after the owner approves the view catalogue. Nothing was charged. You can upload or Quick Load views now.');
        }
        throw new RuntimeException('Environment view generation is not connected yet. Nothing was charged.');
    }

    public function saveAsLocationPreset(User $user, Environment $env): void
    {
        $this->can($user, $env->project);
        if (! $env->masterApproved()) {
            throw new RuntimeException('Approve the master reference before saving the environment as a reusable location preset.');
        }
        $env->update(['is_location_preset' => true]);
        \App\Models\LibraryPreset::create(['user_id' => $user->id, 'category' => 'environment', 'field' => 'environment|location', 'field_label' => 'Location',
            'name' => Str::limit($env->name, 180, ''), 'value' => trim($env->name.'. '.($env->description ?? '').' '.collect($env->settings)->map(fn ($v, $k) => str_replace('_', ' ', $k).": {$v}")->implode('; ')),
            'tags' => ['location', $env->display_code], 'meta' => ['environment_id' => $env->id]]);
    }
}
