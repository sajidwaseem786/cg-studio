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
        ];
    }
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function storageLimitBytes(): int
    {
        return $this->storage_limit_bytes ?: config('cgstudio.default_storage_limit_mb') * 1024 * 1024;
    }

    public function storageUsedBytes(): int
    {
        return (int) AssetVersion::whereIn('asset_id', Asset::whereIn('project_id', $this->projects()->withTrashed()->select('id'))->select('id'))
            ->sum('size_bytes');
    }
}
