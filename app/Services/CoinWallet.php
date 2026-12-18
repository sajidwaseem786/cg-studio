<?php

namespace App\Services;

use App\Models\CoinAllocation;
use App\Models\CoinRequest;
use App\Models\CoinTransaction;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Local coin ledger (V1.40 Team Wallet). Two source lots: non-transferable starting allowance (spent first)
 * and purchased coins (the only shareable lot). Every change writes a ledger row inside a locked transaction.
 * Plan changes and top-ups are SIMULATED — no payment is ever collected here.
 */
class CoinWallet
{
    /** V1.40 subscription tiers (CAD / month). */
    public const PLANS = [
        ['name' => 'Free', 'price' => 0, 'coins' => 150, 'storage' => 1, 'days' => 10, 'shared' => false, 'team' => 1, 'dept' => 0],
        ['name' => 'Basic', 'price' => 9.99, 'coins' => 1000, 'storage' => 25, 'days' => 90, 'shared' => true, 'team' => 10, 'dept' => 5],
        ['name' => 'Professional', 'price' => 24.99, 'coins' => 2000, 'storage' => 100, 'days' => 365, 'shared' => true, 'team' => 25, 'dept' => 5],
        ['name' => 'Studio', 'price' => 49.99, 'coins' => 4000, 'storage' => 500, 'days' => 730, 'shared' => true, 'team' => 50, 'dept' => 5],
    ];

    public const PACK = ['coins' => 1000, 'price' => 9.99];

    public const POLICY = ['grace' => 7, 'reminders' => '30, 7, 1'];

    /** Plans as configured in the Admin Panel ("Plan pricing & budgets"), else the V1.40 defaults. */
    public static function plans(): array
    {
        $o = \App\Support\Admin\Platform::get('plans');

        return is_array($o) && count($o) === count(self::PLANS) ? $o : self::PLANS;
    }

    public static function pack(): array
    {
        $o = \App\Support\Admin\Platform::get('pack');

        return is_array($o) ? $o + self::PACK : self::PACK;
    }

    public static function policy(): array
    {
        $o = \App\Support\Admin\Platform::get('policy');

        return is_array($o) ? $o + self::POLICY : self::POLICY;
    }

    public static function plan(User $u): array
    {
        $plans = self::plans();

        return $plans[$u->plan ?? 0] ?? $plans[0];
    }

    public static function paid(User $u): bool
    {
        return ($u->plan ?? 0) !== 0 && self::plan($u)['shared'];
    }

    public static function balance(User $u): int
    {
        return (int) $u->starter_coins + (int) $u->purchased_coins;
    }

    public static function retentionLabel(array $plan): string
    {
        return $plan['days'] === 730 ? '2 years' : $plan['days'].' days';
    }

    /** New accounts: one-time Free allowance. */
    public static function grantRegistration(User $u): void
    {
        if (CoinTransaction::where('user_id', $u->id)->exists()) {
            return;
        }
        $u->forceFill(['plans_granted' => [0], 'starter_coins' => 150])->save();
        self::log($u, 'Starting allowance', 150, 'Non-transferable', 'Free registration');
    }

    public static function log(User $u, string $kind, int $amount, string $source, string $detail = '', ?Project $p = null): CoinTransaction
    {
        return CoinTransaction::create(['user_id' => $u->id, 'project_id' => $p?->id, 'kind' => $kind, 'amount' => $amount, 'source' => $source, 'detail' => $detail]);
    }

    private static function locked(User $u, callable $fn)
    {
        return DB::transaction(function () use ($u, $fn) {
            $fresh = User::whereKey($u->id)->lockForUpdate()->first();
            $out = $fn($fresh);
            $u->setRawAttributes($fresh->fresh()->getAttributes(), true);

            return $out;
        });
    }

    /**
     * Admin Panel credit adjustment (Coin ledger & reconciliation). Always non-transferable (never becomes
     * purchased, shareable coins); a debit cannot take the allowance below zero. Local ledger only.
     */
    public static function adjust(User $u, int $amount, string $detail): CoinTransaction
    {
        return self::locked($u, function (User $f) use ($amount, $detail) {
            if ($amount === 0 || $f->starter_coins + $amount < 0) {
                throw new RuntimeException('The adjustment would take the non-transferable balance below zero.');
            }
            $f->starter_coins += $amount;
            $f->save();

            return self::log($f, 'Admin adjustment', $amount, 'Non-transferable', $detail);
        });
    }

    public static function topUp(User $u): void
    {
        self::locked($u, function (User $f) {
            $f->increment('purchased_coins', self::pack()['coins']);
            self::log($f, 'Simulated top-up', self::pack()['coins'], 'Purchased', 'CAD $'.number_format(self::pack()['price'], 2));
        });
    }

    public static function changePlan(User $u, int $i): void
    {
        if (! isset(self::plans()[$i]) || $i === (int) $u->plan) {
            return;
        }
        if ($i === 0 && CoinAllocation::where('user_id', $u->id)->where('remaining', '>', 0)->exists()) {
            throw new RuntimeException('Reclaim remaining team allocations before moving to Free.');
        }
        self::locked($u, function (User $f) use ($i) {
            $granted = $f->plans_granted ?? [0];
            $f->plan = $i;
            if (! in_array($i, $granted, true)) {
                $granted[] = $i;
                $f->starter_coins += self::plans()[$i]['coins'];
                self::log($f, 'Starting allowance', self::plans()[$i]['coins'], 'Non-transferable', self::plans()[$i]['name']);
            }
            $f->plans_granted = $granted;
            $f->save();
        });
    }

    /**
     * V1.41 generation flow: reserves coins for one confirmed job (starting allowance first, then purchased).
     * Returns the split so a failed job can be released into the same buckets exactly once, or null when short.
     */
    public static function reserve(User $u, int $n, string $label, ?Project $p = null): ?array
    {
        if ($n <= 0) {
            return ['starter' => 0, 'purchased' => 0];
        }

        return self::locked($u, function (User $f) use ($n, $label, $p) {
            if ($n > self::balance($f)) {
                return null;
            }
            $a = min($f->starter_coins, $n);
            $b = $n - $a;
            $f->starter_coins -= $a;
            $f->purchased_coins -= $b;
            $f->save();
            if ($a) {
                self::log($f, 'Generation', -$a, 'Starting allowance', $label, $p);
            }
            if ($b) {
                self::log($f, 'Generation', -$b, 'Purchased', $label, $p);
            }

            return ['starter' => $a, 'purchased' => $b];
        });
    }

    public static function release(User $u, array $split, string $label, ?Project $p = null): void
    {
        self::locked($u, function (User $f) use ($split, $label, $p) {
            $a = max(0, (int) ($split['starter'] ?? 0));
            $b = max(0, (int) ($split['purchased'] ?? 0));
            $f->starter_coins += $a;
            $f->purchased_coins += $b;
            $f->save();
            if ($a) {
                self::log($f, 'Generation released', $a, 'Starting allowance', $label, $p);
            }
            if ($b) {
                self::log($f, 'Generation released', $b, 'Purchased', $label, $p);
            }
        });
    }

    /** Personal spend: starting allowance first, then purchased coins. Returns false when the balance is short. */
    public static function spend(User $u, int $n, string $label, ?Project $p = null): bool
    {
        if ($n <= 0) {
            return true;
        }

        return self::locked($u, function (User $f) use ($n, $label, $p) {
            if ($n > self::balance($f)) {
                return false;
            }
            $a = min($f->starter_coins, $n);
            $b = $n - $a;
            $f->starter_coins -= $a;
            $f->purchased_coins -= $b;
            $f->save();
            if ($a) {
                self::log($f, 'Generation', -$a, 'Starting allowance', $label, $p);
            }
            if ($b) {
                self::log($f, 'Generation', -$b, 'Purchased', $label, $p);
            }

            return true;
        });
    }

    public static function allocate(User $u, Project $p, string $kind, string $recipient, int $n, int $threshold): CoinAllocation
    {
        if (! self::paid($u)) {
            throw new RuntimeException('Shared wallets require an active paid collaboration plan.');
        }

        return self::locked($u, function (User $f) use ($p, $kind, $recipient, $n, $threshold) {
            if ($n < 1 || $n > $f->purchased_coins || trim($recipient) === '') {
                throw new RuntimeException('Allocation requires sufficient purchased coins.');
            }
            $f->decrement('purchased_coins', $n);
            self::log($f, 'Allocated', -$n, 'Purchased', $recipient, $p);

            return CoinAllocation::create(['project_id' => $p->id, 'user_id' => $f->id, 'kind' => $kind, 'recipient' => trim($recipient), 'remaining' => $n, 'used' => 0, 'threshold' => $threshold]);
        });
    }

    public static function reclaim(User $u, CoinAllocation $a): void
    {
        self::locked($u, function (User $f) use ($a) {
            $a = CoinAllocation::whereKey($a->id)->lockForUpdate()->first();
            if (! $a->remaining) {
                return;
            }
            $f->increment('purchased_coins', $a->remaining);
            self::log($f, 'Reclaimed', $a->remaining, 'Purchased', $a->recipient, Project::find($a->project_id));
            $a->update(['remaining' => 0]);
        });
    }

    /** Assigned generation from an allocation: under the threshold it is debited, above it becomes a request. */
    public static function teamSpend(User $u, CoinAllocation $a, int $n, string $reason): string
    {
        if ($n > $a->remaining) {
            throw new RuntimeException('Insufficient team allocation.');
        }
        if ($n <= $a->threshold) {
            DB::transaction(function () use ($u, $a, $n, $reason) {
                $a->decrement('remaining', $n);
                $a->increment('used', $n);
                self::log($u, 'Team generation', -$n, 'Allocated purchased', $a->recipient.' · '.$reason, Project::find($a->project_id));
            });

            return 'debited';
        }
        CoinRequest::create(['project_id' => $a->project_id, 'coin_allocation_id' => $a->id, 'kind' => 'spend', 'amount' => $n, 'reason' => $reason]);

        return 'requested';
    }

    public static function approveRequest(User $u, CoinRequest $r): void
    {
        $a = CoinAllocation::findOrFail($r->coin_allocation_id);
        $p = Project::find($a->project_id);
        if (! self::paid($u)) {
            throw new RuntimeException('Allocation unavailable.');
        }
        self::locked($u, function (User $f) use ($r, $a, $p) {
            if ($r->kind === 'spend') {
                if ($a->remaining < $r->amount) {
                    throw new RuntimeException('Insufficient allocated balance.');
                }
                $a->decrement('remaining', $r->amount);
                $a->increment('used', $r->amount);
                self::log($f, 'Team generation', -$r->amount, 'Allocated purchased', $a->recipient.' · '.$r->reason, $p);
            } else {
                if ($f->purchased_coins < $r->amount) {
                    throw new RuntimeException('Insufficient purchased coins.');
                }
                $f->decrement('purchased_coins', $r->amount);
                $a->increment('remaining', $r->amount);
                self::log($f, 'Additional allocation', -$r->amount, 'Purchased', $a->recipient, $p);
            }
            $r->update(['status' => 'Approved']);
        });
    }
}
