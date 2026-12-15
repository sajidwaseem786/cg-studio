<?php

namespace App\Livewire\Admin;

use App\Support\Admin\Audit;
use App\Support\Admin\Platform;

/**
 * Security & email passcodes: the proposed action-bound passcode policy (stored; no email is sent — a mail
 * provider is to confirm) and the administrator re-confirmation window, which is enforced (EnsureAdmin).
 */
class Security extends AdminPage
{
    protected string $page = 'security';

    public array $form = [];

    private const KEYS = ['otp_digits', 'otp_expiry', 'otp_attempts', 'admin_confirm_minutes'];

    public function mount(): void
    {
        $this->form = collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => Platform::get($k)])->all();
    }

    public function save(): void
    {
        $this->authorizeWrite();
        $this->validate(['form.otp_digits' => 'required|integer|between:6,10', 'form.otp_expiry' => 'required|integer|between:1,30',
            'form.otp_attempts' => 'required|integer|between:1,10', 'form.admin_confirm_minutes' => 'required|integer|between:5,240']);
        $this->form = array_intersect_key($this->form, array_flip(self::KEYS));
        $before = [];
        foreach ($this->form as $k => $v) {
            $before[$k] = Platform::get($k);
            Platform::set($k, (int) $v);
        }
        Audit::log('Security policy updated', 'policy:security', null, ['before' => $before, 'after' => array_map('intval', $this->form)]);
        $this->status = 'Security policy saved.';
    }
}
