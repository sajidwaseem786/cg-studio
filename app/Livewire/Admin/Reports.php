<?php

namespace App\Livewire\Admin;

use App\Models\AiGeneration;
use App\Models\AssetVersion;
use App\Models\Shot;
use App\Support\Admin\Audit;
use Illuminate\Support\Facades\DB;

/** Measured operational aggregates from local records (no provider or payment reconciliation yet). */
class Reports extends AdminPage
{
    protected string $page = 'reports';

    private function metrics(): array
    {
        $byStatus = AiGeneration::select('status', DB::raw('count(*) n'))->groupBy('status')->pluck('n', 'status');
        $spend = (float) AiGeneration::where('status', 'completed')->sum('estimated_cost');

        return [
            'shots' => Shot::count(),
            'approved' => Shot::where('status', 'approved')->count(),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'storage' => round(((int) AssetVersion::sum('size_bytes')) / 1073741824, 2),
            'spend' => $spend,
        ];
    }

    public function export()
    {
        Audit::log('Report metrics exported');
        $m = $this->metrics();

        return response()->streamDownload(function () use ($m) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['metric', 'value']);
            foreach ($m as $k => $v) {
                fputcsv($out, [$k, $v]);
            }
            fclose($out);
        }, 'cg-studio-metrics-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function with(): array
    {
        $daily = AiGeneration::where('created_at', '>=', now()->subDays(9)->startOfDay())->get(['created_at'])
            ->groupBy(fn ($g) => $g->created_at->format('Y-m-d'))->map->count();
        $days = collect(range(9, 0))->map(fn ($d) => (int) ($daily[now()->subDays($d)->format('Y-m-d')] ?? 0));

        return ['m' => $this->metrics(), 'days' => $days, 'peak' => max(1, $days->max())];
    }
}
