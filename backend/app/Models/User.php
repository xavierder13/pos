<?php

namespace App\Models;

use App\Models\Concerns\AuditsActivity;
use App\Models\Concerns\HasAttachments;
use App\Support\Rbac;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'active', 'must_change_password', 'password_never_expires', 'password_expiry_days'])]
#[Hidden(['password', 'remember_token', 'pos_pin'])]
class User extends Authenticatable
{
    use AuditsActivity, HasAttachments;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    // sign-in bookkeeping stays out of the audit trail
    protected array $auditIgnore = ['last_login_at', 'password_changed_at'];

    // keep spatie on the guard roles are stored for, under `auth:sanctum` too
    protected string $guard_name = Rbac::GUARD;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'must_change_password' => 'boolean',
            'password_never_expires' => 'boolean',
            'password_expiry_days' => 'integer',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // every new password (create, admin reset, own change, reset link) restarts the expiry clock
        static::saving(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();
            }
        });
    }

    /**
     * Days this user's password lasts: their own number, else the default
     * (Session Settings); null = never expires.
     */
    public function passwordLifetimeDays(): ?int
    {
        if ($this->password_never_expires) {
            return null;
        }

        return $this->password_expiry_days ?? SessionSetting::values()['password_expiry_days'];
    }

    public function passwordExpiresAt(): ?Carbon
    {
        $days = $this->passwordLifetimeDays();

        return $days === null ? null : ($this->password_changed_at ?? $this->created_at ?? now())->copy()->addDays($days);
    }

    public function passwordExpired(): bool
    {
        return $this->passwordExpiresAt()?->isPast() ?? false;
    }

    /**
     * The Change Password screen only (RequirePasswordChange): an administrator
     * asked for it, or the password had expired at sign-in (AuthController::login
     * sets the flag then). Expiry is checked at sign-in only, so a session already
     * open, e.g. a cashier mid-sale, is never cut off by it.
     */
    public function requiresPasswordChange(): bool
    {
        return (bool) $this->must_change_password;
    }
}
