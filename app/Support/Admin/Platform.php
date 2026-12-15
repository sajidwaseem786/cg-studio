<?php

namespace App\Support\Admin;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Schema;

/**
 * Platform settings edited in the Admin Panel ("Platform settings", "Security", "Plans", "Recommendations").
 * Defaults are the prototype's proposed values; missing table (fresh install before migrate) = defaults.
 */
class Platform
{
    public const DEFAULTS = [
        'kill_switch' => false,          // emergency paid generation stop (enforced in FalClient)
        'public_sharing' => true,        // public preset publishing (submissions go to moderation)
        'catalogue_sync_hours' => 6,
        'budget_warning' => 80,
        'world_cap' => 600,
        'otp_digits' => 8, 'otp_expiry' => 5, 'otp_attempts' => 5, // proposed email passcode policy (not sent: no mail provider yet)
        'admin_confirm_minutes' => 30,   // admin password re-confirmation window
        'recommendations' => [],         // task => model id override
        'plans' => null,                 // CoinWallet plan overrides (list)
        'pack' => null,                  // top-up pack override
        'policy' => null,                // retention grace / reminders override
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = [];
            try {
                if (Schema::hasTable('platform_settings')) {
                    $rows = PlatformSetting::pluck('value', 'key')->all();
                }
            } catch (\Throwable) {
                $rows = [];
            }
            self::$cache = array_replace(self::DEFAULTS, array_intersect_key($rows, self::DEFAULTS));
        }

        return self::$cache;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        PlatformSetting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => auth()->id()]);
        self::flush();
    }

    public static function flush(): void
    {
        self::$cache = null;
    }

    public static function killSwitch(): bool
    {
        return (bool) self::get('kill_switch');
    }
}
