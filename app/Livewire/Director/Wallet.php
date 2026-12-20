<?php

namespace App\Livewire\Director;

use App\Models\Activity;
use App\Models\CoinAllocation;
use App\Models\CoinRequest;
use App\Models\CoinTransaction;
use App\Models\Project;
use App\Services\CoinWallet;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/**
 * Project Coins & Team Wallet (V1.40 route team-wallet). Local ledger only — top-ups are simulated, no payment.
 * Allocation section works on the active project (last opened).
 */
#[Layout('layouts.app')]
#[Title('Project Coins & Team Wallet')]
class Wallet extends Component
{
    public array $alloc = ['kind' => 'Team member', 'recipient' => '', 'amount' => '', 'threshold' => 100];

    /** Inline amount/reason prompt: [action, allocation|request id] */
    public ?array $ask = null;

    public string $askAmount = '';

    public string $askReason = '';

    public string $notice = '';

    public function project(): ?Project
    {
        $id = session('cg_active_project');

        return $id ? Project::where('user_id', auth()->id())->find($id) : auth()->user()->projects()->latest('updated_at')->first();
    }

    public function topUp(): void
    {
        CoinWallet::topUp(auth()->user());
        $this->notice = 'Simulated top-up added 1,000 purchased coins. No payment was processed.';
    }

    public function allocate(): void
    {
        $p = $this->project();
        if (! $p) {
            return;
        }
        $this->validate([
            'alloc.kind' => 'required|in:Team member,Department,Assignment',
            'alloc.recipient' => 'required|string|max:120',
            'alloc.amount' => 'required|integer|min:1',
            'alloc.threshold' => 'required|integer|min:0',
        ]);
        try {
            CoinWallet::allocate(auth()->user(), $p, $this->alloc['kind'], $this->alloc['recipient'], (int) $this->alloc['amount'], (int) $this->alloc['threshold']);
            Activity::log($p, 'wallet.allocated', "Allocated {$this->alloc['amount']} purchased coins to {$this->alloc['recipient']}");
            $this->alloc = ['kind' => 'Team member', 'recipient' => '', 'amount' => '', 'threshold' => 100];
            $this->notice = 'Purchased coins allocated to the project.';
        } catch (RuntimeException $e) {
            $this->addError('alloc.amount', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    private function allocation(int $id): CoinAllocation
    {
        return CoinAllocation::where('user_id', auth()->id())->where('project_id', $this->project()?->id)->findOrFail($id);
    }

    public function reclaim(int $id): void
    {
        CoinWallet::reclaim(auth()->user(), $this->allocation($id));
        $this->notice = 'Unused coins reclaimed to your purchased balance.';
    }

    public function openAsk(string $kind, int $id): void
    {
        if (! CoinWallet::paid(auth()->user()) && $kind !== 'coin-adjust') {
            $this->notice = 'Paid collaboration plan required.';

            return;
        }
        $this->ask = [$kind, $id];
        $this->askAmount = $kind === 'coin-adjust' ? (string) CoinRequest::find($id)?->amount : '100';
        $this->askReason = '';
        $this->resetErrorBag();
    }

    public function submitAsk(): void
    {
        [$kind, $id] = $this->ask ?? [null, null];
        $rules = ['askAmount' => 'required|integer|min:1'];
        if ($kind !== 'coin-adjust') {
            $rules['askReason'] = 'required|string|max:200';
        }
        $this->validate($rules, [], ['askAmount' => 'amount', 'askReason' => 'reason']);
        $n = (int) $this->askAmount;
        try {
            if ($kind === 'team-spend') {
                $r = CoinWallet::teamSpend(auth()->user(), $this->allocation($id), $n, trim($this->askReason));
                $this->notice = $r === 'debited' ? 'Assigned generation debited from the allocation (demo).' : 'Above the approval threshold — a coin request was created.';
            } elseif ($kind === 'coin-request') {
                $a = $this->allocation($id);
                CoinRequest::create(['project_id' => $a->project_id, 'coin_allocation_id' => $a->id, 'kind' => 'allocation', 'amount' => $n, 'reason' => trim($this->askReason)]);
                $this->notice = 'Coin request recorded.';
            } elseif ($kind === 'coin-adjust') {
                $r = $this->request($id);
                $r->update(['amount' => $n]);
                CoinWallet::approveRequest(auth()->user(), $r);
                $this->notice = 'Request approved with the adjusted amount.';
            }
            $this->ask = null;
        } catch (RuntimeException $e) {
            $this->addError('askAmount', \App\Support\ProviderText::neutral($e->getMessage()));
        }
    }

    private function request(int $id): CoinRequest
    {
        return CoinRequest::where('project_id', $this->project()?->id)->where('status', 'Pending')
            ->whereIn('coin_allocation_id', CoinAllocation::where('user_id', auth()->id())->select('id'))->findOrFail($id);
    }

    public function approveRequest(int $id): void
    {
        try {
            CoinWallet::approveRequest(auth()->user(), $this->request($id));
            $this->notice = 'Request approved.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function denyRequest(int $id): void
    {
        $this->request($id)->update(['status' => 'Declined']);
    }

    public function render()
    {
        $u = auth()->user()->fresh();
        $p = $this->project();

        return view('livewire.director.wallet', [
            'u' => $u,
            'p' => $p,
            'paid' => CoinWallet::paid($u),
            'balance' => CoinWallet::balance($u),
            'allocated' => (int) CoinAllocation::where('user_id', $u->id)->sum('remaining'),
            'rows' => $p ? CoinAllocation::where('user_id', $u->id)->where('project_id', $p->id)->get() : collect(),
            'requests' => $p ? CoinRequest::where('project_id', $p->id)->whereIn('coin_allocation_id', CoinAllocation::where('user_id', $u->id)->select('id'))->latest()->get() : collect(),
            'allocNames' => CoinAllocation::where('user_id', $u->id)->pluck('recipient', 'id'),
            'ledger' => CoinTransaction::where('user_id', $u->id)->latest('id')->limit(200)->get(),
            'projects' => Project::where('user_id', $u->id)->where('kind', 'film')->pluck('title', 'id'),
            'pack' => CoinWallet::pack(),
        ]);
    }
}
