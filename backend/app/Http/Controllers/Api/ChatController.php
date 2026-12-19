<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Notify;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Customer chat. Each client has one conversation with the shop; any Seller or Manager can answer it.
 * Clients see "unread" for staff replies, staff see "unread" for client messages.
 */
class ChatController extends Controller
{
    /** staff: list of conversations, newest first */
    public function threads(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'chat', 'view');
        $last = DB::table('messages')->groupBy('client_id')->selectRaw('client_id, max(id) as last_id');
        $q = DB::table('users as c')->joinSub($last, 'l', 'l.client_id', '=', 'c.id')->join('messages as m', 'm.id', '=', 'l.last_id')
            ->select('c.id as client_id', 'c.name', 'c.email', 'c.phone', 'm.body as last_body', 'm.created_at as last_at', 'm.sender_id',
                DB::raw('(select count(*) from messages x where x.client_id = c.id and x.sender_id = c.id and x.read_at is null) as unread'))
            ->orderByDesc('l.last_id');
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('c.name', 'like', "%$t%")->orWhere('c.phone', 'like', "%$t%")->orWhere('c.email', 'like', "%$t%"));
        }

        return response()->json($q->limit(100)->get());
    }

    private function clientId(Request $request): int
    {
        $u = $request->user();
        if ($u->role === Perm::C) {
            return $u->id;
        }
        Perm::check($u, 'chat', 'view');

        return (int) $request->validate(['client_id' => 'required|exists:users,id'])['client_id'];
    }

    public function messages(Request $request): JsonResponse
    {
        $cid = $this->clientId($request);
        $u = $request->user();
        // opening the conversation marks the other side's messages as read
        DB::table('messages')->where('client_id', $cid)->whereNull('read_at')
            ->when($u->role === Perm::C, fn ($q) => $q->where('sender_id', '!=', $cid), fn ($q) => $q->where('sender_id', $cid))->update(['read_at' => now()]);

        $rows = DB::table('messages as m')->join('users as s', 's.id', '=', 'm.sender_id')->where('m.client_id', $cid)
            ->when($request->query('after'), fn ($q, $after) => $q->where('m.id', '>', (int) $after))
            ->orderByDesc('m.id')->limit(200)->get(['m.id', 'm.body', 'm.created_at', 'm.read_at', 'm.sender_id', 's.name as sender_name', 's.role as sender_role'])->reverse()->values();
        $client = DB::table('users')->where('id', $cid)->first(['id', 'name', 'email', 'phone']);
        $orders = $u->role !== Perm::C ? DB::table('orders')->where('customer_id', $cid)->orderByDesc('id')->limit(5)->get(['id', 'order_no', 'status', 'total', 'created_at']) : [];

        return response()->json(['client' => $client, 'messages' => $rows, 'orders' => $orders]);
    }

    public function send(Request $request): JsonResponse
    {
        $u = $request->user();
        $cid = $this->clientId($request);
        if ($u->role !== Perm::C) {
            Perm::check($u, 'chat', 'add');
        }
        $body = trim($request->validate(['body' => 'required|string|max:2000'])['body']);
        $id = DB::table('messages')->insertGetId(['client_id' => $cid, 'sender_id' => $u->id, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);

        if ($u->role === Perm::C) {
            // tell staff only if nobody has replied in the last 10 minutes (avoid a bell per message)
            $recent = DB::table('messages')->where('client_id', $cid)->where('id', '<', $id)->where('created_at', '>=', now()->subMinutes(10))->exists();
            if (! $recent) {
                Notify::roles([Perm::S, Perm::M], 'chat', 'New chat message from '.$u->name, mb_strimwidth($body, 0, 100, '…'), '#/chat?client='.$cid);
            }
        } else {
            Notify::user($cid, 'chat', 'Reply from '.\App\Support\Settings::get('shop_name'), mb_strimwidth($body, 0, 100, '…'), '#/chat');
        }

        return response()->json(['id' => $id], 201);
    }
}
