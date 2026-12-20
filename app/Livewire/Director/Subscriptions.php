<?php

namespace App\Livewire\Director;

use App\Models\Activity;
use App\Models\Project;
use App\Services\CoinWallet;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use RuntimeException;

/**
 * Storage & Subscription Plans (V1.40 route subscriptions). Plan changes are SIMULATED: no payment, no renewal,
 * no deletion. A tier's starting allowance is granted once per account.
 */
#[Layout('layouts.app')]
#[Title('Storage & Subscription Plans')]
class Subscriptions extends Component
{
    public string $notice = '';

    public function selectPlan(int $i): void
    {
        try {
            CoinWallet::changePlan(auth()->user(), $i);
            $this->notice = 'Demo plan changed. No payment collected.';
        } catch (RuntimeException $e) {
            $this->notice = \App\Support\ProviderText::neutral($e->getMessage());
        }
    }

    public function render()
    {
        $u = auth()->user()->fresh();
        $id = session('cg_active_project');
        $p = $id ? Project::where('user_id', $u->id)->find($id) : $u->projects()->latest('updated_at')->first();
        $plan = CoinWallet::plan($u);
        // Last authorized project access ≈ last project activity (login alone does not reset inactivity).
        $last = $p ? ($p->activities()->latest()->value('created_at') ?? $p->updated_at) : null;

        return view('livewire.director.subscriptions', [
            'u' => $u, 'plans' => CoinWallet::plans(), 'plan' => $plan, 'policy' => CoinWallet::policy(),
            'p' => $p, 'last' => $last, 'expiry' => $last?->copy()->addDays($plan['days']),
        ]);
    }
}
