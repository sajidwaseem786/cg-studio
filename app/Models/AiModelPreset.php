<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The model a user picked for a task on the AI Generation Presets page. */
class AiModelPreset extends Model
{
    protected $fillable = ['user_id', 'task', 'model', 'settings'];

    protected $casts = ['settings' => 'array'];

    /**
     * The user's saved model for a task if it is still one of $models (id => config), else $fallback
     * (or the first model). Used as the starting choice in the creation screens.
     */
    public static function pick(string $task, array $models, ?string $fallback = null): string
    {
        $saved = auth()->id() ? static::where('user_id', auth()->id())->where('task', $task)->value('model') : null;

        return $saved && isset($models[$saved]) ? $saved : ($fallback ?? (string) array_key_first($models));
    }
}
