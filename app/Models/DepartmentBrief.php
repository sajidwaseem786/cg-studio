<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A published, director-reviewed task brief (Don't Spoil the Story): only the authorized fields are released. */
class DepartmentBrief extends Model
{
    /** [department, default authorized fields] — from the V1.40 prototype. */
    public const DEPARTMENTS = [
        ['Decoration / Set Design', ['description', 'explanation', 'location', 'action', 'notes']],
        ['Costume / Wardrobe', ['description', 'explanation', 'characters', 'wardrobe', 'notes']],
        ['Makeup & Hair', ['description', 'explanation', 'characters', 'wardrobe', 'notes']],
        ['Environment Creation', ['description', 'explanation', 'location', 'notes']],
        ['Props Creation', ['description', 'explanation', 'location', 'action', 'notes']],
        ['Storyboard Creation', ['description', 'explanation', 'characters', 'location', 'action', 'camera', 'notes']],
        ['Shot Image Creation', ['description', 'explanation', 'characters', 'location', 'wardrobe', 'camera', 'action', 'notes']],
        ['Video Shot Creation', ['description', 'explanation', 'characters', 'dialogue', 'location', 'wardrobe', 'action', 'camera', 'audio', 'notes']],
        ['Voice & Performance', ['description', 'explanation', 'characters', 'dialogue', 'action', 'audio', 'notes']],
        ['Audio Synchronization', ['description', 'explanation', 'characters', 'dialogue', 'audio', 'notes']],
        ['Sound Effects', ['description', 'explanation', 'action', 'audio', 'location', 'notes']],
        ['Music Composition', ['description', 'explanation', 'audio', 'notes']],
        ['Visual Effects', ['description', 'explanation', 'action', 'camera', 'notes']],
        ['Editing', ['description', 'explanation', 'characters', 'dialogue', 'action', 'camera', 'audio', 'notes']],
        ['Cinematography', ['description', 'explanation', 'characters', 'action', 'camera', 'location', 'notes']],
    ];

    public const FIELDS = [
        'description' => 'Scene description (task-relevant)',
        'explanation' => 'Scene explanation (reviewed excerpt)',
        'characters' => 'Assigned character information',
        'dialogue' => 'Assigned dialogue',
        'location' => 'Location, decoration & props',
        'wardrobe' => 'Wardrobe & appearance',
        'action' => 'Assigned action',
        'camera' => 'Camera / storyboard instructions',
        'audio' => 'Audio, timing & reference instructions',
        'notes' => 'Department Director Vision Notes',
        'continuity' => 'Approved continuity references',
    ];

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array'];
}
