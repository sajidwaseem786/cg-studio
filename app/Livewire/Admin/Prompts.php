<?php

namespace App\Livewire\Admin;

/**
 * Prompt templates: the server-side compilers are code (versioned in git) and read-only here.
 * Editable template revisions are to confirm (decision 32).
 */
class Prompts extends AdminPage
{
    protected string $page = 'prompts';

    public const COMPILERS = [
        'Character image' => \App\Services\Ai\CharacterImageGenerator::class,
        'Storyboard frame' => \App\Services\Ai\StoryboardImageGenerator::class,
        'Start / end frame' => \App\Services\Ai\ShotFrameGenerator::class,
        'Shot video' => \App\Services\Ai\ShotVideoGenerator::class,
        'Bridge & cutaway' => \App\Services\Ai\BridgeVideoGenerator::class,
        'Performance transfer' => \App\Services\Ai\PerformanceGenerator::class,
        'Animated titles' => \App\Services\Ai\TitleAnimationGenerator::class,
        'Dialogue voice' => \App\Services\Ai\VoiceGenerator::class,
        'Character Voice Studio' => \App\Services\Ai\VoiceStudioGenerator::class,
        'Upscale' => \App\Services\Ai\UpscaleGenerator::class,
        'V1.40 operations' => \App\Services\Ai\V140Generator::class,
        'Quick Creation' => \App\Services\Ai\QuickGenerator::class,
    ];

    protected function with(): array
    {
        $rows = [];
        foreach (self::COMPILERS as $task => $class) {
            $doc = class_exists($class) ? (string) (new \ReflectionClass($class))->getDocComment() : '';
            $text = trim(preg_replace('/\s+/', ' ', preg_replace('#^\s*/?\*+/?#m', '', $doc)));
            $rows[] = ['task' => $task, 'revision' => 'V1.40 · '.class_basename($class), 'body' => $text ?: 'Server-side compiler; see source.'];
        }

        return ['rows' => $rows];
    }
}
