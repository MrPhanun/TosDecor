<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Numbers;
use App\Support\Orders;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Delivery status board: couriers, tracking numbers and fees per province. */
class DeliveryController extends Controller
{
    private function base()
    {
        return DB::table('orders as o')->leftJoin('deliveries as d', 'd.order_id', '=', 'o.id')->leftJoin('couriers as c', 'c.id', '=', 'd.courier_id')->leftJoin('provinces as p', 'p.id', '=', 'o.province_id')
            ->leftJoin('users as s', 's.id', '=', 'o.seller_id')->where('o.channel', 'online')
            ->select('o.id as order_id', 'o.order_no', 'o.status as order_status', 'o.customer_name', 'o.customer_phone', 'o.shipping_address', 'o.delivery_fee', 'o.total', 'o.payment_method', 'o.payment_status', 'o.created_at',
                'd.id', 'd.delivery_no', 'd.courier_id', 'd.tracking_no', 'd.status', 'd.shipped_at', 'd.delivered_at', 'd.note', 'c.name as courier_name', 'p.name as province_name', 's.name as seller_name');
    }

    public function board(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'deliveries', 'view');
        $rows = $this->base()->where(fn ($w) => $w->whereIn('o.status', ['accepted', 'packed', 'shipped'])
            ->orWhere(fn ($x) => $x->where('o.status', 'delivered')->where('o.delivered_at', '>=', now()->subDays(3)))
            ->orWhereIn('d.status', ['failed', 'returned']))->orderBy('o.id')->limit(300)->get();

        $col = fn ($r) => match (true) {
            in_array($r->status, ['failed', 'returned'], true) => 'problem',
            $r->order_status === 'accepted' => 'to_pack',
            $r->order_status === 'packed' => 'ready',
            $r->order_status === 'shipped' => 'in_transit',
            default => 'delivered',
        };

        return response()->json([
            'columns' => collect(['to_pack', 'ready', 'in_transit', 'delivered', 'problem'])->mapWithKeys(fn ($c) => [$c => $rows->filter(fn ($r) => $col($r) === $c)->values()]),
            'couriers' => DB::table('couriers')->where('active', 1)->orderBy('name')->get(['id', 'name', 'company']),
        ]);
    }

    public function index(Request $request)
    {
        $export = $request->query('export') === 'csv';
        Perm::check($request->user(), 'deliveries', $export ? 'export' : 'view');
        $q = $this->base()->whereNotNull('d.id')->orderByDesc('d.id');
        foreach (['status' => 'd.status', 'courier_id' => 'd.courier_id', 'province_id' => 'o.province_id'] as $param => $c) {
            if ($v = $request->query($param)) {
                $q->where($c, $v);
            }
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('o.order_no', 'like', $like)->orWhere('d.tracking_no', 'like', $like)->orWhere('o.customer_name', 'like', $like));
        }
        if ($export) {
            return Csv::download('deliveries-'.now()->format('Ymd').'.csv', ['Delivery', 'Order', 'Customer', 'Province', 'Courier', 'Tracking', 'Status', 'Fee', 'Shipped', 'Delivered'],
                $q->limit(10000)->get()->map(fn ($r) => [$r->delivery_no, $r->order_no, $r->customer_name, $r->province_name, $r->courier_name, $r->tracking_no, $r->status, $r->delivery_fee, $r->shipped_at, $r->delivered_at]));
        }

        return $q->paginate(15);
    }

    /** set courier / tracking / status for an order's delivery; moving the status also moves the order */
    public function update(Request $request, int $orderId): JsonResponse
    {
        Perm::check($request->user(), 'deliveries', 'edit');
        $d = $request->validate(['courier_id' => 'nullable|exists:couriers,id', 'tracking_no' => 'nullable|string|max:60', 'status' => 'required|in:pending,picked_up,in_transit,delivered,failed,returned', 'note' => 'nullable|string|max:255']);

        DB::transaction(function () use ($orderId, $d, $request) {
            $order = DB::table('orders')->where('channel', 'online')->lockForUpdate()->find($orderId) ?? abort(404);
            abort_if(in_array($order->status, ['pending', 'cancelled', 'returned'], true), 422, 'Accept the order before arranging delivery.');
            $delivery = DB::table('deliveries')->where('order_id', $orderId)->first();
            if (! $delivery) {
                DB::table('deliveries')->insert(['delivery_no' => Numbers::next('DN'), 'order_id' => $orderId, 'fee' => $order->delivery_fee, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('deliveries')->where('order_id', $orderId)->update(['courier_id' => $d['courier_id'] ?? null, 'tracking_no' => $d['tracking_no'] ?? null, 'note' => $d['note'] ?? null, 'updated_at' => now()]);

            $moving = in_array($d['status'], ['picked_up', 'in_transit'], true);
            if ($moving && in_array($order->status, ['accepted', 'packed'], true)) {
                if ($order->status === 'accepted') {
                    Orders::advance($order, 'packed', $request->user());
                    $order = DB::table('orders')->find($orderId);
                }
                Orders::advance($order, 'shipped', $request->user(), $d);
            } elseif ($d['status'] === 'delivered' && $order->status !== 'delivered') {
                abort_unless($order->status === 'shipped', 422, 'Ship the order before marking it delivered.');
                Orders::advance($order, 'delivered', $request->user());
            }
            DB::table('deliveries')->where('order_id', $orderId)->update(['status' => $d['status'], 'updated_at' => now()]);
            if (in_array($d['status'], ['failed', 'returned'], true)) {
                Orders::notifyCustomer($order, 'Delivery problem: '.$order->order_no, $d['note'] ?? 'Our courier could not deliver your order. We will contact you.');
            }
        });
        Audit::log($request->user(), 'updated', 'deliveries', $orderId, null, $d);

        return response()->json(['ok' => true]);
    }
}
