<?php

namespace App\Livewire\Admin;

use App\Models\SupportCase;
use App\Models\User;
use App\Support\Admin\Audit;

/** Support desk: cases referenced by job, export or preset id. Financial outcomes go to the coin ledger. */
class Support extends AdminPage
{
    protected string $page = 'support';

    public array $form = ['account' => '', 'subject' => '', 'reference' => '', 'status' => 'Open', 'notes' => ''];

    protected function prepare(string $dialog, ?string $subject): void
    {
        $c = $dialog === 'case' && $subject ? SupportCase::with('user:id,email')->find((int) $subject) : null;
        $this->form = ['account' => (string) $c?->user?->email, 'subject' => (string) $c?->subject, 'reference' => (string) $c?->reference, 'status' => $c->status ?? 'Open', 'notes' => (string) $c?->notes];
    }

    public function saveCase(): void
    {
        $this->authorizeWrite();
        $this->validate([
            'form.account' => 'nullable|email|exists:users,email', 'form.subject' => 'required|string|max:190', 'form.reference' => 'nullable|string|max:60',
            'form.status' => 'required|in:'.implode(',', SupportCase::STATUSES), 'form.notes' => 'nullable|string|max:5000',
        ], ['form.account.exists' => 'No account with this email.']);
        $c = $this->subject ? SupportCase::findOrFail((int) $this->subject) : new SupportCase(['created_by' => auth()->id()]);
        $before = $c->exists ? $c->only(['subject', 'reference', 'status']) : null;
        $c->fill(['user_id' => $this->form['account'] ? User::where('email', $this->form['account'])->value('id') : null,
            'subject' => $this->form['subject'], 'reference' => $this->form['reference'] ?: null, 'status' => $this->form['status'], 'notes' => $this->form['notes'] ?: null])->save();
        Audit::log($before ? 'Support case updated' : 'Support case opened', $c->code(), null, ['before' => $before, 'after' => $c->only(['subject', 'reference', 'status'])]);
        $this->done($c->code().' saved.');
    }

    protected function with(): array
    {
        return ['rows' => SupportCase::latest('id')->limit(300)->get()->filter(fn ($c) => $this->matches($c->code(), $c->subject, (string) $c->reference, $c->status))];
    }
}
