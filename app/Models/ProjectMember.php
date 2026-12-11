<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An invited collaborator (by email) with one or more department roles. One team seat per member. */
class ProjectMember extends Model
{
    public const ROLES = [
        'Management' => ['Project Owner', 'Director', 'Assistant Director'],
        'Camera' => ['Director of Photography / Cinematographer'],
        'Storyboard' => ['Storyboard & Previsualization Artist'],
        'Lighting' => ['Lighting Artist'],
        'Design' => ['Production Designer', 'Character & Costume Artist'],
        'Video' => ['AI Video Artist'],
        'VFX' => ['VFX Artist'],
        'Voice' => ['Voice & Performance Artist'],
        'Sound' => ['Sound Designer / SFX'],
        'Music' => ['Composer / Music Artist'],
        'Editorial' => ['Film Editor'],
        'Review' => ['Quality Control Reviewer'],
    ];

    public const LEVELS = ['Master', 'Helper', 'Reviewer'];

    public const TASKS = ['Location / environment', 'Decoration', 'Props', 'Character / costume', 'Lighting', 'Storyboard', 'Camera / video shot', 'Voice / audio sync', 'Sound effects', 'Score / music', 'VFX', 'Editorial', 'Review'];

    /** Workflow sections that take an exclusive editing lease: [key, label, connected screens]. */
    public const SECTIONS = [
        ['planning', 'Story & scene planning', 4],
        ['production', 'Shot production & references', 7],
        ['assets', 'Production assets', 7],
        ['post', 'Post-production', 5],
        ['presets', 'Creative presets', 2],
    ];

    public const LEASE_MINUTES = 5;

    protected $guarded = ['id'];

    protected $casts = ['grants' => 'array', 'expires_at' => 'datetime'];

    public function isActive(): bool
    {
        return in_array($this->status, ['Pending', 'Accepted'], true);
    }
}
