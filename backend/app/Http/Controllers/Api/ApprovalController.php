<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Approvals;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Approve or reject a pending request (the list itself is the "approvals" Registry resource). */
class ApprovalController extends Controller
{
    public function decide(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'approvals', 'edit');
        $d = $request->validate(['approve' => 'required|boolean', 'reason' => 'nullable|string|max:255']);
        DB::transaction(function () use ($id, $d, $request) {
            $a = DB::table('approvals')->lockForUpdate()->find($id) ?? abort(404);
            Approvals::decide($a, (bool) $d['approve'], $d['reason'] ?? null, $request->user());
        });

        return response()->json(DB::table('approvals')->find($id));
    }

    public function counts(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'approvals', 'view');

        return response()->json(DB::table('approvals')->where('status', 'pending')->groupBy('type')->selectRaw('type, count(*) as n')->pluck('n', 'type'));
    }
}
