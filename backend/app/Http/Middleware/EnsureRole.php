<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in, active, and one of the given roles ("staff" = any role except client).
 * Also slides the token's expiry forward, which is how the Security center's session timeout works.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || $user->status !== 'active' || $user->trashed()) {
            $user?->currentAccessToken()?->delete();

            return response()->json(['message' => 'Your account is blocked. Please contact the shop.'], 401);
        }
        $ok = in_array($user->role, $roles, true) || (in_array('staff', $roles, true) && $user->isStaff());
        if (! $ok) {
            return response()->json(['message' => 'You do not have permission to perform this action.'], 403);
        }

        $token = $user->currentAccessToken();
        $minutes = (int) Settings::get('session_timeout_minutes', '120');
        if ($token && method_exists($token, 'forceFill') && $minutes > 0 && (! $token->expires_at || $token->expires_at->diffInSeconds(now()->addMinutes($minutes), false) > 60)) {
            $token->forceFill(['expires_at' => now()->addMinutes($minutes)])->save();
        }

        return $next($request);
    }
}
