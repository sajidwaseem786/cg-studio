<?php

namespace App\Livewire\Admin;

use App\Models\CoinTransaction;
use App\Models\User;
use App\Services\CoinWallet;
use App\Support\Admin\Audit;
use RuntimeException;

/** Append-only coin ledger (local, not real money). Finance can post a reasoned, audited credit adjustment. */
class Ledger extends AdminPage
{
    protected string $page = 'ledger';

    public string $account = '';

    public string $amount = '';

    public function credit(): void
    {
        $this->authorizeWrite();
        $this->validate(['account' => 'required|email|exists:users,email', 'amount' => 'required|integer|between:-100000,100000|not_in:0'],
            ['account.exists' => 'No account with this email.']);
        $reason = $this->requireReason();
        $user = User::where('email', $this->account)->firstOrFail();
        try {
            $tx = CoinWallet::adjust($user, (int) $this->amount, 'Admin adjustment: '.$reason);
        } catch (RuntimeException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }
        Audit::log('Coin credit adjustment', 'user:'.$user->id, $reason, ['transaction' => $tx->id, 'amount' => (int) $this->amount]);
        $this->account = $this->amount = '';
        $this->done('Adjustment TX-'.$tx->id.' posted to the local ledger.');
    }

    public function export()
    {
        Audit::log('Ledger exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['entry', 'account', 'type', 'source', 'delta', 'project_id', 'detail', 'created_at']);
            CoinTransaction::orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, ['TX-'.$t->id, 'user:'.$t->user_id, $t->kind, $t->source, $t->amount, $t->project_id, $t->detail, $t->created_at]);
                }
            });
            fclose($out);
        }, 'cg-studio-coin-ledger-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    protected function with(): array
    {
        $rows = CoinTransaction::latest('id')->limit(300)->get();
        $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('name', 'id');

        return ['rows' => $rows->filter(fn ($t) => $this->matches('TX-'.$t->id, (string) ($names[$t->user_id] ?? ''), $t->kind, $t->source, (string) $t->detail)), 'names' => $names];
    }
}
