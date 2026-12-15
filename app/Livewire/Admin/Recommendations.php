<?php

namespace App\Livewire\Admin;

use App\Support\Admin\Audit;
use App\Support\Admin\Platform;
use App\Support\AiCatalogue;

/** Default model per AI task (AiCatalogue::recommended reads the override). Only eligible (enabled) endpoints. */
class Recommendations extends AdminPage
{
    protected string $page = 'recommendations';

    public string $model = '';

    public static function tasks(): array
    {
        $out = [];
        foreach (AiCatalogue::GROUPS as $g) {
            foreach ($g[2] as $task => $t) {
                if ($t[2]) {
                    $out[$task] = $t;
                }
            }
        }

        return $out;
    }

    protected function prepare(string $dialog, ?string $subject): void
    {
        $this->model = (string) AiCatalogue::recommended((string) $subject);
    }

    public function saveRecommendation(): void
    {
        $this->authorizeWrite();
        $task = (string) $this->subject;
        abort_unless(isset(self::tasks()[$task]), 404);
        $models = AiCatalogue::models($task);
        $this->validate(['model' => ['required', 'string', fn ($a, $v, $fail) => isset($models[$v]) ? null : $fail('Choose an eligible model.')]]);
        $reason = $this->requireReason();
        $all = (array) Platform::get('recommendations');
        $old = AiCatalogue::recommended($task);
        $all[$task] = $this->model;
        Platform::set('recommendations', $all);
        Audit::log('Recommendation changed', 'task:'.$task, $reason, ['model' => [$old, $this->model]]);
        $this->done('Default model for '.self::tasks()[$task][1].' updated.');
    }

    protected function with(): array
    {
        $over = (array) Platform::get('recommendations');
        $rows = [];
        foreach (self::tasks() as $task => $t) {
            $models = AiCatalogue::models($task);
            $rec = AiCatalogue::recommended($task);
            $rows[$task] = ['label' => $t[1], 'model' => $rec ? ($models[$rec]['label'] ?? $rec) : '—', 'fallback' => collect($models)->except($rec)->keys()->first() ?? '—', 'policy' => isset($over[$task]) ? 'Admin choice' : 'V1.40 default', 'enabled' => (bool) $models];
        }

        return ['rows' => $rows, 'options' => $this->subject ? AiCatalogue::models($this->subject) : []];
    }
}
