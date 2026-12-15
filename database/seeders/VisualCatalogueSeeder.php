<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Imports database/data/visual-catalogue-v1_37.json (schema cgstudio.visual-catalogue.v1.37). Idempotent. */
class VisualCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $d = json_decode(file_get_contents(database_path('data/visual-catalogue-v1_37.json')), true);
        if (($d['schema'] ?? '') !== 'cgstudio.visual-catalogue.v1.37') {
            throw new \RuntimeException('Unexpected visual catalogue schema.');
        }
        $now = now();
        $rows = [];
        foreach ($d['entries'] as $id => $e) {
            $learn = is_array($e['learn'] ?? null) ? $e['learn'] : [];
            $rows[] = [
                'vc_id' => $id, 'key' => mb_substr((string) $e['key'], 0, 255), 'name' => mb_substr((string) $e['name'], 0, 255),
                'category' => mb_substr((string) $e['category'], 0, 80), 'status' => $e['status'] ?? null, 'origin' => $e['origin'] ?? null,
                'revision' => (string) ($e['revision'] ?? '1'), 'svg' => $e['svg'] ?? null,
                'animation' => is_string($e['animation'] ?? null) ? $e['animation'] : null, 'animation_required' => (bool) ($e['animationRequired'] ?? false),
                'audio' => is_string($e['audio'] ?? null) ? $e['audio'] : null, 'audio_required' => (bool) ($e['audioRequired'] ?? false),
                'definition' => $learn['definition'] ?? null, 'definition_source' => filled($learn['definition'] ?? null) ? 'client' : null, 'instructions' => $learn['instructions'] ?? null,
                'hash' => hash('sha256', json_encode($e)), 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        // Entries an administrator has revised in the Admin Panel keep their published revision (no silent overwrite).
        if (\Illuminate\Support\Facades\Schema::hasTable('visual_catalogue_revisions')) {
            $revised = DB::table('visual_catalogue_revisions')->where('state', 'published')->pluck('vc_id')->flip();
            $rows = array_values(array_filter($rows, fn ($r) => ! isset($revised[$r['vc_id']])));
        }
        foreach (array_chunk($rows, 100) as $c) {
            DB::table('visual_catalogue_entries')->upsert($c, ['vc_id'], array_keys($c[0]));
        }
        // Studio glossary fills only entries the client left without a definition (marked for client review).
        $g = json_decode(file_get_contents(database_path('data/visual-catalogue-definitions-v1_40.json')), true)['definitions'] ?? [];
        foreach (DB::table('visual_catalogue_entries')->whereNull('definition_source')->get(['id', 'category', 'name']) as $e) {
            if ($text = $g[$e->category.'|'.$e->name] ?? null) {
                DB::table('visual_catalogue_entries')->where('id', $e->id)->update(['definition' => $text, 'definition_source' => 'studio']);
            }
        }
        $aliases = collect($d['aliases'])->map(fn ($id, $a) => ['alias' => mb_substr($a, 0, 255), 'vc_id' => $id])->values()->all();
        foreach (array_chunk($aliases, 300) as $c) {
            DB::table('visual_catalogue_aliases')->upsert($c, ['alias'], ['vc_id']);
        }
    }
}
