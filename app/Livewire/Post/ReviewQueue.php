<?php

namespace App\Livewire\Post;

use App\Livewire\Post\Concerns\FindsReviewSubject;
use App\Models\Project;
use App\Services\Post\ReviewService;
use App\Services\Post\Timeline;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/** Review Queue: every shot and bridge in edit order with its take status; quick approve / reject. */
#[Layout('layouts.app')]
#[Title('Review queue')]
class ReviewQueue extends Component
{
    use FindsReviewSubject;

    public Project $project;

    #[Url]
    public string $filter = 'to_review';

    #[Url]
    public string $sequence = '';

    #[Url]
    public string $scene = '';

    public string $notice = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        if (! array_key_exists($this->filter, ReviewService::FILTERS)) {
            $this->filter = 'to_review';
        }
    }

    public function decide(string $key, string $status, ReviewService $s): void
    {
        $this->authorize('update', $this->project);
        $this->resetErrorBag();
        try {
            $m = $this->subject($key);
            $s->decide($m, auth()->user(), $status);
            $this->notice = $s->label($m).': take '.str_replace('_', ' ', $status).'.';
        } catch (RuntimeException $e) {
            $this->addError('queue', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    public function render(ReviewService $s, Timeline $t)
    {
        [$scope, $ref] = match (true) {
            $this->scene !== '' => ['scene', ['scene' => $this->scene]],
            $this->sequence !== '' => ['sequence', ['storyboard_id' => (int) $this->sequence]],
            default => ['movie', []],
        };

        return view('livewire.post.review-queue', [
            'rows' => $s->queue($this->project, $this->filter, $scope, $ref),
            'counts' => $s->counts($this->project),
            'options' => $t->options($this->project),
        ]);
    }
}
