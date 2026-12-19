<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** In-app bell: list, unread counters (bell, chat, cart, approvals) and mark as read. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return DB::table('notifications')->where('user_id', $request->user()->id)->orderByDesc('id')->paginate(15);
    }

    public function counters(Request $request): JsonResponse
    {
        $u = $request->user();
        $out = ['notifications' => DB::table('notifications')->where('user_id', $u->id)->whereNull('read_at')->count()];
        if ($u->role === Perm::C) {
            $out['chat'] = DB::table('messages')->where('client_id', $u->id)->where('sender_id', '!=', $u->id)->whereNull('read_at')->count();
            $out['cart'] = (int) DB::table('cart_items')->where('user_id', $u->id)->sum('quantity');
        } else {
            if (Perm::can($u, 'chat')) {
                $out['chat'] = DB::table('messages as m')->join('users as c', 'c.id', '=', 'm.sender_id')->where('c.role', Perm::C)->whereNull('m.read_at')->distinct()->count('m.client_id');
            }
            if (Perm::can($u, 'approvals')) {
                $out['approvals'] = DB::table('approvals')->where('status', 'pending')->count();
            }
            if (Perm::can($u, 'orders')) {
                $out['orders'] = DB::table('orders')->where('channel', 'online')->where('status', 'pending')->count();
            }
        }

        return response()->json($out);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        DB::table('notifications')->where('id', $id)->where('user_id', $request->user()->id)->update(['read_at' => now()]);

        return response()->json(null, 204);
    }

    public function readAll(Request $request): JsonResponse
    {
        DB::table('notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(null, 204);
    }
}
