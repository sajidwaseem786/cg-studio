<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use SoftDeletes;

    public const TYPES = [
        'short_film' => 'Short film',
        'feature_film' => 'Feature film',
        'series_episode' => 'Series episode',
        'documentary' => 'Documentary',
    ];

    public const LANGUAGES = [
        'en' => 'English',
        'fr' => 'Français',
        'ht' => 'Kreyòl ayisyen',
        'es' => 'Español',
    ];

    public const VISIBILITIES = [
        'private' => 'Private',
        'invite_only' => 'Invite-only (future)',
    ];

    public const ASPECT_RATIOS = ['16:9', '2.39:1', '9:16'];
    public const FRAME_RATES = [24, 25, 30];
    public const STATUSES = ['draft', 'active', 'archived'];

    public const STAGES = [
        'story' => 'Story / Synopsis',
        'script' => 'Script',
        'breakdown' => 'Breakdown',
        'storyboard' => 'Storyboard / Animatic',
        'shot_planning' => 'Shot Planning',
        'assets' => 'Requirements / Assets',
    ];

    protected $fillable = [
        'kind',
        'title',
        'type',
        'duration_minutes',
        'primary_language',
        'aspect_ratio',
        'frame_rate',
        'genre_preset_id',
        'target_audience_preset_id',
        'brief_preset_id',
        'visual_approach_preset_id',
        'target_budget_coins',
        'target_delivery_date',
        'visibility',
        'cover_asset_id',
        'spending_estimate',
        'protect_story',
        'collaboration_enabled',
        'status',
    ];

    protected $casts = [
        'spending_estimate' => 'array',
        'protect_story' => 'boolean',
        'collaboration_enabled' => 'boolean',
        'target_delivery_date' => 'date:Y-m-d',
        'duration_minutes' => 'integer',
        'frame_rate' => 'integer',
        'target_budget_coins' => 'integer',
    ];

    /** The user's hidden Quick Creation workspace (standalone creations; never listed in Projects). */
    public static function quickFor(User $user): self
    {
        $p = self::where('user_id', $user->id)->where('kind', 'quick')->first();
        if (! $p) {
            $p = new self(['kind' => 'quick', 'title' => 'Quick Creation', 'type' => 'short_film', 'duration_minutes' => 1, 'aspect_ratio' => '16:9']);
            $p->user_id = $user->id;
            $p->save();
        }

        return $p;
    }

    public function isQuick(): bool
    {
        return $this->kind === 'quick';
    }

    protected static function booted(): void
    {
        static::created(function (Project $project) {
            $project->stages()->createMany(
                collect(array_keys(self::STAGES))->map(fn($s) => ['stage' => $s])->all()
            );
            $project->createDefaultFolders();
            Activity::log($project, 'project.created', 'Project created');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProductionStage::class);
    }

    public function folders(): HasMany
    {
        return $this->hasMany(ProjectFolder::class)->orderBy('position')->orderBy('name');
    }

    public function rootFolders(): HasMany
    {
        return $this->folders()->whereNull('parent_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('id');
    }

    public function characters(): HasMany
    {
        return $this->hasMany(Character::class)->orderBy('position')->orderBy('name');
    }

    public function storyboards(): HasMany
    {
        return $this->hasMany(Storyboard::class)->orderBy('position')->orderBy('id');
    }

    public function shots(): HasMany
    {
        return $this->hasMany(Shot::class)->orderBy('position')->orderBy('id');
    }

    public function bridgeShots(): HasMany
    {
        return $this->hasMany(BridgeShot::class);
    }

    public function upscaleJobs(): HasMany
    {
        return $this->hasMany(UpscaleJob::class)->latest('id');
    }

    public function titleAnimations(): HasMany
    {
        return $this->hasMany(TitleAnimation::class)->orderBy('position')->orderBy('id');
    }

    public function resolveExports(): HasMany
    {
        return $this->hasMany(ResolveExport::class)->latest('id');
    }

    public function reviewComments(): HasMany
    {
        return $this->hasMany(ReviewComment::class);
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(ScreenplayAnalysis::class)->latest('id');
    }

    /** The approved screenplay breakdown later modules build on (characters, storyboards, shots). */
    public function approvedAnalysis(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ScreenplayAnalysis::class)->where('status', 'approved')->latestOfMany('approved_at');
    }

    public function createDefaultFolders(): void
    {
        foreach (config('cgstudio.default_folders') as $i => $f) {
            $this->folders()->firstOrCreate(
                ['parent_id' => null, 'name' => $f['name']],
                ['code' => $f['code'], 'purpose' => $f['purpose'], 'position' => $i + 1, 'is_default' => true]
            );
        }
    }

    /** Flattened folder tree for selects: [id => indented name]. */
    public function folderOptions(): array
    {
        $folders = $this->folders->groupBy(fn ($f) => $f->parent_id ?? 0);
        $out = [];
        $walk = function ($parentId, $depth) use (&$walk, &$out, $folders) {
            foreach ($folders->get($parentId, []) as $f) {
                $out[$f->id] = str_repeat('— ', $depth) . $f->name;
                $walk($f->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** Short project code used in generated filenames, e.g. P001. */
    /** V1.41 AM-012 production prefix: initials of the title (e.g. "The Last Harbour" → TLH), else the project code. */
    public function productionCode(): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', (string) $this->title, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = strtoupper(implode('', array_map(fn ($w) => $w[0], $words)));

        return mb_substr($initials, 0, 6) ?: $this->code();
    }

    public function code(): string
    {
        return 'P' . str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    public function storageBytes(): int
    {
        return (int) AssetVersion::whereIn('asset_id', $this->assets()->select('id'))->sum('size_bytes');
    }

    public function stories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProjectStory::class);
    }

    /** Latest Story & Synopsis version (draft or approved). */
    public function story(): ?ProjectStory
    {
        return $this->stories()->orderByDesc('version')->first();
    }

    public function genre(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'genre_preset_id');
    }

    public function targetAudience(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'target_audience_preset_id');
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'brief_preset_id');
    }

    public function visualApproach(): BelongsTo
    {
        return $this->belongsTo(Preset::class, 'visual_approach_preset_id');
    }

    public function progressPercent(): int
    {
        $total = $this->stages->count();

        return $total ? (int) round($this->stages->where('status', 'approved')->count() / $total * 100) : 0;
    }

    public function nextAction(): ?string
    {
        $pending = $this->stages->firstWhere('status', 'pending');

        return $pending ? 'Approve ' . strtolower(self::STAGES[$pending->stage]) : null;
    }

    public function coverAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'cover_asset_id');
    }

    /**
     * Image on the project's tile: the chosen cover while it is still an approved image of this project,
     * else the first approved shot start frame (edit order), storyboard panel or main character image.
     * Null = the prototype's illustrative art is shown.
     */
    public function coverVersion(): ?AssetVersion
    {
        $approvedImages = fn ($ids) => Asset::with(['approvedVersion', 'currentVersion'])
            ->where('project_id', $this->id)->where('type', 'image')->where('status', 'approved')
            ->whereIn('id', collect($ids)->filter()->all())->get()->keyBy('id');
        $pick = function ($ids) use ($approvedImages) {
            $found = $approvedImages($ids);
            foreach ($ids as $id) {
                if ($a = $found->get($id)) {
                    return $a->approvedVersion ?? $a->currentVersion;
                }
            }

            return null;
        };

        return ($this->cover_asset_id ? $pick([$this->cover_asset_id]) : null)
            ?? $pick($this->shots()->orderBy('position')->pluck('start_frame_asset_id')->all())
            ?? $pick(StoryboardPanel::whereIn('storyboard_id', $this->storyboards()->orderBy('id')->pluck('id'))
                ->orderBy('storyboard_id')->orderBy('position')->pluck('asset_id')->all())
            ?? $pick(CharacterReference::whereIn('character_id', $this->characters()->orderBy('id')->pluck('id'))
                ->where('is_primary', true)->orderBy('character_id')->pluck('asset_id')->all());
    }
}
