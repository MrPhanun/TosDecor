<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Security center: who is signed in where, locked accounts, and forcing a user to sign out. */
class SecurityController extends Controller
{
    public function sessions(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'security', 'view');
        $rows = DB::table('personal_access_tokens as t')->join('users as u', 'u.id', '=', 't.tokenable_id')->where('t.tokenable_type', User::class)
            ->where(fn ($q) => $q->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()))
            ->orderByDesc(DB::raw('coalesce(t.last_used_at, t.created_at)'))->limit(200)
            ->get(['t.id', 't.name as device', 't.created_at', 't.last_used_at', 't.expires_at', 'u.id as user_id', 'u.name', 'u.email', 'u.role']);
        $locked = DB::table('users')->where('locked_until', '>', now())->get(['id', 'name', 'email', 'role', 'locked_until']);

        return response()->json(['sessions' => $rows, 'locked' => $locked, 'current_token' => $request->user()->currentAccessToken()->id]);
    }

    public function forceLogout(Request $request, int $userId): JsonResponse
    {
        Perm::check($request->user(), 'security', 'edit');
        $u = User::findOrFail($userId);
        $q = $u->tokens();
        if ($u->id === $request->user()->id) {
            $q->where('id', '!=', $request->user()->currentAccessToken()->id);          // keep this browser
        }
        $n = $q->delete();
        Audit::log($request->user(), 'force_logout', 'users', $u->id, null, null, "Signed out {$n} session(s) of {$u->email}");

        return response()->json(['signed_out' => $n]);
    }

    public function revoke(Request $request, int $tokenId): JsonResponse
    {
        Perm::check($request->user(), 'security', 'edit');
        abort_if($tokenId === $request->user()->currentAccessToken()->id, 422, 'Use "Sign out" to end your own session.');
        $t = DB::table('personal_access_tokens')->find($tokenId) ?? abort(404);
        DB::table('personal_access_tokens')->where('id', $tokenId)->delete();
        Audit::log($request->user(), 'force_logout', 'users', $t->tokenable_id, null, null, 'Ended one session');

        return response()->json(['ok' => true]);
    }

    public function unlock(Request $request, int $userId): JsonResponse
    {
        Perm::check($request->user(), 'security', 'edit');
        DB::table('users')->where('id', $userId)->update(['locked_until' => null, 'failed_logins' => 0]);
        Audit::log($request->user(), 'unlocked', 'users', $userId);

        return response()->json(['ok' => true]);
    }
}
