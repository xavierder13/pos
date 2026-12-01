<?php

namespace App\Services\Sales;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

// Manager override at the till (pos-domain invariant 5: "a manager override records the approving user").
// The cashier's own permission is enough; otherwise a user holding the permission types their POS PIN.
// Wrong PINs are rate-limited per cashier (5 a minute) so a PIN can't be guessed at the till.
final class ManagerOverride
{
    public static function approve(?string $pin, string $permission, User $cashier, string $what): User
    {
        if ($cashier->can($permission)) {
            return $cashier;
        }
        if ($pin === null || $pin === '') {
            throw new BusinessRuleException("{$what} needs a manager PIN.", 403);
        }

        $key = 'pos-pin:'.$cashier->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new BusinessRuleException('Too many wrong PINs: wait a minute.', 429);
        }
        $approver = User::where('active', true)->whereNotNull('pos_pin')->get(['id', 'name', 'pos_pin'])
            ->first(fn (User $u) => Hash::check($pin, $u->pos_pin));
        if (! $approver) {
            RateLimiter::hit($key, 60);
            throw new BusinessRuleException('Wrong PIN.', 403);
        }
        RateLimiter::clear($key);
        $approver = User::findOrFail($approver->id);
        if (! $approver->can($permission)) {
            throw new BusinessRuleException("{$approver->name} can't approve that.", 403);
        }

        return $approver;
    }

    // a new PIN must not match anyone else's (the PIN alone identifies the approver)
    public static function pinTaken(string $pin, int $exceptUserId): bool
    {
        return User::whereNotNull('pos_pin')->whereKeyNot($exceptUserId)->get(['id', 'pos_pin'])
            ->contains(fn (User $u) => Hash::check($pin, $u->pos_pin));
    }
}
