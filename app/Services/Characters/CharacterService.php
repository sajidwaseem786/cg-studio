<?php

namespace App\Services\Characters;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\Character;
use App\Models\CharacterLook;
use App\Models\CharacterReference;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CharacterService
{
    public function __construct(private AssetService $assets) {}

    public static function displayName(string $name): string
    {
        return Str::limit(Str::title(mb_strtolower(trim($name))), 100, '');
    }

    public function folder(Character $character): ProjectFolder
    {
        if ($character->folder_id && $character->folder) {
            return $character->folder;
        }
        $root = $character->project->folders()->whereNull('parent_id')->where('code', 'CHR')->firstOrFail();
        $folder = $character->project->folders()->firstOrCreate(
            ['parent_id' => $root->id, 'name' => self::displayName($character->name)],
            ['position' => (int) $root->children()->max('position') + 1]
        );
        $character->update(['folder_id' => $folder->id]);

        return $folder;
    }

    public function create(Project $project, string $name, string $role, array $extra = []): Character
    {
        return DB::transaction(function () use ($project, $name, $role, $extra) {
            $character = $project->characters()->create($extra + [
                'name' => self::displayName($name), 'role' => $role,
                'position' => (int) $project->characters()->max('position') + 1,
            ]);
            $character->looks()->create(['name' => 'Default look', 'is_default' => true]);
            $character->refresh(); // load database defaults (status, role…)
            $this->folder($character);
            Activity::log($project, 'character.created', "Character {$character->name} created");

            return $character;
        });
    }

    /** Creates characters from the approved screenplay breakdown; returns how many were new. */
    public function importFromAnalysis(Project $project): int
    {
        $analysis = $project->approvedAnalysis;
        if (! $analysis) {
            throw new RuntimeException('Approve a screenplay breakdown first (Screenplay & Analysis).');
        }
        // Most dialogue first; ties go to the character in more scenes, then the one who appears first.
        $source = $analysis->characters()->reorder()->where('included', true)
            ->orderByDesc('dialogue_lines')->orderByDesc('scene_count')->orderBy('id')->get();
        $created = 0;
        foreach ($source as $i => $ac) {
            $name = self::displayName($ac->name);
            $existing = $project->characters()->where('name', $name)->first();
            if ($existing) {
                $existing->update(['analysis_character_id' => $ac->id]);

                continue;
            }
            $role = $i === 0 && $ac->dialogue_lines > 0 ? 'lead' : ($ac->dialogue_lines > 0 ? 'supporting' : 'minor');
            $character = $this->create($project, $name, $role, [
                'analysis_character_id' => $ac->id,
                'description' => $ac->description,
            ]);
            $scenes = $analysis->scenes()->get()->filter(fn ($s) => in_array($ac->name, $s->characters ?? [], true))->pluck('number')->values()->all();
            $character->looks()->first()->update(['scenes' => $scenes]);
            $this->attachExistingAssets($character);
            $created++;
        }
        Activity::log($project, 'character.imported', "Imported {$created} characters from the approved screenplay breakdown");

        return $created;
    }

    /** Links images already in the project that are tagged with this character's name. */
    public function attachExistingAssets(Character $character): int
    {
        // Only character images: files in the character's folder, or tagged with the name AND marked as character references.
        // (Shot frames that merely show the character are not identity references.)
        $folderIds = $character->folder ? $character->folder->descendantIds() : [];
        $assets = $character->project->assets()->where('type', 'image')
            ->where(fn ($q) => $q->whereIn('folder_id', $folderIds)
                ->orWhere(fn ($q) => $q->whereRaw('LOWER(character_ref) = ?', [mb_strtolower($character->name)])->where('context', 'character')))
            ->orderBy('id')->get();
        $look = $character->looks()->where('is_default', true)->first();
        $n = 0;
        foreach ($assets as $asset) {
            if ($character->references()->where('asset_id', $asset->id)->exists()) {
                continue;
            }
            $this->attach($character, $asset, $this->guessRole($asset), $look, 'library');
            $n++;
        }

        return $n;
    }

    private function guessRole(Asset $asset): string
    {
        $t = mb_strtolower($asset->title.' '.$asset->original_filename.' '.implode(' ', $asset->tags ?? []));

        return match (true) {
            str_contains($t, 'profile') && str_contains($t, 'right') => 'profile_right',
            str_contains($t, 'profile') => 'profile_left',
            str_contains($t, 'three-quarter') || str_contains($t, '3/4') => 'three_quarter',
            str_contains($t, 'expression') => 'expression',
            str_contains($t, 'wardrobe') || str_contains($t, 'costume') => 'wardrobe',
            str_contains($t, 'full body') || str_contains($t, 'full-body') => 'full_body',
            str_contains($t, 'back view') => 'back',
            str_contains($t, 'hair') => 'hair',
            str_contains($t, 'makeup') => 'makeup',
            str_contains($t, 'portrait') || str_contains($t, 'headshot') => 'portrait_front',
            default => 'other',
        };
    }

    public function attach(Character $character, Asset $asset, string $role, ?CharacterLook $look = null, string $source = 'library', bool $consent = false, ?User $user = null): CharacterReference
    {
        if ($asset->project_id !== $character->project_id || $asset->type !== 'image') {
            throw new RuntimeException('Only images from this project can be character references.');
        }
        if (! array_key_exists($role, CharacterReference::ROLES)) {
            throw new RuntimeException('Unknown reference type.');
        }
        if ($role === 'user_photo' && ! $consent) {
            throw new RuntimeException('Confirm you have the rights and the person’s permission to use their photo.');
        }
        if ($look && $look->character_id !== $character->id) {
            throw new RuntimeException('That look belongs to another character.');
        }
        $hasPrimary = $character->references()->where('is_primary', true)->where('character_look_id', $look?->id)->exists();
        $ref = $character->references()->updateOrCreate(['asset_id' => $asset->id], [
            'character_look_id' => $look?->id,
            'role' => $role,
            'source' => $source,
            'is_primary' => ! $hasPrimary && in_array($role, ['portrait_front', 'three_quarter', 'user_photo', 'full_body'], true),
            'consent_confirmed_at' => $consent ? now() : null,
            'consent_by' => $consent ? $user?->id : null,
        ]);
        if (! $asset->character_ref) {
            $asset->update(['character_ref' => $character->name, 'context' => 'character']);
        }
        Activity::log($character->project, 'character.reference', "{$asset->title} added to {$character->name} as ".$ref->roleLabel(), $asset);

        return $ref;
    }

    public function upload(Character $character, UploadedFile $file, string $role, ?CharacterLook $look, bool $consent, User $user): CharacterReference
    {
        if (AssetService::detectType($file) !== 'image') {
            throw new RuntimeException('Character references must be images (JPG, PNG, WebP…).');
        }
        if ($error = $this->assets->validate($file, $user)) {
            throw new RuntimeException($error);
        }
        if ($role === 'user_photo' && ! $consent) {
            throw new RuntimeException('Confirm you have the rights and the person’s permission to use their photo.');
        }

        return DB::transaction(function () use ($character, $file, $role, $look, $consent, $user) {
            $asset = $this->assets->createFromUpload($character->project, $this->folder($character), $file, $user);
            $asset->update([
                'title' => Str::limit($character->name.' — '.CharacterReference::ROLES[$role][0].($look && ! $look->is_default ? ' ('.$look->name.')' : ''), 150, ''),
                'context' => 'character', 'character_ref' => $character->name, 'tags' => array_values(array_filter(['character', $role, $look?->name])),
            ]);

            return $this->attach($character, $asset, $role, $look, 'upload', $consent, $user);
        });
    }

    public function setPrimary(CharacterReference $ref): void
    {
        $ref->character->references()->where('character_look_id', $ref->character_look_id)->update(['is_primary' => false]);
        $ref->update(['is_primary' => true]);
    }

    /** Why a look cannot be approved yet (shared by the Characters module and Preparation — V1.43 owner decision 2). */
    public function lookApprovalProblem(CharacterLook $look): ?string
    {
        $look->load('references.asset');

        return $look->primaryReference() ? null : "Add at least one reference image to “{$look->name}” before approving it.";
    }

    /** Why a character cannot be approved yet (shared by the Characters module and Preparation). */
    public function characterApprovalProblem(Character $character): ?string
    {
        $default = $character->looks()->where('is_default', true)->first();
        if (! $default || $default->status !== 'approved') {
            return 'Approve the default look (with its main reference image) before approving the character.';
        }
        if (! $character->role || ! $character->name) {
            return 'Name and role are required.';
        }

        return null;
    }

    public function approveLook(CharacterLook $look, User $user): void
    {
        if ($why = $this->lookApprovalProblem($look)) {
            throw new RuntimeException($why);
        }
        $primary = $look->primaryReference();
        DB::transaction(function () use ($look, $primary) {
            // Approving the look is the review of its key image.
            if ($primary->asset->status !== 'approved') {
                if ($primary->asset->status !== 'under_review') {
                    $this->assets->changeStatus($primary->asset, 'under_review', true);
                }
                $this->assets->changeStatus($primary->asset, 'approved');
            }
            $look->update(['status' => 'approved', 'approved_at' => now()]);
            Activity::log($look->character->project, 'character.look_approved', "{$look->character->name}: look “{$look->name}” approved", $primary->asset);
        });
    }

    public function setStatus(Character $character, string $status, User $user): void
    {
        if ($status === 'approved' && ($why = $this->characterApprovalProblem($character))) {
            throw new RuntimeException($why);
        }
        $character->update([
            'status' => $status,
            'approved_at' => $status === 'approved' ? now() : null,
            'approved_by' => $status === 'approved' ? $user->id : null,
        ]);
        Activity::log($character->project, 'character.status', "{$character->name}: ".Character::STATUSES[$status]);
    }

    /** Scene-by-scene continuity: which look is planned in each scene, and any gaps. */
    public function continuity(Character $character): array
    {
        $looks = $character->looks()->get();
        $rows = [];
        foreach ($character->scenes() as $scene) {
            $assigned = $looks->filter(fn ($l) => in_array($scene->number, $l->scenes ?? [], true))->values();
            $issue = match (true) {
                $assigned->isEmpty() => 'No look assigned',
                $assigned->count() > 1 => 'More than one look assigned',
                $assigned->first()->status !== 'approved' => 'Look not approved yet',
                default => null,
            };
            $rows[] = ['scene' => $scene, 'looks' => $assigned, 'issue' => $issue];
        }

        return $rows;
    }
}
