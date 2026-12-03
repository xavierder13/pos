<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Session Settings (one row): how long a sign-in may sit idle and how long it
 * may last at most. Enforced by CheckSessionActivity; sent to the SPA on
 * login / init as `session` for its idle timer. Also the default password
 * lifetime (password_expiry_days) for users without their own (User::passwordExpiresAt).
 */
#[Fillable(['idle_timeout_minutes', 'session_lifetime_minutes', 'password_expiry_days'])]
class SessionSetting extends Model
{
    use AuditsActivity;

    public const IDLE_MIN = 5;

    public const IDLE_MAX = 480;

    public const LIFETIME_MIN = 30;

    public const LIFETIME_MAX = 10080;   // 7 days

    public const PASSWORD_DAYS_MIN = 1;

    public const PASSWORD_DAYS_MAX = 365;

    public const PASSWORD_DAYS_DEFAULT = 90;

    // versioned: bump when values() gains a key, so a value cached before a migration is never read
    private const CACHE_KEY = 'session_settings.v2';

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
    }

    public static function current(): self
    {
        return self::query()->first() ?? self::create(['idle_timeout_minutes' => 30, 'session_lifetime_minutes' => 720, 'password_expiry_days' => self::PASSWORD_DAYS_DEFAULT]);
    }

    /**
     * @return array{idle_timeout_minutes: int, session_lifetime_minutes: int, password_expiry_days: int}
     */
    public static function values(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $s = self::current();

            return [
                'idle_timeout_minutes' => (int) $s->idle_timeout_minutes,
                'session_lifetime_minutes' => (int) $s->session_lifetime_minutes,
                'password_expiry_days' => (int) $s->password_expiry_days,
            ];
        });
    }

    protected function auditLogName(): string
    {
        return 'Administration';
    }
}
