<?php

namespace App\Services\Post;

use App\Jobs\BuildResolveExport;
use App\Models\Activity;
use App\Models\AssetVersion;
use App\Models\BridgeShot;
use App\Models\Project;
use App\Models\ResolveExport;
use App\Models\Shot;
use App\Models\TitleAnimation;
use App\Models\UpscaleItem;
use App\Models\User;
use App\Support\MediaDuration;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * DaVinci Resolve handoff (technical proposal, to be confirmed by the Product Owner):
 *
 *   P001_Resolve_Movie_12.zip
 *   ├─ P001_Timeline.fcpxml        FCPXML 1.9 — File › Import › Timeline in Resolve. Cuts only: NO transitions.
 *   ├─ P001_Timeline.edl           CMX 3600 EDL (cuts only) for any other editor.
 *   ├─ Media/                      one file per clip, named by shot: P001_SC01_SH01.mp4 (same name for proxy and master)
 *   ├─ Media/Audio/                dialogue per character, connected under its shot: P001_SC01_SH01_A_NINA.wav
 *   ├─ Media/Titles/               title animations (opening / end in the timeline, chapter cards as loose clips)
 *   ├─ Timing_Cue_Sheet.csv/.json  every event with in/out time code, frames, notes, conflicts + media manifest (SHA-256)
 *   └─ README.txt                  import steps and the proxy → master relink (Method A, see Proxies screen)
 *
 * Missing or unapproved clips become named gaps of their planned length, so timing is never silently lost.
 */
class ResolveExporter
{
    public function __construct(private Timeline $timeline) {}

    public static function resolution(Project $p, string $size): array
    {
        $long = $size === '2160' ? 3840 : 1920;

        return match ($p->aspect_ratio) {
            '9:16' => [$long === 3840 ? 2160 : 1080, $long],
            '2.39:1' => [$long, (int) (round($long / 2.39 / 2) * 2)],
            default => [$long, $long === 3840 ? 2160 : 1080],
        };
    }

    public function request(Project $project, User $user, string $scope, array $ref, array $s): ResolveExport
    {
        $ref = $this->timeline->validate($project, $scope, $ref);
        $settings = [
            'media' => ($s['media'] ?? 'master') === 'proxy' ? 'proxy' : 'master',
            'include_titles' => (bool) ($s['include_titles'] ?? true),
            'include_audio' => (bool) ($s['include_audio'] ?? true),
            'size' => ($s['size'] ?? '1080') === '2160' ? '2160' : '1080',
            'objectives' => mb_substr(trim((string) ($s['objectives'] ?? '')), 0, 2000),
        ];
        $target = ($s['target'] ?? 'resolve') === 'invideo' ? 'invideo' : 'resolve';
        $integrations = (array) \App\Support\Admin\Platform::get('integrations');
        if (! ($integrations[$target] ?? true)) {
            throw new RuntimeException(($target === 'invideo' ? 'InVideo AI' : 'DaVinci Resolve').' export is switched off by an administrator.');
        }
        $export = $project->resolveExports()->create([
            'user_id' => $user->id, 'target' => $target, 'scope' => $scope, 'scope_ref' => $ref, 'scope_label' => $this->timeline->label($project, $scope, $ref),
            'settings' => $settings, 'status' => 'queued',
        ]);
        Activity::log($project, 'export.requested', ($target === 'invideo' ? 'InVideo AI package' : 'DaVinci Resolve export')." #{$export->id} requested ({$export->scope_label}, ".($settings['media'] === 'master' ? 'upscaled masters where ready' : 'proxies').')');
        BuildResolveExport::dispatch($export->id);

        return $export;
    }

    /** The master to use for a clip, only when it was made from the CURRENT approved take (Method A rule). */
    public static function masterFor(Shot|BridgeShot $m, ?AssetVersion $take): array
    {
        $master = $m->masterAsset?->currentVersion;
        if (! $master) {
            return [null, null];
        }
        $from = UpscaleItem::where('result_version_id', $master->id)->value('source_version_id');
        if ($take && $from !== null && $from !== $take->id) {
            return [null, 'The upscaled master was made from an older take — upscale again to replace the proxy.'];
        }

        return [$master, null];
    }

    /** Builds the edit list (no files touched) — also used for the preview on the export screen. */
    public function events(ResolveExport $export): array
    {
        $project = $export->project;
        $fps = (int) $project->frame_rate ?: 24;
        $s = $export->settings;
        $code = sprintf('P%03d', $project->id);
        $events = [];
        $media = [];
        $at = 0;
        $add = function (array $e) use (&$events, &$at) {
            $e['in'] = $at;
            $e['out'] = $at + $e['frames'];
            $at = $e['out'];
            $events[] = $e;
        };
        $file = function (AssetVersion $v, string $name, string $dir, string $source) use (&$media) {
            $ext = strtolower($v->extension ?: pathinfo((string) $v->original_filename, PATHINFO_EXTENSION) ?: 'mp4');
            $path = trim($dir.'/'.$name.'.'.$ext, '/');
            $media[$path] = ['file' => $path, 'source' => $source, 'asset_id' => $v->asset_id, 'version' => $v->version, 'version_id' => $v->id,
                'bytes' => (int) $v->size_bytes, 'sha256' => $v->checksum_sha256, 'disk' => $v->disk, 'path' => $v->path];

            return $path;
        };
        $frames = fn (?float $secs, float $planned) => max(1, (int) round(($secs ?: $planned) * $fps));

        $titles = $s['include_titles'] ? $project->titleAnimations()->with('asset.approvedVersion')->get() : collect();
        $titleEvent = function (TitleAnimation $t) use ($add, $file, $frames, $code) {
            $v = $t->asset?->approvedVersion;
            if (! $v) {
                return ['title' => $t->title, 'problem' => 'No approved animation yet — not exported.'];
            }
            $path = $file($v, $code.'_TITLE_'.Str::upper(Str::slug($t->title, '_')), 'Media/Titles', 'title');
            if ($t->placement !== 'chapter') {
                $add(['type' => 'title', 'id' => 'TITLE-'.$t->id, 'name' => 'Title · '.$t->title, 'file' => $path, 'frames' => $frames(Timeline::seconds($v), $t->duration_seconds),
                    'subtype' => $t->placement, 'titleText' => trim($t->title.($t->subtitle ? ' / '.$t->subtitle : '')), 'notes' => 'AI title animation v'.$v->version, 'conflict' => '', 'audio' => []]);
            }

            return null;
        };
        $problems = [];
        foreach ($titles->where('placement', 'opening') as $t) {
            if ($p = $titleEvent($t)) {
                $problems[] = $p;
            }
        }

        foreach ($this->timeline->entries($project, $export->scope, $export->scope_ref ?? []) as $e) {
            $m = $e['model'];
            $take = Timeline::approvedTake($m);
            [$master, $conflict] = $s['media'] === 'master' ? self::masterFor($m, $take) : [null, null];
            $use = $master ?? $take;
            $name = $m instanceof Shot ? "{$code}_{$m->sceneCode()}_{$m->shotCode()}" : "{$code}_BR_{$m->fromShot?->sceneCode()}{$m->fromShot?->shotCode()}_{$m->toShot?->sceneCode()}{$m->toShot?->shotCode()}";
            if (! $use) {
                $add(['type' => 'gap', 'id' => $name, 'name' => 'MISSING · '.$e['label'], 'file' => null, 'frames' => $frames(null, $e['planned']),
                    'subtype' => $e['type'], 'titleText' => '', 'notes' => $m->videoAsset ? 'Take not approved — gap of the planned length.' : 'No take yet — gap of the planned length.',
                    'conflict' => 'missing', 'audio' => []]);

                continue;
            }
            $path = $file($use, $name, 'Media', $master ? 'master' : 'proxy');
            $len = $frames(Timeline::seconds($use), $e['planned']);
            $audio = [];
            if ($s['include_audio'] && $m instanceof Shot) {
                foreach ($m->audioTracks()->with(['asset.approvedVersion', 'asset.currentVersion'])->get() as $i => $t) {
                    $av = $t->asset?->approvedVersion ?? $t->asset?->currentVersion;
                    if (! $av) {
                        continue;
                    }
                    $audio[] = ['file' => $file($av, $name.'_A_'.Str::upper(Str::slug($t->character_name, '_')), 'Media/Audio', 'audio'),
                        'name' => $t->character_name, 'lane' => -1 - $i, 'offset' => (int) round((float) $t->offset_seconds * $fps),
                        'frames' => $frames(MediaDuration::seconds(Storage::disk($av->disk)->path($av->path), $av->extension), 1), 'approved' => $t->asset->approved_version_id === $av->id];
                }
            }
            $subs = $m instanceof Shot ? $m->audioTracks()->get()->filter(fn ($t) => trim((string) $t->text) !== '')
                ->map(fn ($t) => ['offset' => (int) round((float) $t->offset_seconds * $fps), 'character' => $t->character_name, 'text' => trim((string) $t->text)])->values()->all() : [];
            $add(['type' => $e['type'], 'id' => $name, 'name' => $e['label'], 'file' => $path, 'frames' => $len, 'subtype' => $master ? 'master' : 'proxy', 'subs' => $subs,
                'asset_id' => $use->asset_id, 'version' => $use->version, 'provenance' => $use->provenance,
                'titleText' => '', 'notes' => ($master ? 'Upscaled master v'.$master->version : 'Approved take v'.$take->version.' (proxy)').($m instanceof Shot && $m->purpose ? ' · '.$m->purpose : ''),
                'conflict' => $conflict ?? '', 'audio' => $audio]);
        }

        foreach ($titles->where('placement', 'end') as $t) {
            if ($p = $titleEvent($t)) {
                $problems[] = $p;
            }
        }
        foreach ($titles->where('placement', 'chapter') as $t) {
            if ($p = $titleEvent($t)) {
                $problems[] = $p;
            }
        }

        return ['fps' => $fps, 'events' => $events, 'media' => $media, 'frames' => $at, 'problems' => $problems, 'code' => $code];
    }

    public static function tc(int $frames, int $fps, int $hourOffset = 0): string
    {
        $h = intdiv($frames, $fps * 3600) + $hourOffset;
        $m = intdiv($frames, $fps * 60) % 60;
        $sec = intdiv($frames, $fps) % 60;

        return sprintf('%02d:%02d:%02d:%02d', $h, $m, $sec, $frames % $fps);
    }

    public function fcpxml(ResolveExport $export, array $plan): string
    {
        $p = $export->project;
        $fps = $plan['fps'];
        [$w, $h] = self::resolution($p, $export->settings['size']);
        $t = fn (int $f) => $f === 0 ? '0s' : "{$f}/{$fps}s";
        $x = fn (?string $v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $res = ["    <format id=\"r1\" name=\"FFVideoFormat{$h}p{$fps}\" frameDuration=\"1/{$fps}s\" width=\"{$w}\" height=\"{$h}\" colorSpace=\"1-1-1 (Rec. 709)\"/>"];
        $ids = [];
        $n = 1;
        $assetEl = function (string $file, int $frames, bool $video) use (&$res, &$ids, &$n, $t, $x) {
            if (isset($ids[$file])) {
                return $ids[$file];
            }
            $id = 'r'.(++$n);
            $ids[$file] = $id;
            $name = pathinfo($file, PATHINFO_FILENAME);
            $res[] = "    <asset id=\"{$id}\" name=\"{$x($name)}\" start=\"0s\" duration=\"{$t($frames)}\" hasVideo=\"".($video ? 1 : 0).'" hasAudio="'.($video ? 0 : 1).'"'
                .($video ? ' format="r1" videoSources="1"' : ' audioSources="1" audioChannels="1" audioRate="48000"').">\n"
                ."      <media-rep kind=\"original-media\" src=\"./{$x($file)}\"/>\n    </asset>";

            return $id;
        };

        $spine = [];
        foreach ($plan['events'] as $e) {
            if ($e['type'] === 'gap') {
                $spine[] = "            <gap name=\"{$x($e['name'])}\" offset=\"{$t($e['in'])}\" start=\"0s\" duration=\"{$t($e['frames'])}\"/>";

                continue;
            }
            $id = $assetEl($e['file'], $e['frames'], true);
            $inner = '';
            foreach ($e['audio'] as $a) {
                $aid = $assetEl($a['file'], $a['frames'], false);
                $inner .= "\n              <asset-clip ref=\"{$aid}\" lane=\"{$a['lane']}\" name=\"{$x($a['name'])}\" offset=\"{$t($a['offset'])}\" start=\"0s\" duration=\"{$t($a['frames'])}\" role=\"dialogue\"/>";
            }
            $spine[] = "            <asset-clip ref=\"{$id}\" name=\"{$x($e['name'])}\" offset=\"{$t($e['in'])}\" start=\"0s\" duration=\"{$t($e['frames'])}\" format=\"r1\" tcFormat=\"NDF\">"
                .$inner.($inner ? "\n            " : '').'</asset-clip>';
        }
        $name = $x($p->title.' — '.$export->scope_label);

        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE fcpxml>\n<fcpxml version=\"1.9\">\n  <resources>\n".implode("\n", $res)."\n  </resources>\n"
            ."  <library>\n    <event name=\"{$x($p->title)}\">\n      <project name=\"{$name}\">\n"
            ."        <sequence format=\"r1\" duration=\"{$t($plan['frames'])}\" tcStart=\"0s\" tcFormat=\"NDF\" audioLayout=\"stereo\" audioRate=\"48k\">\n          <spine>\n"
            .implode("\n", $spine)."\n          </spine>\n        </sequence>\n      </project>\n    </event>\n  </library>\n</fcpxml>\n";
    }

    public function edl(ResolveExport $export, array $plan): string
    {
        $fps = $plan['fps'];
        $out = ['TITLE: '.Str::upper(Str::ascii(Str::limit($export->project->title, 60, ''))), 'FCM: NON-DROP FRAME', ''];
        $i = 0;
        foreach ($plan['events'] as $e) {
            if ($e['type'] === 'gap') {
                continue;
            }
            $i++;
            $out[] = sprintf('%03d  AX       V     C        %s %s %s %s', $i, self::tc(0, $fps), self::tc($e['frames'], $fps), self::tc($e['in'], $fps, 1), self::tc($e['out'], $fps, 1));
            $out[] = '* FROM CLIP NAME: '.basename($e['file']);
            $out[] = '';
        }

        return implode("\r\n", $out);
    }

    private function cues(array $plan): array
    {
        $fps = $plan['fps'];

        return array_map(fn ($e) => [
            'type' => $e['type'], 'id' => $e['id'], 'name' => $e['name'], 'inTimecode' => self::tc($e['in'], $fps), 'outTimecode' => self::tc($e['out'], $fps),
            'inFrame' => $e['in'], 'outFrame' => $e['out'], 'durationFrames' => $e['frames'], 'notes' => $e['notes'], 'subtype' => $e['subtype'],
            'titleText' => $e['titleText'], 'conflict' => $e['conflict'], 'file' => $e['file'],
            'audio' => array_map(fn ($a) => ['file' => $a['file'], 'character' => $a['name'], 'offsetFrames' => $a['offset'], 'approved' => $a['approved']], $e['audio']),
        ], $plan['events']);
    }

    private function readme(ResolveExport $export, array $plan): string
    {
        $p = $export->project;
        [$w, $h] = self::resolution($p, $export->settings['size']);
        $missing = collect($plan['events'])->where('type', 'gap')->count();

        return implode("\r\n", [
            "CG Studio → DaVinci Resolve handoff",
            "Project: {$p->title}   Scope: {$export->scope_label}   Exported: ".now()->format('Y-m-d H:i'),
            "Timeline: {$w}×{$h}, {$plan['fps']} fps, ".self::tc($plan['frames'], $plan['fps']).', '.count($plan['events']).' events'.($missing ? ", {$missing} gap(s) for missing takes" : ''),
            'Media: '.($export->settings['media'] === 'master' ? 'upscaled masters where ready, approved takes (proxies) elsewhere' : 'approved takes (proxies)'),
            '',
            'IMPORT',
            '1. Unzip this folder somewhere permanent (keep Media/ next to the .fcpxml).',
            '2. DaVinci Resolve: File › Import › Timeline… › choose '.$plan['code'].'_Timeline.fcpxml.',
            '   Untick "Automatically set project settings" only if your project is already set up.',
            '3. If clips show as offline: select them in the Media Pool › right-click › Relink Selected Clips… › choose the Media folder.',
            '4. Other editors: '.$plan['code'].'_Timeline.edl (CMX 3600) has the same cuts.',
            '',
            'NO TRANSITIONS',
            'The timeline contains straight cuts only. Add dissolves, fades and other transitions in DaVinci Resolve.',
            '',
            'PROXY → MASTER (Method A — working assumption, see CG Studio › Post-production › Proxies)',
            'Every clip keeps the same name whether it is the proxy (approved take) or the upscaled master, e.g. '.$plan['code'].'_SC01_SH01.',
            'To swap later: export again with "Upscaled masters", unzip, then in Resolve relink the clips to the new Media folder.',
            'Note: Resolve relinks by file name; if the extension differs (.webm proxy vs .mp4 master), use Relink with "Ignore file extension" or re-import.',
            '',
            'FILES',
            'Timing_Cue_Sheet.csv / .json — every event with in/out time code and frames, notes, conflicts; the JSON also lists every media file with its SHA-256.',
            'Media/Audio — dialogue per character, connected under its shot at its offset (lanes -1, -2 …).',
            'Media/Titles — title animations. Opening / end titles are in the timeline; chapter cards are loose clips to place yourself.',
            '',
        ]);
    }

    /** Builds the ZIP (streamed from disk, never loaded into memory) and reports progress. */
    public function build(ResolveExport $export): void
    {
        $export->update(['status' => 'building', 'progress' => 1, 'error' => null]);
        $plan = $this->events($export);
        $xml = $this->fcpxml($export, $plan);
        if (str_contains($xml, '<transition')) {
            throw new RuntimeException('Internal check failed: the timeline would contain a transition.'); // must never happen
        }
        $dir = 'exports/'.sprintf('P%03d', $export->project_id);
        Storage::disk('local')->makeDirectory($dir);
        $rel = $dir.'/'.$export->fileName();
        $abs = Storage::disk('local')->path($rel);
        @unlink($abs);

        $zip = new ZipArchive;
        if ($zip->open($abs, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export file.');
        }
        $invideo = $export->target === 'invideo';
        $root = $plan['code'].($invideo ? '_InVideo/' : '_Resolve/');
        $edl = $this->edl($export, $plan);
        // AM-008: timeline interchange files are included only when they validate.
        $validated = ['fcpxml' => self::validXml($xml), 'edl' => self::validEdl($edl)];
        if (! $invideo) {
            if ($validated['fcpxml']) {
                $zip->addFromString($root.$plan['code'].'_Timeline.fcpxml', $xml);
            } else {
                $plan['problems'][] = ['title' => 'FCPXML', 'problem' => 'The timeline XML did not validate and was left out.'];
            }
            if ($validated['edl']) {
                $zip->addFromString($root.$plan['code'].'_Timeline.edl', $edl);
            }
        } else {
            $zip->addFromString($root.'Brief.json', json_encode($this->brief($export, $plan), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            $zip->addFromString($root.'Brief.md', $this->briefText($export, $plan));
        }
        $zip->addFromString($root.'Subtitles.srt', $this->srt($plan));
        $zip->addFromString($root.'Script.txt', $this->script($export, $plan));
        $zip->addFromString($root.'Markers.csv', $this->markers($plan));
        $zip->addFromString($root.'Metadata.json', json_encode(['project' => $export->project->title, 'scope' => $export->scope_label, 'clips' => collect($plan['events'])
            ->where('type', '!=', 'gap')->map(fn ($e) => ['id' => $e['id'], 'file' => $e['file'], 'asset_id' => $e['asset_id'] ?? null, 'version' => $e['version'] ?? null,
                'provenance' => $e['provenance'] ?? null, 'inTimecode' => self::tc($e['in'], $plan['fps']), 'outTimecode' => self::tc($e['out'], $plan['fps'])])->values()->all()],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $cues = $this->cues($plan);
        $manifest = array_values(array_map(fn ($m) => collect($m)->only(['file', 'source', 'asset_id', 'version', 'bytes', 'sha256'])->all(), $plan['media']));
        $zip->addFromString($root.'Timing_Cue_Sheet.json', json_encode([
            'project' => $export->project->title, 'scope' => $export->scope_label, 'fps' => $plan['fps'], 'durationFrames' => $plan['frames'],
            'transitions' => 'none — straight cuts only; add transitions in DaVinci Resolve', 'events' => $cues, 'mediaManifest' => $manifest, 'problems' => $plan['problems'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['type', 'id', 'name', 'inTimecode', 'outTimecode', 'inFrame', 'outFrame', 'durationFrames', 'notes', 'subtype', 'titleText', 'conflict', 'file']);
        foreach ($cues as $c) {
            fputcsv($csv, collect($c)->except('audio')->values()->all());
        }
        rewind($csv);
        $zip->addFromString($root.'Timing_Cue_Sheet.csv', stream_get_contents($csv));
        fclose($csv);
        $zip->addFromString($root.'README.txt', $invideo ? $this->briefText($export, $plan) : $this->readme($export, $plan));

        $missingFiles = [];
        $total = max(1, count($plan['media']));
        $i = 0;
        foreach ($plan['media'] as $m) {
            $src = Storage::disk($m['disk'])->path($m['path']);
            if (! is_file($src)) {
                $missingFiles[] = $m['file'];

                continue;
            }
            $zip->addFile($src, $root.$m['file']);
            $zip->setCompressionName($root.$m['file'], ZipArchive::CM_STORE); // media is already compressed
            if (++$i % 10 === 0) {
                $export->update(['progress' => min(90, 5 + (int) (80 * $i / $total))]);
            }
        }
        $export->update(['progress' => 92]);
        if (! $zip->close()) {
            throw new RuntimeException('Could not finish the export file (disk full?).');
        }
        if ($missingFiles) {
            throw new RuntimeException('Stored files are missing for: '.implode(', ', array_slice($missingFiles, 0, 5)).'. Nothing was exported.');
        }

        $gaps = collect($plan['events'])->where('type', 'gap');
        $export->update([
            'status' => 'ready', 'progress' => 100, 'file_path' => $rel, 'file_size' => filesize($abs), 'finished_at' => now(),
            'clips_total' => collect($plan['events'])->where('type', '!=', 'gap')->count(), 'missing_count' => $gaps->count(),
            'report' => [
                'duration' => self::tc($plan['frames'], $plan['fps']), 'fps' => $plan['fps'], 'events' => count($plan['events']),
                'masters' => collect($plan['events'])->where('subtype', 'master')->count(), 'proxies' => collect($plan['events'])->where('subtype', 'proxy')->count(),
                'titles' => collect($plan['events'])->where('type', 'title')->count(), 'audio' => collect($plan['events'])->sum(fn ($e) => count($e['audio'])),
                'gaps' => $gaps->pluck('name')->values()->all(), 'conflicts' => collect($plan['events'])->filter(fn ($e) => $e['conflict'] && $e['conflict'] !== 'missing')->map(fn ($e) => $e['name'].': '.$e['conflict'])->values()->all(),
                'problems' => $plan['problems'], 'transitions' => 0, 'validated' => $validated, 'target' => $export->target,
                'asset_ids' => collect($plan['media'])->pluck('asset_id')->unique()->values()->all(),
            ],
        ]);
        Activity::log($export->project, 'export.ready', ($export->target === 'invideo' ? 'InVideo AI package' : 'DaVinci Resolve export')." #{$export->id} ready ({$export->scope_label}, {$export->clips_total} clips, {$gaps->count()} gaps)");
    }

    /* ------------------------------------------------------------------ V1.41 AM-008 package files */

    public static function validXml(string $xml): bool
    {
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument;
        $ok = $doc->loadXML($xml, LIBXML_NONET) && $doc->documentElement?->nodeName === 'fcpxml';
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $ok;
    }

    public static function validEdl(string $edl): bool
    {
        if (! preg_match('/^TITLE: .+$/m', $edl)) {
            return false;
        }
        foreach (preg_split('/\R/', $edl) as $line) {
            if (preg_match('/^\d{3,}\s/', $line) && ! preg_match('/^\d{3,}\s+\S+\s+\S+\s+C\s+(\d{2}:\d{2}:\d{2}:\d{2}\s+){4}$/', trim($line).' ')) {
                return false;
            }
        }

        return true;
    }

    private static function srtTime(int $frames, int $fps): string
    {
        $ms = (int) round($frames / max(1, $fps) * 1000);

        return sprintf('%02d:%02d:%02d,%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }

    /** Dialogue lines as subtitles, from each line's offset to the end of its shot. */
    public function srt(array $plan): string
    {
        $out = [];
        $n = 0;
        foreach ($plan['events'] as $e) {
            $lines = $e['subs'] ?? [];
            foreach ($lines as $i => $l) {
                $start = $e['in'] + min(max(0, $l['offset']), max(0, $e['frames'] - 1));
                $end = isset($lines[$i + 1]) ? $e['in'] + min(max(1, $lines[$i + 1]['offset']), $e['frames']) : $e['out'];
                $out[] = (++$n)."\r\n".self::srtTime($start, $plan['fps']).' --> '.self::srtTime(max($start + 1, $end), $plan['fps'])."\r\n".$l['character'].': '.$l['text']."\r\n";
            }
        }

        return implode("\r\n", $out);
    }

    public function script(ResolveExport $export, array $plan): string
    {
        $rows = ['SCRIPT / SHOT ORDER — '.$export->project->title.' — '.$export->scope_label, ''];
        foreach ($plan['events'] as $i => $e) {
            $rows[] = sprintf('%03d  %s  %s–%s  %s', $i + 1, $e['id'], self::tc($e['in'], $plan['fps']), self::tc($e['out'], $plan['fps']), $e['name']);
            if ($e['notes']) {
                $rows[] = '     '.$e['notes'];
            }
            foreach ($e['subs'] ?? [] as $l) {
                $rows[] = '     '.mb_strtoupper($l['character']).': '.$l['text'];
            }
        }

        return implode("\r\n", $rows)."\r\n";
    }

    public function markers(array $plan): string
    {
        $csv = fopen('php://temp', 'r+');
        fputcsv($csv, ['timecode', 'frame', 'name', 'color', 'note']);
        foreach ($plan['events'] as $e) {
            $note = match (true) {
                $e['type'] === 'gap' => ['Missing take', 'Red', $e['notes']],
                ($e['conflict'] ?? '') !== '' => ['Check', 'Yellow', $e['conflict']],
                $e['type'] === 'title' => ['Title', 'Blue', $e['titleText']],
                default => null,
            };
            if ($note) {
                fputcsv($csv, [self::tc($e['in'], $plan['fps']), $e['in'], $note[0].' · '.$e['name'], $note[1], $note[2]]);
            }
        }
        rewind($csv);
        $s = stream_get_contents($csv);
        fclose($csv);

        return $s;
    }

    /** InVideo AI editing brief: branding, director vision, aspect / duration and editing objectives. */
    public function brief(ResolveExport $export, array $plan): array
    {
        $p = $export->project;
        $story = $p->story();
        $vision = trim(implode("\n", array_filter([$story?->logline, $story?->direction, $story?->tone ? 'Tone: '.$story->tone : null]))) ?: null;

        return [
            'project' => $p->title, 'scope' => $export->scope_label, 'branding' => array_filter(['title' => $p->title, 'genre' => $p->genre?->name ?? $story?->genre]),
            'directorVision' => $vision, 'aspectRatio' => $p->aspect_ratio, 'fps' => $plan['fps'], 'duration' => self::tc($plan['frames'], $plan['fps']),
            'editingObjectives' => trim(($export->settings['objectives'] ?? '') ?: ((array) \App\Support\Admin\Platform::get('integrations'))['invideo_objectives'] ?? ''),
            'shots' => collect($plan['events'])->map(fn ($e) => ['order' => $e['in'], 'id' => $e['id'], 'name' => $e['name'], 'file' => $e['file'], 'type' => $e['type'],
                'in' => self::tc($e['in'], $plan['fps']), 'out' => self::tc($e['out'], $plan['fps'])])->values()->all(),
            'files' => ['subtitles' => 'Subtitles.srt', 'script' => 'Script.txt', 'markers' => 'Markers.csv', 'metadata' => 'Metadata.json'],
            'reimport' => 'Upload the finished edit in CG Studio → Post-production → Edit externally → Re-import. It becomes a new version; nothing is replaced.',
        ];
    }

    public function briefText(ResolveExport $export, array $plan): string
    {
        $b = $this->brief($export, $plan);

        return implode("\r\n", [
            'CG Studio → InVideo AI editing package', "Project: {$b['project']}   Scope: {$b['scope']}", "Aspect ratio: {$b['aspectRatio']}   Duration: {$b['duration']}   {$b['fps']} fps",
            '', 'DIRECTOR VISION', $b['directorVision'] ?: '(not written yet)', '', 'EDITING OBJECTIVES', $b['editingObjectives'] ?: '(none)', '',
            'HOW TO USE', '1. Unzip the package.', '2. In InVideo AI, start a new project and upload the Media folder (shots are numbered in order).',
            '3. Paste this brief as the instructions; add Subtitles.srt if you want captions.', '4. '.$b['reimport'], '',
            'InVideo AI has no API keys; CG Studio does not send anything to InVideo automatically.', '',
        ]);
    }
}
