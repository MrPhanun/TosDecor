<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Notify;
use App\Support\Orders;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Staff order screens. Managers (order-control) see every order, assign them to Sellers and cancel;
 * Sellers see orders assigned to them plus new unassigned online orders they can accept.
 */
class OrderController extends Controller
{
    private function visible(Request $request)
    {
        $u = $request->user();
        $q = DB::table('orders as o')->leftJoin('users as s', 's.id', '=', 'o.seller_id')->leftJoin('provinces as p', 'p.id', '=', 'o.province_id')
            ->select('o.*', 's.name as seller_name', 'p.name as province_name', DB::raw('(select sum(quantity) from order_items i where i.order_id = o.id) as item_count'));
        if (! Perm::can($u, 'order-control', 'view')) {
            $q->where(fn ($w) => $w->where('o.seller_id', $u->id)->orWhere(fn ($x) => $x->whereNull('o.seller_id')->where('o.channel', 'online')->where('o.status', 'pending')));
        }

        return $q;
    }

    private function find(Request $request, int $id): object
    {
        return $this->visible($request)->where('o.id', $id)->first() ?? abort(404);
    }

    public function index(Request $request)
    {
        $export = $request->query('export') === 'csv';
        Perm::check($request->user(), 'orders', $export ? 'export' : 'view');
        $q = $this->visible($request);
        foreach (['status' => 'o.status', 'channel' => 'o.channel', 'payment_status' => 'o.payment_status', 'seller_id' => 'o.seller_id', 'payment_method' => 'o.payment_method'] as $param => $col) {
            if (($v = $request->query($param)) !== null && $v !== '') {
                $q->where($col, $v);
            }
        }
        if ($request->query('mine')) {
            $q->where('o.seller_id', $request->user()->id);
        }
        if ($from = $request->query('from')) {
            $q->whereDate('o.created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $q->whereDate('o.created_at', '<=', $to);
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('o.order_no', 'like', $like)->orWhere('o.customer_name', 'like', $like)->orWhere('o.customer_phone', 'like', $like));
        }
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        in_array($request->query('sort'), ['total', 'created_at', 'order_no', 'status'], true) ? $q->orderBy('o.'.$request->query('sort'), $dir) : $q->orderByDesc('o.id');

        if ($export) {
            $rows = $q->limit(10000)->get();
            Audit::log($request->user(), 'exported', 'orders', null, null, null, $rows->count().' rows');

            return Csv::download('orders-'.now()->format('Ymd').'.csv', ['Order', 'Date', 'Channel', 'Customer', 'Phone', 'Province', 'Seller', 'Status', 'Payment', 'Method', 'Subtotal', 'Discounts', 'Delivery', 'Tax', 'Total'],
                $rows->map(fn ($o) => [$o->order_no, $o->created_at, $o->channel, $o->customer_name, $o->customer_phone, $o->province_name, $o->seller_name, $o->status, $o->payment_status, $o->payment_method,
                    $o->subtotal, $o->promo_discount + $o->coupon_discount + $o->manual_discount + $o->points_discount, $o->delivery_fee, $o->tax_amount, $o->total]));
        }

        return $q->paginate(min(100, max(1, (int) $request->query('per_page', 15))));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'orders', 'view');
        $this->find($request, $id);
        $d = Orders::detail($id);
        $d['can'] = [
            'assign' => Perm::can($request->user(), 'order-control', 'edit'),
            'cancel' => Perm::can($request->user(), 'order-control', 'edit') && ! in_array($d['order']->status, ['cancelled', 'returned', 'shipped', 'delivered', 'completed'], true),
            'process' => Perm::can($request->user(), 'orders', 'edit'),
        ];
        $d['next'] = $d['order']->channel === 'online' ? (Orders::FLOW[$d['order']->status] ?? null) : null;
        if ($d['can']['assign']) {
            $d['sellers'] = DB::table('users')->where('role', Perm::S)->where('status', 'active')->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);
        }

        return response()->json($d);
    }

    public function assign(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'order-control', 'edit');
        $sellerId = $request->validate(['seller_id' => ['required', fn ($a, $v, $fail) => DB::table('users')->where('id', $v)->where('role', Perm::S)->where('status', 'active')->exists() ?: $fail('Choose an active seller.')]])['seller_id'];
        $order = $this->find($request, $id);
        DB::table('orders')->where('id', $id)->update(['seller_id' => $sellerId, 'updated_at' => now()]);
        Audit::log($request->user(), 'assigned', 'orders', $id, ['seller_id' => $order->seller_id], ['seller_id' => $sellerId]);
        Notify::user((int) $sellerId, 'order', 'Order assigned to you: '.$order->order_no, $order->customer_name.' — $'.number_format($order->total, 2), '#/orders?open='.$id);

        return response()->json(['ok' => true]);
    }

    public function advance(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'orders', 'edit');
        $data = $request->validate(['status' => 'required|in:accepted,packed,shipped,delivered', 'courier_id' => 'nullable|exists:couriers,id', 'tracking_no' => 'nullable|string|max:60']);
        $this->find($request, $id);
        DB::transaction(function () use ($id, $data, $request) {
            $order = DB::table('orders')->lockForUpdate()->find($id);
            abort_if($order->channel !== 'online', 422, 'Walk-in sales are already complete.');
            abort_if($data['status'] === 'accepted' && $order->payment_method !== 'cod' && $order->payment_status !== 'paid', 422, 'Confirm the customer\'s payment before accepting this order.');
            Orders::advance($order, $data['status'], $request->user(), $data);
        });
        Audit::log($request->user(), $data['status'], 'orders', $id, null, ['status' => $data['status']] + array_filter($data));

        return response()->json(['ok' => true]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'order-control', 'edit');
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];
        $this->find($request, $id);
        DB::transaction(fn () => Orders::cancel(DB::table('orders')->lockForUpdate()->find($id), $reason, $request->user()));
        DB::table('returns')->where('order_id', $id)->where('kind', 'cancel')->where('status', 'requested')->update(['status' => 'received', 'staff_note' => 'Cancellation approved', 'handled_by' => $request->user()->id, 'updated_at' => now()]);
        Audit::log($request->user(), 'cancelled', 'orders', $id, null, null, $reason);

        return response()->json(['ok' => true]);
    }

    /** staff checks the bank / Bakong app and confirms (or rejects) a customer's online payment */
    public function confirmPayment(Request $request, int $id, int $paymentId): JsonResponse
    {
        Perm::check($request->user(), 'orders', 'edit');
        $ok = $request->validate(['confirm' => 'required|boolean', 'reference' => 'nullable|string|max:80'])['confirm'];
        $order = $this->find($request, $id);
        $p = DB::table('payments')->where('id', $paymentId)->where('order_id', $id)->where('status', 'pending')->first() ?? abort(404, 'This payment is not waiting for confirmation.');
        DB::transaction(function () use ($p, $ok, $request, $id) {
            DB::table('payments')->where('id', $p->id)->update(['status' => $ok ? 'paid' : 'failed', 'paid_at' => $ok ? now() : null, 'received_by' => $request->user()->id,
                'reference' => $request->input('reference') ?: $p->reference, 'updated_at' => now()]);
            Orders::syncPaymentStatus($id);
        });
        Audit::log($request->user(), $ok ? 'payment_confirmed' : 'payment_rejected', 'payments', $p->id, null, ['order_id' => $id, 'amount' => $p->amount]);
        Orders::notifyCustomer($order, $ok ? 'Payment received for '.$order->order_no : 'Payment for '.$order->order_no.' not found', $ok ? 'Thank you! We are preparing your order.' : 'Please check your payment or contact us in the chat.');

        return response()->json(['ok' => true]);
    }

    /** payment collected at the counter for an online order (e.g. pick-up) */
    public function addPayment(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'orders', 'edit');
        $d = $request->validate(['method' => 'required|in:cash,khqr,aba,wing', 'amount' => 'required|numeric|min:0.01', 'reference' => 'nullable|string|max:80']);
        $order = $this->find($request, $id);
        $due = (float) $order->total - (float) DB::table('payments')->where('order_id', $id)->where('status', 'paid')->where('kind', 'payment')->sum('amount');
        abort_if($d['amount'] > $due + 0.004, 422, 'Only $'.number_format(max(0, $due), 2).' is still due.');
        DB::transaction(function () use ($id, $d, $request) {
            DB::table('payments')->where('order_id', $id)->where('status', 'pending')->where('kind', 'payment')->update(['status' => 'failed', 'updated_at' => now()]);
            Orders::addPayment($id, $d['method'], (float) $d['amount'], 'paid', $request->user(), $d['reference'] ?? null);
        });
        Audit::log($request->user(), 'payment_added', 'orders', $id, null, $d);

        return response()->json(['ok' => true]);
    }
}
