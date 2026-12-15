<?php

namespace App\Livewire\Admin;

use App\Support\Admin\Access;
use App\Support\Admin\Audit;
use App\Support\Admin\Platform;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Administrator re-confirmation before the Admin Panel opens (decision 31: email passcode MFA to confirm). */
#[Layout('layouts.admin')]
class Confirm extends Component
{
    public string $password = '';

    public function boot(): void
    {
        abort_unless(Access::isAdmin(auth()->user()), 403, 'Administrator access only.');
    }

    public function confirm()
    {
        $key = 'admin-confirm:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, (int) Platform::get('otp_attempts') ?: 5)) {
            $this->addError('password', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');

            return null;
        }
        if (! Hash::check($this->password, auth()->user()->password)) {
            RateLimiter::hit($key, 300);
            $this->password = '';
            $this->addError('password', 'The password is incorrect.');

            return null;
        }
        RateLimiter::clear($key);
        session()->regenerate(); // new session id on privilege elevation
        session()->put('cg_admin_confirmed_at', time());
        Audit::log('Admin session confirmed');

        return redirect()->intended(route('admin.overview'));
    }

    public function render()
    {
        return view('livewire.admin.confirm')->layout('layouts.admin', ['title' => 'Confirm administrator access', 'page' => null]);
    }
}
