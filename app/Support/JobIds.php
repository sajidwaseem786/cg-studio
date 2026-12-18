<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * V1.41 AM-017: human job IDs grouped by creation year/month (UTC), e.g. JOB-202612-000128.
 * The monthly sequence is allocated atomically (row lock) and never reused, also after history deletion.
 * References always use the immutable internal id.
 */
class JobIds
{
    public static function next(?Carbon $at = null): string
    {
        $period = ($at ?? now())->copy()->utc()->format('Ym');

        return DB::transaction(function () use ($period) {
            DB::table('job_sequences')->insertOrIgnore(['period' => $period, 'last' => 0]);
            $row = DB::table('job_sequences')->where('period', $period)->lockForUpdate()->first();
            $n = (int) $row->last + 1;
            DB::table('job_sequences')->where('period', $period)->update(['last' => $n]);

            return 'JOB-'.$period.'-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
        });
    }

    public static function valid(string $id): bool
    {
        return (bool) preg_match('/^JOB-\d{6}-\d{6,}$/', $id);
    }
}
