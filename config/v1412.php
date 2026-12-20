<?php

/*
 * V1.41.2 missing requirements (client directive §04–§09). Every policy here is a proposal kept configurable and
 * inactive in production until the owner approves it ('*_active' / 'live' flags). Admin overrides live in platform settings.
 */
return [
    // AM-022: proposed 28-view catalogue (pending owner approval before production activation).
    // key => [name, description, orientation° (null = not applicable), camera guidance, compatible categories]
    'environment_views_active' => (bool) env('CG_ENV_VIEWS_ACTIVE', false),
    'environment_views' => [
        'master' => ['Master Reference', 'The approved key image every other view must match.', null, 'Most informative angle, eye level, wide lens.', ['all']],
        'front' => ['Front View', 'Straight-on view of the main face of the location.', 0, 'Faces the front, centred, eye level.', ['all']],
        'rear' => ['Rear View', 'Straight-on view from behind.', 180, 'Faces the rear, centred, eye level.', ['all']],
        'left' => ['Left View', 'Side view from the left.', 270, 'On the left side, perpendicular.', ['all']],
        'right' => ['Right View', 'Side view from the right.', 90, 'On the right side, perpendicular.', ['all']],
        'front_left_45' => ['Front Left 45 Degrees', 'Three-quarter view from front left.', 315, '45° between front and left.', ['all']],
        'front_right_45' => ['Front Right 45 Degrees', 'Three-quarter view from front right.', 45, '45° between front and right.', ['all']],
        'rear_left_45' => ['Rear Left 45 Degrees', 'Three-quarter view from rear left.', 225, '45° between rear and left.', ['all']],
        'rear_right_45' => ['Rear Right 45 Degrees', 'Three-quarter view from rear right.', 135, '45° between rear and right.', ['all']],
        'top' => ['Top / Overhead View', 'Looking straight down on the location.', null, 'Directly above, pointing down.', ['all']],
        'bottom' => ['Bottom / Underside View', 'Looking up from beneath.', null, 'Below, pointing up.', ['structure', 'vehicle', 'object']],
        'aerial' => ['Aerial / Drone View', 'High wide view from the sky.', null, 'High above at a distance, slight tilt down.', ['exterior', 'landscape', 'city']],
        'birds_eye_oblique' => ["Bird's-Eye Oblique View", 'High angled view showing roofs and sides.', null, 'High, 45° tilt down.', ['exterior', 'city', 'structure']],
        'ground_level' => ['Ground-Level View', 'View from the ground surface.', null, 'Near the ground, looking across.', ['all']],
        'interior' => ['Interior View', 'Inside the location.', null, 'Inside, wide lens, eye level.', ['interior', 'structure']],
        'exterior' => ['Exterior View', 'Outside the location.', null, 'Outside, wide lens, eye level.', ['exterior', 'structure']],
        'main_entrance' => ['Main Entrance View', 'The main way in.', null, 'Facing the entrance from outside.', ['structure', 'interior', 'exterior']],
        'exit' => ['Exit View', 'The way out.', null, 'Facing the exit from inside.', ['structure', 'interior']],
        'interior_front_back' => ['Front-to-Back Interior View', 'Inside, from the front wall towards the back.', 180, 'Against the front wall, facing back.', ['interior']],
        'interior_back_front' => ['Back-to-Front Interior View', 'Inside, from the back wall towards the front.', 0, 'Against the back wall, facing front.', ['interior']],
        'interior_left_right' => ['Left-to-Right Interior View', 'Inside, from the left wall towards the right.', 90, 'Against the left wall, facing right.', ['interior']],
        'interior_right_left' => ['Right-to-Left Interior View', 'Inside, from the right wall towards the left.', 270, 'Against the right wall, facing left.', ['interior']],
        'floor_plan' => ['Floor Plan', 'Top-down layout of rooms, doors and furniture.', null, 'Orthographic top-down plan, no perspective.', ['interior', 'structure']],
        'surroundings' => ['Surrounding Area View', 'What is around the location.', null, 'Pulled back to include neighbouring areas.', ['exterior', 'city', 'landscape']],
        'wide_establishing' => ['Wide Establishing View', 'Wide shot that establishes the place.', null, 'Far, wide lens, slightly high.', ['all']],
        'architectural_detail' => ['Architectural Detail View', 'Close look at a building detail.', null, 'Close on the detail, longer lens.', ['structure', 'interior', 'exterior']],
        'material_detail' => ['Material and Texture Detail View', 'Close look at surfaces and textures.', null, 'Very close, flat light to show texture.', ['all']],
        'custom' => ['Custom View', 'A view described by the filmmaker.', null, 'As described by the filmmaker.', ['all']],
    ],
    'environment_settings' => ['country', 'region', 'era', 'geography', 'terrain', 'dimensions', 'architecture', 'materials', 'setting', 'time_of_day', 'weather', 'lighting', 'continuity_rules'],
    'environment_categories' => ['interior', 'exterior', 'structure', 'landscape', 'city', 'vehicle', 'object'],

    // AM-024: beginner-friendly Smart Sliders (labels and mappings editable in the Admin Panel → platform setting "smart_sliders").
    'smart_sliders' => [
        'camera_speed' => ['label' => 'Camera movement speed', 'category' => 'camera', 'property' => 'camera.movement_speed', 'steps' => ['Very Slow', 'Slow', 'Normal', 'Fast', 'Very Fast'], 'values' => [0.25, 0.5, 1.0, 1.5, 2.0], 'unit' => '×', 'default' => 3],
        'acting_intensity' => ['label' => 'Acting intensity', 'category' => 'action', 'property' => 'acting.intensity', 'steps' => ['Subtle', 'Light', 'Natural', 'Strong', 'Extreme'], 'values' => [10, 30, 50, 75, 100], 'unit' => '%', 'default' => 3],
        'emotion_strength' => ['label' => 'Emotion strength', 'category' => 'voice', 'property' => 'emotion.strength', 'steps' => ['Faint', 'Gentle', 'Clear', 'Strong', 'Overwhelming'], 'values' => [10, 30, 50, 75, 100], 'unit' => '%', 'default' => 3],
        'light_temperature' => ['label' => 'Lighting temperature', 'category' => 'visual', 'property' => 'lighting.temperature', 'steps' => ['Candle', 'Warm', 'Neutral', 'Daylight', 'Cool'], 'values' => [1900, 3200, 4200, 5600, 7000], 'unit' => 'K', 'default' => 4],
        'motion_amount' => ['label' => 'Motion amount', 'category' => 'action', 'property' => 'motion.amount', 'steps' => ['Still', 'Minimal', 'Moderate', 'Active', 'Dynamic'], 'values' => [0, 25, 50, 75, 100], 'unit' => '%', 'default' => 3],
        'music_energy' => ['label' => 'Music energy', 'category' => 'audio', 'property' => 'music.energy', 'steps' => ['Ambient', 'Calm', 'Moderate', 'Driving', 'Intense'], 'values' => [10, 30, 50, 75, 100], 'unit' => '%', 'default' => 3],
    ],

    // §07: proposed conflict policy (highest first). Locked / approved values are protected before precedence.
    'preset_policy_active' => (bool) env('CG_PRESET_POLICY_ACTIVE', false),
    'preset_precedence' => ['manual', 'shot', 'scene', 'sequence', 'project', 'user', 'system'],
    // Exclusive properties hold one value; additive ones (lists) may combine several presets.
    'additive_properties' => ['sound.effects', 'props.items', 'visual.tags', 'music.instruments', 'acting.notes'],

    // AM-040 H3 Max Reference Director. Live sessions stay off until the owner authorizes them and the provider's
    // spending controls are verified (the documented WebRTC session has no server-side budget cap).
    'h3' => [
        'title' => 'H3 Max Reference Director',
        'model' => 'minimax/h3-max/reference-director',
        'live' => (bool) env('CG_H3_LIVE', false),
        'max_seconds' => 30,           // global 30-second generation limit
        // USD per generated second, admin-set and revalidated before use (documented reference: 0.05, Dec 2026). Empty = cannot run.
        'price_per_second' => env('FAL_PRICE_H3_DIRECTOR'),
        'max_references' => 9,
        'aspect_ratios' => ['16:9', '9:16', '1:1'],
        'resolutions' => ['480p', '544p', '640p', '704p', '768p', '1080p'],
        'idle_timeout_seconds' => 20,  // heartbeat lost → session stopped and reconciled
    ],
];
