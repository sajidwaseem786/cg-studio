<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V1.43 AM-045I: one version of the Create or Analyse writing template (draft → published → retired). */
class PromptTemplate extends Model
{
    public const KEYS = ['create' => 'Create Writing', 'analyse' => 'Analyse Writing'];

    protected $fillable = ['key', 'version', 'body', 'status', 'notes', 'rollback_of', 'created_by', 'published_by', 'published_at'];

    protected $casts = ['published_at' => 'datetime', 'version' => 'integer'];

    public function label(): string
    {
        return (self::KEYS[$this->key] ?? $this->key).' v'.$this->version;
    }
}
