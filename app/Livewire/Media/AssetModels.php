<?php

namespace App\Livewire\Media;

use App\Models\AiGeneration;

/** Model ids used to make media in one environment (filter options; read from job records, never invented). */
class AssetModels
{
    public static function forProject(int $projectId): array
    {
        return AiGeneration::where('project_id', $projectId)->distinct()->orderBy('model')->limit(50)->pluck('model')->all();
    }
}
