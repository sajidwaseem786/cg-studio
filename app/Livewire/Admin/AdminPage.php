<?php

namespace App\Livewire\Admin;

use App\Support\Admin\Access;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Base of the 24 Admin Panel pages (reference/v1.40/CG_Studio_Admin_Panel_v1_40.html).
 * The `admin` middleware guards the routes; boot() repeats the check for every Livewire update (TE-05),
 * and every write goes through authorizeWrite() (least privilege per role) and Audit::log().
 */
#[Layout('layouts.admin')]
abstract class AdminPage extends Component
{
    /** Page key in Access::GROUPS. */
    protected string $page = 'overview';

    public string $search = '';

    /** Open dialog name ('' = closed) and its subject. */
    public string $dialog = '';

    public ?string $subject = null;

    public string $reason = '';

    /** Confirmation toast of the last action. */
    public string $status = '';

    public function boot(): void
    {
        abort_unless(Access::isAdmin(auth()->user()), 403, 'Administrator access only.');
    }

    public function canWrite(): bool
    {
        return Access::canWrite(auth()->user(), $this->page);
    }

    protected function authorizeWrite(): void
    {
        abort_unless($this->canWrite(), 403, 'Your administrator role is read-only on this page.');
    }

    public function open(string $dialog, ?string $subject = null): void
    {
        $this->resetErrorBag();
        $this->dialog = $dialog;
        $this->subject = $subject;
        $this->reason = '';
        $this->prepare($dialog, $subject);
    }

    /** Hook for pages that pre-fill a dialog form. */
    protected function prepare(string $dialog, ?string $subject): void {}

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->subject = null;
        $this->reason = '';
        $this->resetErrorBag();
    }

    protected function requireReason(): string
    {
        $this->validate(['reason' => 'required|string|min:4|max:500'], ['reason.required' => 'Enter a reason for the audit trail.', 'reason.min' => 'Enter a reason for the audit trail.']);

        return trim($this->reason);
    }

    protected function done(string $message): void
    {
        $this->closeDialog();
        $this->status = $message;
    }

    protected function matches(string ...$fields): bool
    {
        $q = mb_strtolower(trim($this->search));

        return $q === '' || str_contains(mb_strtolower(implode(' ', $fields)), $q);
    }

    protected function title(): string
    {
        return Access::label($this->page);
    }

    public function render()
    {
        return view('livewire.admin.page', ['view' => 'livewire.admin.'.$this->page] + $this->with())
            ->layout('layouts.admin', ['title' => $this->title(), 'page' => $this->page]);
    }

    /** Page data. */
    protected function with(): array
    {
        return [];
    }
}
