<?php

namespace App\Livewire\Admin;

use App\Models\PromptTemplate;
use App\Services\Writing\PromptTemplates;
use App\Support\Admin\Audit;
use RuntimeException;

/**
 * Prompt templates: the media compilers are code (versioned in git) and read-only here (decision 32).
 * V1.43 AM-045I: the Create / Analyse WRITING templates are editable versions — edit a draft, validate, preview with
 * synthetic input, publish and roll back, every write audited. Analyses pin the version they used.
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

    public string $templateKey = 'create';

    public string $body = '';

    public string $notes = '';

    public array $problems = [];

    public string $previewText = '';

    protected function prepare(string $dialog, ?string $subject): void
    {
        if ($dialog === 'template' && isset(PromptTemplate::KEYS[$subject])) {
            $svc = app(PromptTemplates::class);
            $svc->ensureSeeded();
            $this->templateKey = $subject;
            $draft = PromptTemplate::where('key', $subject)->where('status', 'draft')->first();
            $this->body = $draft?->body ?? $svc->published($subject)->body;
            $this->notes = (string) ($draft?->notes ?? '');
            $this->problems = [];
            $this->previewText = '';
        }
    }

    public function checkTemplate(): void
    {
        $this->problems = PromptTemplates::validate($this->body);
        $this->previewText = $this->problems ? '' : PromptTemplates::preview($this->body);
    }

    public function saveTemplateDraft(PromptTemplates $svc): void
    {
        $this->authorizeWrite();
        $reason = $this->requireReason();
        $this->validate(['body' => 'required|string|max:20000', 'notes' => 'nullable|string|max:500']);
        $t = $svc->saveDraft($this->templateKey, $this->body, auth()->user(), $this->notes ?: null);
        Audit::log('Writing template draft saved', 'prompt_template:'.$t->key.'@v'.$t->version, $reason, ['problems' => PromptTemplates::validate($this->body)]);
        $this->done('Draft '.$t->label().' saved. Validate and publish it to use it.');
    }

    public function publishTemplate(string $key, PromptTemplates $svc): void
    {
        $this->authorizeWrite();
        $reason = $this->requireReason();
        $draft = PromptTemplate::where('key', $key)->where('status', 'draft')->firstOrFail();
        try {
            $t = $svc->publish($draft, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        Audit::log('Writing template published', 'prompt_template:'.$t->key.'@v'.$t->version, $reason);
        $this->done($t->label().' is now live. Earlier analyses keep their pinned versions.');
    }

    public function rollbackTemplate(string $key, int $version, PromptTemplates $svc): void
    {
        $this->authorizeWrite();
        $reason = $this->requireReason();
        try {
            $t = $svc->rollback($key, $version, auth()->user());
        } catch (RuntimeException $e) {
            $this->addError('reason', $e->getMessage());

            return;
        }
        Audit::log('Writing template rolled back', 'prompt_template:'.$t->key.'@v'.$t->version, $reason, ['copied_from' => $version]);
        $this->done("Rolled back: {$t->label()} published with the text of v{$version}.");
    }

    protected function with(): array
    {
        $rows = [];
        foreach (self::COMPILERS as $task => $class) {
            $doc = class_exists($class) ? (string) (new \ReflectionClass($class))->getDocComment() : '';
            $text = trim(preg_replace('/\s+/', ' ', preg_replace('#^\s*/?\*+/?#m', '', $doc)));
            $rows[] = ['task' => $task, 'revision' => 'V1.40 · '.class_basename($class), 'body' => $text ?: 'Server-side compiler; see source.'];
        }
        app(PromptTemplates::class)->ensureSeeded();

        return ['rows' => $rows, 'writing' => PromptTemplate::orderBy('key')->orderByDesc('version')->get()->groupBy('key'),
            'placeholders' => implode(', ', array_map(fn ($p) => '{{'.$p.'}}', config('v143.placeholders')))];
    }
}
