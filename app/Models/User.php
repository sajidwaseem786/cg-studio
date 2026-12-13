<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'plans_granted' => 'array',
            'plan' => 'integer',
            'starter_coins' => 'integer',
            'purchased_coins' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // One-time Free starting allowance (non-transferable). See App\Services\CoinWallet.
        static::created(fn (User $u) => \App\Services\CoinWallet::grantRegistration($u));
    }

    /** Film projects. The hidden Quick Creation workspace (kind = quick) is not a project in the UI. */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class)->where('kind', 'film');
    }

    public function storageLimitBytes(): int
    {
        // An explicit per-account limit wins; otherwise the subscription plan's storage (V1.40).
        return $this->storage_limit_bytes ?: \App\Services\CoinWallet::plan($this)['storage'] * 1024 * 1024 * 1024;
    }

    public function storageUsedBytes(): int
    {
        return (int) AssetVersion::whereIn('asset_id', Asset::whereIn('project_id', Project::withTrashed()->where('user_id', $this->id)->select('id'))->select('id'))
            ->sum('size_bytes');
    }
}
