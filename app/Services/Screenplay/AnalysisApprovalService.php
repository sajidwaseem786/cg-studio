<?php

namespace App\Services\Screenplay;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\ScreenplayAnalysis;
use App\Models\User;
use App\Services\AssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Approval makes the breakdown the project's source of truth:
 * scene and character folders are created, a breakdown CSV and a readable
 * report are saved to 01 Screenplay / Script Analysis (linked to the exact
 * screenplay version), and the Breakdown stage is approved.
 */
class AnalysisApprovalService
{
    public function __construct(private AssetService $assets) {}

    /** Folder names approval will create (used for the preview on the Approve tab). */
    public function plannedFolders(ScreenplayAnalysis $analysis): array
    {
        return [
            'characters' => $analysis->characters()->where('included', true)->get()->map(fn ($c) => $this->characterFolder($c->name))->unique()->values()->all(),
            'scenes' => $analysis->scenes()->get()->map->folderName()->unique()->values()->all(),
        ];
    }

    private function characterFolder(string $name): string
    {
        return Str::limit(Str::title(mb_strtolower(trim($name))), 100, '');
    }

    public function approve(ScreenplayAnalysis $analysis, User $user): array
    {
        if ($analysis->status !== 'ready') {
            throw new RuntimeException('Only an analysis that is ready for review can be approved.');
        }
        $project = $analysis->project;
        $created = ['folders' => 0];

        DB::transaction(function () use ($analysis, $project, $user, &$created) {
            $project->analyses()->where('status', 'approved')->whereKeyNot($analysis->id)->update(['status' => 'superseded']);

            $plan = $this->plannedFolders($analysis);
            foreach (['CHR' => $plan['characters'], 'SHT' => $plan['scenes']] as $code => $names) {
                $root = $project->folders()->whereNull('parent_id')->where('code', $code)->firstOrFail();
                foreach ($names as $name) {
                    $folder = $project->folders()->firstOrCreate(
                        ['parent_id' => $root->id, 'name' => $name],
                        ['position' => (int) $root->children()->max('position') + 1]
                    );
                    if ($folder->wasRecentlyCreated) {
                        $created['folders']++;
                        Activity::log($project, 'folder.created', "Created folder {$name} in {$root->name} from screenplay analysis");
                    }
                }
            }

            $scr = $project->folders()->whereNull('parent_id')->where('code', 'SCR')->firstOrFail();
            $target = $project->folders()->firstOrCreate(['parent_id' => $scr->id, 'name' => 'Script Analysis'], ['position' => 1]);
            $previous = $project->analyses()->where('asset_id', $analysis->asset_id)->whereKeyNot($analysis->id)->whereNotNull('report_asset_id')->first();
            $label = Str::slug($analysis->asset->title ?: 'screenplay').'-v'.$analysis->version->version;

            // Re-approval (same analysis) or a newer analysis of the same screenplay adds a version instead of a duplicate file.
            $report = $this->store($analysis, $target, $analysis->reportAsset ?? $previous?->reportAsset, "Breakdown report - {$label}.md", $this->report($analysis), $user);
            $csv = $this->store($analysis, $target, $analysis->breakdownAsset ?? $previous?->breakdownAsset, "Scene breakdown - {$label}.csv", $this->csv($analysis), $user);

            $project->stages()->where('stage', 'breakdown')->update(['status' => 'approved', 'approved_at' => now()]);
            $analysis->update([
                'status' => 'approved', 'approved_at' => now(), 'approved_by' => $user->id,
                'report_asset_id' => $report->id, 'breakdown_asset_id' => $csv->id,
            ]);
            Activity::log($project, 'analysis.approved',
                "Screenplay breakdown approved ({$analysis->asset->title} v{$analysis->version->version}); {$created['folders']} folders created", $analysis->asset);
        });

        return $created;
    }

    public function reopen(ScreenplayAnalysis $analysis): void
    {
        if ($analysis->status !== 'approved') {
            throw new RuntimeException('Only the approved analysis can be reopened.');
        }
        $analysis->update(['status' => 'ready', 'approved_at' => null, 'approved_by' => null]);
        $analysis->project->stages()->where('stage', 'breakdown')->update(['status' => 'pending', 'approved_at' => null]);
        Activity::log($analysis->project, 'analysis.reopened', 'Screenplay breakdown reopened for corrections. Existing folders and files are kept.', $analysis->asset);
    }

    private function store(ScreenplayAnalysis $analysis, $folder, ?Asset $existing, string $name, string $content, User $user): Asset
    {
        $tmp = tempnam(sys_get_temp_dir(), 'cgbd');
        file_put_contents($tmp, $content);
        $file = new UploadedFile($tmp, $name, null, null, true);
        try {
            if ($existing) {
                $this->assets->addVersion($existing, $file, $user, 'From approved analysis of v'.$analysis->version->version);
                $asset = $existing->refresh();
            } else {
                $asset = $this->assets->createFromUpload($analysis->project, $folder, $file, $user);
                $asset->update(['context' => 'screenplay', 'script_ref' => Str::limit('v'.$analysis->version->version.' · '.$analysis->asset->title, 60, ''),
                    'tags' => ['breakdown', 'script-analysis'], 'description' => 'Generated from the approved screenplay analysis. Edit the analysis, not this file.']);
            }
        } finally {
            @unlink($tmp);
        }
        if ($asset->status !== 'under_review') {
            $this->assets->changeStatus($asset, 'under_review', true);
        }
        $this->assets->changeStatus($asset, 'approved');
        $asset->outgoingLinks()->firstOrCreate(['linked_asset_id' => $analysis->asset_id, 'relation' => 'generated_from']);

        return $asset;
    }

    public function csv(ScreenplayAnalysis $analysis): string
    {
        $rows = [['Scene', 'Code', 'Heading', 'INT/EXT', 'Location', 'Time of day', 'Characters', 'Props', 'Est. pages', 'Dialogue lines', 'Summary', 'Notes']];
        foreach ($analysis->scenes()->get() as $s) {
            $rows[] = [$s->number, $s->code(), $s->heading, $s->setting, $s->location, $s->time_of_day, implode('; ', $s->characters ?? []),
                implode('; ', $s->props ?? []), $s->est_pages, $s->dialogue_lines, $s->summary, $s->notes];
        }
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    public function report(ScreenplayAnalysis $analysis): string
    {
        $a = $analysis;
        $stats = $a->stats ?? [];
        $md = '# Screenplay breakdown — '.($a->title ?: $a->asset->title)."\n\n";
        $md .= "- Source: {$a->asset->title}, version {$a->version->version} ({$a->version->original_filename})\n";
        $md .= '- Analysed: '.$a->finished_at?->format('Y-m-d H:i').' · method: rule-based parser'."\n";
        $md .= '- Approved: '.now()->format('Y-m-d H:i')."\n";
        $md .= "- Scenes: {$stats['scenes']} · characters: {$stats['characters']} · locations: {$stats['locations']} · props: {$stats['props']} · est. pages: ".($stats['est_pages'] ?? 0)."\n\n";
        $md .= "## Scenes\n\n";
        foreach ($a->scenes()->get() as $s) {
            $md .= "### {$s->code()} — {$s->heading}\n";
            $md .= '- Characters: '.(implode(', ', $s->characters ?? []) ?: '—')."\n- Props: ".(implode(', ', $s->props ?? []) ?: '—')."\n- Est. pages: {$s->est_pages}\n";
            if ($s->summary) {
                $md .= "- Summary: {$s->summary}\n";
            }
            if ($s->notes) {
                $md .= "- Notes: {$s->notes}\n";
            }
            $md .= "\n";
        }
        $md .= "## Characters\n\n";
        foreach ($a->characters()->where('included', true)->get() as $c) {
            $md .= "- **{$c->name}** — {$c->scene_count} scenes, {$c->dialogue_lines} dialogue lines".($c->description ? ". {$c->description}" : '')."\n";
        }
        $md .= "\n## Locations\n\n";
        foreach ($a->locations()->get() as $l) {
            $md .= "- {$l->name} ({$l->setting}) — ".implode(', ', $l->times ?? [])." · {$l->scene_count} scenes\n";
        }
        $md .= "\n## Props\n\n".$a->props()->get()->map(fn ($p) => "- {$p->name} ({$p->scene_count} scenes)")->implode("\n")."\n";
        $md .= "\n## Continuity notes\n\n";
        foreach ($a->continuityNotes()->with('scene')->get() as $n) {
            $md .= '- ['.($n->scene?->code() ?? 'All').'] '.$n->note."\n";
        }

        return $md;
    }
}
