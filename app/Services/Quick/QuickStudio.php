<?php

namespace App\Services\Quick;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Project;
use App\Models\QuickCreation;
use App\Models\User;
use App\Services\AssetService;
use App\Services\Generation\GenerationService;
use App\Support\MediaDuration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Quick Creation (routes 02–08): standalone creations without a film project.
 * Free work (uploads, character and environment versions, review) happens here; paid generation is in
 * App\Services\Ai\QuickGenerator and always runs after a quotation and confirmation.
 */
class QuickStudio
{
    public const IMAGE_STYLES = [
        'Cinematic' => 'cinematic film still, motivated lighting, shallow depth of field, rich contrast',
        'Natural' => 'natural light, realistic colours, documentary look',
        'Low key' => 'low-key lighting, deep shadows, strong contrast, single motivated light source',
    ];

    /** Aspect ratio → FLUX.2 image_size (≤ about 1 megapixel, so the one-megapixel price applies). */
    public const ASPECTS = [
        '16:9' => 'landscape_16_9', '2.39:1' => ['width' => 1536, 'height' => 640], '9:16' => 'portrait_16_9', '1:1' => 'square_hd',
    ];

    public const MOTIONS = [
        'Dolly in' => 'The camera dollies in slowly toward the subject.',
        'Pan right' => 'The camera pans smoothly to the right.',
        'Static' => 'Locked-off static camera; only the subject moves.',
    ];

    public const PERFORMANCE_PICKS = ['Walk' => 'walking', 'Turn' => 'turning', 'Gesture' => 'gesturing'];

    public const CHARACTER_SLOTS = ['portrait' => 'Lead · portrait', 'profile' => 'Profile view', 'expression' => 'Expression'];

    public const ENVIRONMENT_SLOTS = ['day' => 'Harbour · day', 'dusk' => 'Harbour · dusk', 'rain' => 'Harbour · rain'];

    public const ATMOSPHERES = ['Dusk', 'Day', 'Night'];

    /** Audio library starting points (route 08): description + category. */
    public const SOUND_PRESETS = [
        'Harbour ambience' => ['ambience', 'Harbour ambience: gentle waves against the pier, distant gulls, creaking rigging, light wind.'],
        'Footsteps' => ['sfx', 'Footsteps on wet wooden boards, steady walking pace, close perspective.'],
        'Score cue' => ['music', 'Short cinematic score cue: warm strings and soft piano, hopeful, slow build.'],
    ];

    public const SOUND_CATEGORIES = ['ambience' => 'Ambience', 'sfx' => 'SFX', 'music' => 'Music'];

    private static ?array $movements = null;

    public function __construct(private AssetService $assets) {}

    /**
     * V1.41 AM-016: the canonical camera movement catalogue (66 animated references, canonical VC ids).
     * Falls back to the three V1.40 Quick Creation motions when the catalogue has not been seeded.
     *
     * @return array<int, array{id:string,name:string,svg:string,definition:string,prompt:string}>
     */
    public static function movements(): array
    {
        if (self::$movements !== null) {
            return self::$movements;
        }
        try {
            $rows = \App\Models\VisualCatalogueEntry::where('category', 'camera-movement')->orderBy('id')->get(['vc_id', 'name', 'svg', 'definition', 'instructions']);
        } catch (\Throwable) {
            $rows = collect();
        }
        $out = $rows->map(fn ($e) => ['id' => $e->vc_id, 'name' => $e->name, 'svg' => (string) $e->svg, 'definition' => (string) $e->definition,
            'prompt' => trim('Camera movement: '.$e->name.'. '.((string) ($e->instructions ?: $e->definition)))])->values()->all();
        if (! $out) {
            foreach (self::MOTIONS as $name => $text) {
                $out[] = ['id' => 'QC-'.\Illuminate\Support\Str::slug($name), 'name' => $name, 'svg' => '', 'definition' => $text, 'prompt' => $text];
            }
        }

        return self::$movements = $out;
    }

    /** Prompt text for a movement name (V1.40 names keep their original wording), or null when unknown. */
    public static function motionText(string $name): ?string
    {
        if (isset(self::MOTIONS[$name])) {
            return self::MOTIONS[$name];
        }
        foreach (self::movements() as $m) {
            if (strcasecmp($m['name'], $name) === 0) {
                return \Illuminate\Support\Str::limit($m['prompt'], 400, '');
            }
        }

        return null;
    }

    public static function enabled(): bool
    {
        return (bool) config('cgstudio.quick.enabled', true);
    }

    public function workspace(User $user): Project
    {
        return Project::quickFor($user);
    }

    /* ------------------------------------------------------------------ media */

    /** Stores an uploaded file as a standalone creation (free). */
    public function upload(User $user, UploadedFile $file, ?string $requiredType = null, array $data = []): QuickCreation
    {
        $type = AssetService::detectType($file);
        if ($requiredType && $type !== $requiredType) {
            throw new RuntimeException('Upload '.($requiredType === 'image' ? 'an image (PNG, JPG, WebP…)' : ($requiredType === 'video' ? 'a video (MP4, MOV, WebM…)' : 'an audio file')).'.');
        }
        if (! in_array($type, ['image', 'video', 'audio'], true)) {
            throw new RuntimeException('Upload an image, video or audio file.');
        }
        if ($error = $this->assets->validate($file, $user, $type)) {
            throw new RuntimeException($error);
        }
        $ws = $this->workspace($user);
        $asset = $this->assets->createFromUpload($ws, $this->assets->folderForType($ws, $type), $file, $user);
        $title = mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) ?: ucfirst($type), 0, 150);
        $asset->update(['title' => $title, 'tags' => ['quick-creation', 'upload'], 'context' => 'quick_creation']);
        $kind = $data['kind'] ?? ['image' => 'image', 'video' => 'video', 'audio' => 'audio'][$type];
        unset($data['kind']);
        $qc = QuickCreation::create(['user_id' => $user->id, 'project_id' => $ws->id, 'kind' => $kind, 'title' => $title, 'status' => 'uploaded',
            'asset_id' => $asset->id, 'data' => array_merge(['source' => 'upload', 'media' => $type], $data)]);
        Activity::log($ws, 'quick.upload', "Uploaded {$qc->code()} to My creations (free)");

        return $qc;
    }

    /** Creations whose current file is an image / video the user owns (rejected results stay selectable — V1.41 AM-001). */
    public function media(User $user, string $type): Collection
    {
        return QuickCreation::with('asset.currentVersion')->where('user_id', $user->id)->whereNotNull('asset_id')
            ->whereIn('kind', $type === 'image' ? ['image'] : ['video', 'performance', 'audio']) // characters / environments only point at their images
            ->whereNotIn('status', ['failed', 'cancelled', 'generating'])
            ->whereHas('asset', fn ($q) => $q->where('type', $type))->latest()->limit(60)->get();
    }

    /** Resolves an asset id the user is allowed to use as a reference (must be one of their creations). */
    public function ownedAsset(User $user, ?int $assetId, ?string $type = null): ?Asset
    {
        if (! $assetId) {
            return null;
        }
        $asset = Asset::with('currentVersion')->where('project_id', $this->workspace($user)->id)->find($assetId);
        if (! $asset || ($type && $asset->type !== $type) || ! $asset->currentVersion) {
            throw new RuntimeException('Choose one of your own creations.');
        }

        return $asset;
    }

    public static function seconds(QuickCreation $qc): ?float
    {
        if (isset($qc->data['seconds'])) {
            return (float) $qc->data['seconds'];
        }
        $v = $qc->asset?->currentVersion;
        if (! $v) {
            return null;
        }
        $path = \Illuminate\Support\Facades\Storage::disk($v->disk)->path($v->path);

        return is_file($path) ? MediaDuration::seconds($path, pathinfo($v->path, PATHINFO_EXTENSION)) : null;
    }

    /* ------------------------------------------------------------------ review (free, explicit) */

    public function review(QuickCreation $qc, string $status): void
    {
        if (! in_array($status, ['approved', 'rejected'], true) || ! $qc->asset || in_array($qc->status, ['generating', 'failed', 'cancelled'], true)) {
            throw new RuntimeException('Only a finished creation can be reviewed.');
        }
        app(GenerationService::class)->review($qc->asset, $status);
        $qc->update(['status' => $status]);
        Activity::log($qc->project, 'quick.review', "{$qc->code()} ".($status === 'approved' ? 'approved' : 'rejected'));
    }

    /* ------------------------------------------------------------------ character & environment (free, versioned) */

    /**
     * Saves a new version (never overwrites one). Characters: the new version is Pending until approved.
     * Environments: "Approve location" saves the version and approves it in one explicit action (prototype).
     */
    public function saveVersion(User $user, string $kind, ?QuickCreation $qc, array $fields, array $refs, bool $approve = false): QuickCreation
    {
        abort_unless(in_array($kind, ['character', 'environment'], true), 422);
        $slots = $kind === 'character' ? self::CHARACTER_SLOTS : self::ENVIRONMENT_SLOTS;
        $title = trim((string) ($kind === 'character' ? ($fields['name'] ?? '') : ($fields['location'] ?? '')));
        if ($title === '') {
            throw new RuntimeException($kind === 'character' ? 'Enter the character name.' : 'Enter the location.');
        }
        $clean = [];
        foreach ($slots as $slot => $label) {
            if (! empty($refs[$slot])) {
                $clean[$slot] = $this->ownedAsset($user, (int) $refs[$slot], 'image')->id;
            }
        }
        $ws = $this->workspace($user);
        $qc ??= QuickCreation::create(['user_id' => $user->id, 'project_id' => $ws->id, 'kind' => $kind, 'title' => mb_substr($title, 0, 150), 'status' => 'draft', 'data' => ['versions' => []]]);
        abort_unless($qc->user_id === $user->id && $qc->kind === $kind, 403);
        $versions = $qc->versions();
        if ($approve) {
            foreach ($versions as &$v) {
                if ($v['status'] === 'approved') {
                    $v['status'] = 'archived';
                }
            }
            unset($v);
        }
        $n = count($versions) + 1;
        $versions[] = ['v' => $n, 'fields' => array_map(fn ($x) => mb_substr(trim((string) $x), 0, 500), $fields), 'refs' => $clean,
            'status' => $approve ? 'approved' : 'pending', 'at' => now()->toIso8601String(), 'by' => $user->id];
        $qc->update(['title' => mb_substr($title, 0, 150), 'status' => $approve ? 'approved' : ($qc->status === 'approved' ? 'approved' : 'pending'),
            'asset_id' => $clean[array_key_first($slots)] ?? (reset($clean) ?: $qc->asset_id), 'data' => array_merge($qc->data ?? [], ['versions' => $versions])]);
        Activity::log($ws, "quick.{$kind}", "{$qc->code()} version {$n} saved".($approve ? ' and approved' : ' (pending approval)'));

        return $qc;
    }

    /** Approves one character version; the previously approved version is archived and stays available. */
    public function approveVersion(QuickCreation $qc, int $n): void
    {
        $versions = $qc->versions();
        if (! collect($versions)->firstWhere('v', $n)) {
            throw new RuntimeException('Unknown version.');
        }
        foreach ($versions as &$v) {
            $v['status'] = $v['v'] === $n ? 'approved' : ($v['status'] === 'approved' ? 'archived' : $v['status']);
        }
        unset($v);
        $qc->update(['status' => 'approved', 'data' => array_merge($qc->data ?? [], ['versions' => $versions, 'approved_version' => $n])]);
        Activity::log($qc->project, "quick.{$qc->kind}", "{$qc->code()} version {$n} approved");
    }
}
