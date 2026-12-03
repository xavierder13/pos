<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Require password change at next sign-in", or a password that had expired
 * at sign-in (User::requiresPasswordChange): until the user sets a new password
 * (PUT /auth/profile), every other API call answers 403 with
 * `code: password_change_required` — the SPA shows only its Change Password
 * screen. Applied to every route outside /auth.
 */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->requiresPasswordChange()) {
            return response()->json([
                'message' => $user->passwordExpired()
                    ? 'Your password has expired. Choose a new one to continue.'
                    : 'You must change your password before continuing.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
