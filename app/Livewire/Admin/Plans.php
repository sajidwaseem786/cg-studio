<?php

namespace App\Livewire\Admin;

use App\Services\CoinWallet;
use App\Support\Admin\Audit;
use App\Support\Admin\Platform;

/**
 * Plan pricing & budgets. Edits the four V1.40 plans and the top-up / retention policy used by the Studio's
 * (simulated) subscription and wallet pages. Existing grants and transactions are never reissued or changed.
 */
class Plans extends AdminPage
{
    protected string $page = 'plans';

    public array $form = [];

    protected function prepare(string $dialog, ?string $subject): void
    {
        if ($dialog === 'plan') {
            $this->form = CoinWallet::plans()[(int) $subject] ?? [];
        } elseif ($dialog === 'topup') {
            $this->form = CoinWallet::pack() + CoinWallet::policy();
        } elseif ($dialog === 'budget') {
            $this->form = ['budget_warning' => Platform::get('budget_warning'), 'world_cap' => Platform::get('world_cap')];
        }
    }

    public function savePlan(): void
    {
        $this->authorizeWrite();
        $i = (int) $this->subject;
        $plans = CoinWallet::plans();
        abort_unless(isset($plans[$i]), 404);
        $this->validate([
            'form.price' => 'required|numeric|min:0|max:10000', 'form.coins' => 'required|integer|min:0|max:1000000',
            'form.storage' => 'required|integer|min:1|max:100000', 'form.days' => 'required|integer|min:1|max:3650',
            'form.team' => 'required|integer|min:1|max:1000', 'form.dept' => 'required|integer|min:0|max:100',
        ]);
        if ($i === 0 && ((float) $this->form['price'] !== 0.0 || (int) $this->form['team'] !== 1 || (int) $this->form['dept'] !== 0)) {
            $this->addError('form.price', 'Free must stay at $0 and personal-only (1 seat, no departments).');

            return;
        }
        $reason = $this->requireReason();
        $old = $plans[$i];
        $plans[$i] = ['name' => $old['name'], 'price' => round((float) $this->form['price'], 2), 'coins' => (int) $this->form['coins'], 'storage' => (int) $this->form['storage'],
            'days' => (int) $this->form['days'], 'shared' => $old['shared'], 'team' => (int) $this->form['team'], 'dept' => (int) $this->form['dept']];
        Platform::set('plans', $plans);
        Audit::log('Plan updated', 'plan:'.$old['name'], $reason, ['before' => $old, 'after' => $plans[$i]]);
        $this->done($old['name'].' plan updated. Existing grants are unchanged.');
    }

    public function saveTopup(): void
    {
        $this->authorizeWrite();
        $this->validate(['form.price' => 'required|numeric|min:0.01|max:10000', 'form.coins' => 'required|integer|min:1|max:1000000',
            'form.grace' => 'required|integer|min:0|max:365', 'form.reminders' => ['required', 'string', 'max:60', 'regex:/^\s*\d+(\s*,\s*\d+)*\s*$/']]);
        $reason = $this->requireReason();
        $before = CoinWallet::pack() + CoinWallet::policy();
        Platform::set('pack', ['coins' => (int) $this->form['coins'], 'price' => round((float) $this->form['price'], 2)]);
        Platform::set('policy', ['grace' => (int) $this->form['grace'], 'reminders' => preg_replace('/\s*,\s*/', ', ', trim($this->form['reminders']))]);
        Audit::log('Top-up & retention policy updated', 'policy:topup', $reason, ['before' => $before, 'after' => CoinWallet::pack() + CoinWallet::policy()]);
        $this->done('Top-up and retention policy updated.');
    }

    public function saveBudget(): void
    {
        $this->authorizeWrite();
        $this->validate(['form.budget_warning' => 'required|integer|between:1,100', 'form.world_cap' => 'required|integer|between:0,1000000']);
        $reason = $this->requireReason();
        $before = ['budget_warning' => Platform::get('budget_warning'), 'world_cap' => Platform::get('world_cap')];
        Platform::set('budget_warning', (int) $this->form['budget_warning']);
        Platform::set('world_cap', (int) $this->form['world_cap']);
        Audit::log('Budget policy updated', 'policy:budget', $reason, ['before' => $before, 'after' => $this->form]);
        $this->done('Budget policy updated.');
    }

    protected function with(): array
    {
        return ['plans' => CoinWallet::plans(), 'pack' => CoinWallet::pack(), 'policy' => CoinWallet::policy(),
            'warning' => Platform::get('budget_warning'), 'worldCap' => Platform::get('world_cap'), 'cap' => (int) config('cgstudio.default_budget', 1000)];
    }
}
