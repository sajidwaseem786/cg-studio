<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V1.41 AM-004: one entry of the central model catalogue (Admin Panel → Models). */
class AiCatalogueModel extends Model
{
    public const LIFECYCLES = ['draft' => 'Draft', 'active' => 'Active', 'deprecated' => 'Deprecated', 'retired' => 'Retired'];

    public const PROVIDERS = ['fal' => 'fal.ai', 'runware' => 'Runware'];

    public const INPUTS = ['text' => 'Text prompt', 'reference_images' => 'Reference images', 'start_frame' => 'Start frame', 'end_frame' => 'End frame',
        'video' => 'Video', 'audio' => 'Audio', 'mask' => 'Mask'];

    protected $guarded = ['id'];

    protected $casts = ['enabled' => 'boolean', 'is_default' => 'boolean', 'inputs' => 'array', 'outputs' => 'array', 'constraints' => 'array',
        'eligibility' => 'array', 'unit_cost' => 'float', 'coins' => 'integer', 'verified_at' => 'datetime'];

    /** A route is [provider, endpoint]; Runware routes need a recorded capability check before they are used. */
    public function routes(): array
    {
        $out = [[$this->primary_provider, $this->primary_endpoint]];
        if ($this->secondary_provider && $this->secondary_endpoint) {
            $out[] = [$this->secondary_provider, $this->secondary_endpoint];
        }

        return $out;
    }

    public function usable(): bool
    {
        return $this->enabled && $this->lifecycle === 'active' && ($this->primary_provider === 'fal' || $this->verified_at !== null);
    }
}
