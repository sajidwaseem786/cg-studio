<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * V1.41.2 AM-028: readable project-scoped identifiers (CHR-001, ENV-001, PRP-001). The counter row is locked
 * inside a transaction so concurrent creations never receive the same code, and it only grows, so codes of
 * deleted records are never reused. Codes never change when a record is renamed; relations use numeric ids.
 */
class DisplayCodes
{
    public const PREFIXES = ['character' => 'CHR', 'environment' => 'ENV', 'prop' => 'PRP'];

    public static function next(int $projectId, string $prefix): string
    {
        return DB::transaction(function () use ($projectId, $prefix) {
            $row = DB::table('display_sequences')->where(['project_id' => $projectId, 'prefix' => $prefix])->lockForUpdate()->first();
            $n = ($row->last ?? 0) + 1;
            $row ? DB::table('display_sequences')->where(['project_id' => $projectId, 'prefix' => $prefix])->update(['last' => $n])
                 : DB::table('display_sequences')->insert(['project_id' => $projectId, 'prefix' => $prefix, 'last' => $n]);

            return sprintf('%s-%03d', $prefix, $n);
        });
    }

    /** Model hook: give a new record its code once (never on rename). */
    public static function assign(\Illuminate\Database\Eloquent\Model $m, string $prefix): void
    {
        if (! $m->display_code && $m->project_id) {
            $m->display_code = self::next($m->project_id, $prefix);
        }
    }

    /** "CHR-001 — Maria" */
    public static function label(?string $code, string $name): string
    {
        return $code ? "{$code} — {$name}" : $name;
    }
}
