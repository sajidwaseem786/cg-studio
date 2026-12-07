<?php

namespace App\Services\Post;

use App\Models\Activity;
use App\Models\AiGeneration;
use App\Models\Asset;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\TitleAnimation;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Title cards and their animation takes (AI via fal.ai, or an uploaded designer file), stored as assets in 06 Final Production / Titles. */
class TitleService
{
    public function __construct(private AssetService $assets) {}

    public function save(Project $project, array $d, ?TitleAnimation $title = null): TitleAnimation
    {
        $d = Validator::make($d, [
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:160'],
            'placement' => ['required', Rule::in(array_keys(TitleAnimation::PLACEMENTS))],
            'style' => ['required', Rule::in(array_keys(TitleAnimation::STYLES))],
            'duration_seconds' => ['required', 'numeric', 'between:2,15'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['duration_seconds' => 'length'])->validate();

        if ($title) {
            $title->update($d);
        } else {
            $title = $project->titleAnimations()->create($d + ['user_id' => auth()->id(), 'position' => (int) $project->titleAnimations()->max('position') + 1]);
            Activity::log($project, 'title.created', "Title card “{$title->title}” added");
        }

        return $title;
    }

    public function prompt(TitleAnimation $t): string
    {
        $style = TitleAnimation::STYLES[$t->style][1] ?? '';
        $genre = $t->project->genre?->name;

        return Str::limit(implode(' ', array_filter([
            'Animated title card'.($genre ? " for a {$genre} film" : '').'.',
            'The main title text reads exactly: "'.$t->title.'".',
            $t->subtitle ? 'Smaller line underneath reads exactly: "'.$t->subtitle.'".' : null,
            "Style: {$style}.",
            $t->notes ? 'Details: '.$t->notes : null,
            'Spell every word exactly as given. The letters animate in, then hold still and fully readable for the last second.',
            'No other text, no logos, no watermark, no people.',
        ])), 2450, '');
    }

    public function folder(Project $project): ProjectFolder
    {
        $root = $project->folders()->whereNull('parent_id')->where('code', 'FIN')->firstOrFail();

        return $project->folders()->firstOrCreate(['parent_id' => $root->id, 'name' => 'Titles'], ['position' => (int) $root->children()->max('position') + 1]);
    }

    /** Every take (AI or upload) is a new version of the title's asset. */
    public function storeVideo(TitleAnimation $t, UploadedFile $file, User $user, string $note, ?AiGeneration $gen = null): Asset
    {
        if (($error = $this->assets->validate($file, $user, 'video'))) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($t, $file, $user, $note, $gen) {
            if ($t->asset) {
                $version = $this->assets->addVersion($t->asset, $file, $user, $note);
                $asset = $t->asset->refresh();
                $asset->update(['status' => $asset->approved_version_id === $version->id ? 'approved' : 'draft']);
            } else {
                $asset = $this->assets->createFromUpload($t->project, $this->folder($t->project), $file, $user);
                $asset->update(['title' => Str::limit('Title — '.$t->title, 150, ''), 'context' => 'final', 'tags' => ['title-animation', $t->placement], 'description' => $note]);
                $asset->update(['base_name' => $this->assets->generateBaseName($t->project, 'video', 'title '.$t->title, [], $asset->id)]);
                $t->update(['asset_id' => $asset->id]);
                $version = $asset->currentVersion;
                $version->update(['note' => $note]);
            }
            if ($gen) {
                $version->update(['ai_generation_id' => $gen->id]);
                $asset->update(['tags' => array_values(array_unique(array_merge($asset->tags ?? [], ['ai-generated'])))]);
            }
            Activity::log($t->project, 'title.take', "Title “{$t->title}”: take v{$version->version} — {$note}", $asset);

            return $asset;
        });
    }

    public function delete(TitleAnimation $t): void
    {
        Activity::log($t->project, 'title.deleted', "Title card “{$t->title}” removed (its asset stays in the library)");
        $t->delete();
    }
}
