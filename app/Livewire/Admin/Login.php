<?php

namespace App\Livewire\Admin;

use App\Models\User;
use App\Support\Admin\Access;
use App\Support\Admin\Audit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Separate administrator sign-in (/admin/login). Only active accounts with an admin role can sign in here;
 * Studio accounts get the same generic error as a wrong password and are NOT signed in (no account probing).
 * A successful sign-in also counts as the admin password confirmation (EnsureAdmin window).
 */
#[Layout('layouts.admin-guest')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function mount()
    {
        if (Access::isAdmin(auth()->user()) && session('cg_admin_confirmed_at')) {
            return redirect()->route('admin.overview');
        }
    }

    public function login()
    {
        $this->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200']);
        $key = 'admin-login:'.Str::lower($this->email).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.');

            return null;
        }
        $user = User::where('email', $this->email)->first();
        $ok = $user && Hash::check($this->password, $user->password) && Access::isAdmin($user);
        $this->password = '';
        if (! $ok) {
            RateLimiter::hit($key, 300);
            Audit::log('Admin sign-in refused', 'email:'.Str::lower(Str::limit($this->email, 120, '')));
            $this->addError('email', 'These credentials are not valid for administrator access.');

            return null;
        }
        RateLimiter::clear($key);
        Auth::login($user);
        session()->regenerate();
        session()->put('cg_admin_confirmed_at', time());
        Audit::log('Admin signed in');

        $intended = session()->pull('url.intended');

        return redirect()->to($intended && Str::startsWith($intended, url('/admin')) ? $intended : route('admin.overview'));
    }

    public function render()
    {
        return view('livewire.admin.login');
    }
}
