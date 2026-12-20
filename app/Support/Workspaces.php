<?php

namespace App\Support;

use App\Livewire;
use Livewire\Component;

/**
 * V1.40 responsive UX amendment (CG_Studio_Studio_Master_v1_40_Sticky_Preset_Assignment.html):
 * the workspaces that get the sticky "Apply an existing preset" launcher + preset drawer, and the
 * preset categories / AI task that are compatible with each. Prototype routes: 03–08 (Quick Creation)
 * and 16, 17, 19, 20, 21, 22, world, multicam, continuity, 23, 24 (Project).
 *
 * The workspace is identified from the Livewire page component (class + tab), so it is the same on the
 * first render and on every later Livewire update.
 */
class Workspaces
{
    /** key => [prototype route, label, area, preset categories, AI task (AI Generation Presets) or null] */
    public const ALL = [
        'quick.image' => ['03', 'Image Creation', 'quick', ['visual', 'character', 'camera', 'environment'], 'image'],
        'quick.video' => ['04', 'Video Creation', 'quick', ['camera', 'action', 'visual', 'environment', 'continuity', 'editorial', 'character', 'voice', 'audio'], 'video'],
        'quick.character' => ['05', 'Character Creation', 'quick', ['character', 'voice', 'action', 'visual', 'camera'], 'character'],
        'quick.environment' => ['06', 'Environment Creation', 'quick', ['environment', 'visual', 'camera'], 'environment'],
        'quick.performance' => ['07', 'Voice & Performance', 'quick', ['voice', 'action'], 'performance'],
        'quick.sound' => ['08', 'Sound & Music', 'quick', ['audio', 'voice'], 'sound'],
        'storyboard' => ['16', 'Storyboard & Animatic', 'project', ['story', 'camera', 'visual', 'action', 'character', 'environment'], 'board'],
        'director' => ['17', 'Director Vision', 'project', ['camera', 'visual', 'environment'], 'frame'],
        'assets' => ['19', 'Production Assets', 'project', ['character', 'environment', 'visual', 'audio', 'labels'], 'image'],
        'frames' => ['20', 'Final Shot Image', 'project', ['camera', 'visual', 'character', 'environment'], 'frame'],
        'dialogue' => ['21', 'Dialogue & Performance', 'project', ['voice', 'action', 'character_voice', 'audio'], 'dialogue'],
        'video' => ['22', 'Final Video', 'project', ['camera', 'action', 'visual', 'continuity'], 'final'],
        'world' => ['world', '3D World, Blocking & Camera Rehearsal', 'project', ['environment', 'camera', 'action'], null],
        'multicam' => ['multicam', 'Multi-Camera Studio', 'project', ['camera', 'action'], null],
        'continuity' => ['continuity', 'Sequence Assembly & Continuity', 'project', ['continuity', 'editorial'], 'bridge'],
        'timeline' => ['23', 'Timeline & Visual Guides', 'project', ['editorial', 'continuity'], null],
        'finishing' => ['24', 'Finishing', 'project', ['editorial', 'story', 'labels'], null],
    ];

    /**
     * V1.41.1 media monitor & audio timeline (prototype #cg1411-media): routes 04, 07, 08, 17, 21, 22, 23, 24,
     * multicam and continuity. Route 25 (Preview & Delivery = Post\Export) adds the monitor in its own view.
     */
    public const MONITOR = ['quick.video', 'quick.performance', 'quick.sound', 'director', 'dialogue', 'video', 'timeline', 'finishing', 'multicam', 'continuity'];

    /** Workspace key of a Livewire page component, or null when the amendment does not apply to it. */
    public static function forComponent(?Component $c): ?string
    {
        if (! $c) {
            return null;
        }
        $tab = property_exists($c, 'tab') ? (string) $c->tab : '';

        return match (true) {
            $c instanceof Livewire\Quick\Environment => 'quick.environment', // before Character (subclass)
            $c instanceof Livewire\Quick\Character => 'quick.character',
            $c instanceof Livewire\Quick\Image => 'quick.image',
            $c instanceof Livewire\Quick\Video => 'quick.video',
            $c instanceof Livewire\Quick\Performance => 'quick.performance',
            $c instanceof Livewire\Quick\Sound => 'quick.sound',
            $c instanceof Livewire\Storyboards\Board, $c instanceof Livewire\Storyboards\Panel => 'storyboard',
            $c instanceof Livewire\Shots\Show => in_array($tab, ['camera', 'lighting', 'exposure', 'calibration'], true) ? 'director' : ($tab === 'frames' ? 'frames' : null),
            $c instanceof Livewire\Assets\Library, $c instanceof Livewire\Assets\Show => 'assets',
            $c instanceof Livewire\Generation\Voices, $c instanceof Livewire\Dialogue\Studio => 'dialogue',
            $c instanceof Livewire\Generation\Workspace => in_array($tab, ['audio', 'performance'], true) ? 'dialogue' : 'video',
            $c instanceof Livewire\Generation\Index => 'video',
            $c instanceof Livewire\World\Previz => 'world',
            $c instanceof Livewire\Multicam\Studio => 'multicam',
            $c instanceof Livewire\Shots\Bridges => 'continuity',
            $c instanceof Livewire\Post\ReviewQueue, $c instanceof Livewire\Post\ReviewPlayer, $c instanceof Livewire\Post\ScenePlayer => 'timeline',
            $c instanceof Livewire\Post\Index, $c instanceof Livewire\Post\Titles, $c instanceof Livewire\Post\Proxies => 'finishing',
            default => null,
        };
    }

    /**
     * The workspace of the page being rendered. While the page component renders, it is resolved from that
     * component and remembered for the request, so the layout (rendered afterwards) knows it too.
     */
    public static function current(): ?string
    {
        $c = app('livewire')->current();
        if ($c) {
            $ws = self::forComponent($c);
            request()->attributes->set('cgux.workspace', $ws);

            return $ws && self::enabled($ws) ? $ws : null;
        }
        $ws = request()->attributes->get('cgux.workspace');

        return $ws && self::enabled($ws) ? $ws : null;
    }

    public static function enabled(string $ws): bool
    {
        return isset(self::ALL[$ws]) && (self::ALL[$ws][2] !== 'quick' || \App\Services\Quick\QuickStudio::enabled());
    }

    public static function get(string $ws): ?array
    {
        $d = self::ALL[$ws] ?? null;

        return $d ? ['key' => $ws, 'route' => $d[0], 'label' => $d[1], 'area' => $d[2], 'categories' => $d[3], 'task' => $d[4]] : null;
    }
}
