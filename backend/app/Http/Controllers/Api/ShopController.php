<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Catalog;
use App\Support\Khqr;
use App\Support\Notify;
use App\Support\Numbers;
use App\Support\Orders;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Client side of the shop: cart, wishlist, checkout, my orders, cancellations, returns, reviews, loyalty points. */
class ShopController extends Controller
{
    /* ---------------- cart ---------------- */
    private function lines(int $userId): array
    {
        return DB::table('cart_items')->where('user_id', $userId)->orderBy('id')->get(['variant_id', 'quantity'])->map(fn ($c) => [$c->variant_id, $c->quantity])->all();
    }

    private function quoteFor(Request $request, array $extra = []): array
    {
        $u = $request->user();
        $province = null;
        if ($addr = $extra['address_id'] ?? $request->query('address_id')) {
            $province = DB::table('addresses')->where('id', $addr)->where('user_id', $u->id)->value('province_id');
        }

        return Pricing::quote($this->lines($u->id), [
            'coupon' => $extra['coupon'] ?? $request->query('coupon'), 'points' => $extra['points'] ?? $request->query('points'),
            'user_id' => $u->id, 'province_id' => $province, 'gift_wrap' => filter_var($extra['gift_wrap'] ?? $request->query('gift_wrap'), FILTER_VALIDATE_BOOLEAN),
        ]);
    }

    public function cart(Request $request): JsonResponse
    {
        return response()->json($this->quoteFor($request));
    }

    public function addToCart(Request $request): JsonResponse
    {
        $data = $request->validate(['variant_id' => 'required|exists:product_variants,id', 'quantity' => 'required|integer|min:1|max:999']);
        $v = Pricing::variants([$data['variant_id']])->first();
        abort_unless($v->active && $v->product_status === 'active' && ! $v->product_deleted, 422, 'This item is not for sale.');
        $have = (int) DB::table('cart_items')->where('user_id', $request->user()->id)->where('variant_id', $v->id)->value('quantity');
        $qty = min($have + $data['quantity'], max(0, (int) $v->stock));
        abort_if($qty < 1, 422, 'Sorry, this item is out of stock.');
        DB::table('cart_items')->updateOrInsert(['user_id' => $request->user()->id, 'variant_id' => $v->id], ['quantity' => $qty, 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['quantity' => $qty, 'limited' => $qty < $have + $data['quantity'], 'count' => $this->count($request)]);
    }

    public function updateCart(Request $request, int $variantId): JsonResponse
    {
        $qty = $request->validate(['quantity' => 'required|integer|min:0|max:999'])['quantity'];
        $q = DB::table('cart_items')->where('user_id', $request->user()->id)->where('variant_id', $variantId);
        $qty === 0 ? $q->delete() : $q->update(['quantity' => min($qty, max(1, (int) DB::table('product_variants')->where('id', $variantId)->value('stock'))), 'updated_at' => now()]);

        return response()->json($this->quoteFor($request));
    }

    /** guest cart kept in the browser is merged after sign-in */
    public function mergeCart(Request $request): JsonResponse
    {
        $items = $request->validate(['items' => 'array|max:100', 'items.*.variant_id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1|max:999'])['items'] ?? [];
        $stock = DB::table('product_variants')->whereIn('id', array_column($items, 'variant_id') ?: [0])->where('active', 1)->pluck('stock', 'id');
        foreach ($items as $i) {
            if (($s = (int) ($stock[$i['variant_id']] ?? 0)) > 0) {
                $have = (int) DB::table('cart_items')->where('user_id', $request->user()->id)->where('variant_id', $i['variant_id'])->value('quantity');
                DB::table('cart_items')->updateOrInsert(['user_id' => $request->user()->id, 'variant_id' => $i['variant_id']], ['quantity' => min($s, max($have, $i['quantity'])), 'updated_at' => now(), 'created_at' => now()]);
            }
        }

        return response()->json(['count' => $this->count($request)]);
    }

    private function count(Request $request): int
    {
        return (int) DB::table('cart_items')->where('user_id', $request->user()->id)->sum('quantity');
    }

    /* ---------------- wishlist ---------------- */
    public function wishlist(Request $request): JsonResponse
    {
        $ids = DB::table('wishlists')->where('user_id', $request->user()->id)->orderByDesc('id')->pluck('product_id');

        return response()->json(['ids' => $ids, 'items' => Catalog::cards(Catalog::query()->whereIn('p.id', $ids->all() ?: [0])->get())]);
    }

    public function toggleWishlist(Request $request, int $productId): JsonResponse
    {
        abort_unless(DB::table('products')->where('id', $productId)->exists(), 404);
        $q = DB::table('wishlists')->where('user_id', $request->user()->id)->where('product_id', $productId);
        $saved = ! $q->exists();
        $saved ? DB::table('wishlists')->insert(['user_id' => $request->user()->id, 'product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]) : $q->delete();

        return response()->json(['saved' => $saved]);
    }

    /* ---------------- checkout ---------------- */
    public function checkout(Request $request): JsonResponse
    {
        $u = $request->user();
        abort_unless($u->email_verified_at || $u->phone_verified_at, 422, 'Please verify your email or phone number before placing an order.');
        $data = $request->validate([
            'address_id' => ['required', 'integer', fn ($a, $v, $fail) => DB::table('addresses')->where('id', $v)->where('user_id', $u->id)->exists() ?: $fail('Choose one of your delivery addresses.')],
            'payment_method' => ['required', fn ($a, $v, $fail) => DB::table('payment_methods')->where('code', $v)->where('active', 1)->where('is_online', 1)->exists() || ($v === 'cod' && DB::table('payment_methods')->where('code', 'cod')->where('active', 1)->exists()) ?: $fail('This payment method is not available.')],
            'coupon' => 'nullable|string|max:30', 'points' => 'nullable|integer|min:0', 'gift_wrap' => 'nullable|boolean',
            'greeting_card' => 'nullable|in:none,km,en', 'greeting_message' => 'nullable|string|max:300', 'note' => 'nullable|string|max:255',
        ]);

        $order = DB::transaction(function () use ($request, $u, $data) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();          // one checkout at a time per customer (points, cart)
            $quote = $this->quoteFor($request, $data);
            abort_if(! empty($data['coupon']) && $quote['coupon_error'], 422, (string) $quote['coupon_error']);
            abort_if(! empty($data['points']) && $quote['points_error'], 422, (string) $quote['points_error']);
            $addr = DB::table('addresses as a')->join('provinces as p', 'p.id', '=', 'a.province_id')->where('a.id', $data['address_id'])->first(['a.*', 'p.name as province_name']);

            $order = Orders::create($quote, [
                'channel' => 'online', 'customer_id' => $u->id, 'customer_name' => $addr->recipient, 'customer_phone' => $addr->phone, 'province_id' => $addr->province_id,
                'shipping_address' => "{$addr->address_line}, {$addr->province_name}", 'payment_method' => $data['payment_method'],
                'gift_wrap' => ! empty($data['gift_wrap']), 'greeting_card' => $data['greeting_card'] ?? 'none', 'greeting_message' => $data['greeting_message'] ?? null, 'note' => $data['note'] ?? null,
            ], $u);
            if ($data['payment_method'] !== 'cod' && $order->total > 0) {
                Orders::addPayment($order->id, $data['payment_method'], (float) $order->total, 'pending', null);
            }
            DB::table('cart_items')->where('user_id', $u->id)->delete();

            return $order;
        });

        Audit::log($u, 'created', 'orders', $order->id, null, ['order_no' => $order->order_no, 'total' => $order->total]);
        Notify::roles([Perm::M, Perm::S], 'order', 'New online order '.$order->order_no, $u->name.' — $'.number_format($order->total, 2), '#/orders?open='.$order->id);
        Notify::shop("🛒 New order {$order->order_no} — {$u->name} — \${$order->total} ({$order->payment_method})");
        Notify::user($u->id, 'order', 'Thank you! Order '.$order->order_no.' received', 'We will let you know when it is accepted.', '#/my-orders?open='.$order->id);

        return response()->json(['order' => $order, 'payment' => $this->paymentInfo($order)], 201);
    }

    /** what the client needs to pay: KHQR string, or the ABA / Wing reference */
    private function paymentInfo(object $order): array
    {
        return match ($order->payment_method) {
            'khqr' => ['type' => 'khqr', 'qr' => Khqr::payload((float) $order->total, $order->order_no), 'amount' => (float) $order->total, 'amount_khr' => (int) round($order->total * Settings::num('exchange_rate'), -2), 'account' => Settings::get('khqr_account_id')],
            'aba', 'wing' => ['type' => $order->payment_method, 'amount' => (float) $order->total, 'reference' => $order->order_no, 'merchant' => Settings::get($order->payment_method.'_merchant_id') ?: Settings::get('shop_name'),
                'connected' => (bool) Settings::get($order->payment_method.'_api_key')],
            default => ['type' => 'cod', 'amount' => (float) $order->total],
        };
    }

    private function ownOrder(Request $request, int $id): object
    {
        return DB::table('orders')->where('id', $id)->where('customer_id', $request->user()->id)->first() ?? abort(404);
    }

    public function paymentFor(Request $request, int $id): JsonResponse
    {
        return response()->json($this->paymentInfo($this->ownOrder($request, $id)));
    }

    /** "I have paid" – adds the transaction reference so staff can confirm it */
    public function markPaid(Request $request, int $id): JsonResponse
    {
        $order = $this->ownOrder($request, $id);
        $ref = $request->validate(['reference' => 'nullable|string|max:80'])['reference'] ?? null;
        $updated = DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->where('kind', 'payment')->update(['reference' => $ref ?: 'Customer confirmed payment', 'updated_at' => now()]);
        abort_unless($updated, 422, 'There is no payment waiting for this order.');
        Notify::roles([Perm::M, Perm::S], 'payment', 'Payment to confirm: '.$order->order_no, strtoupper($order->payment_method).' — $'.number_format($order->total, 2).($ref ? " — ref {$ref}" : ''), '#/orders?open='.$order->id);

        return response()->json(['ok' => true]);
    }

    /* ---------------- my orders ---------------- */
    public function orders(Request $request)
    {
        $q = DB::table('orders as o')->where('o.customer_id', $request->user()->id)->orderByDesc('o.id')
            ->select('o.id', 'o.order_no', 'o.channel', 'o.status', 'o.payment_status', 'o.payment_method', 'o.total', 'o.created_at',
                DB::raw('(select sum(quantity) from order_items i where i.order_id = o.id) as item_count'),
                DB::raw('(select p.images from order_items i join products p on p.id = i.product_id where i.order_id = o.id order by i.id limit 1) as images'));
        if ($s = $request->query('status')) {
            $q->where('o.status', $s);
        }
        $page = $q->paginate(10);
        $page->setCollection($page->getCollection()->map(function ($o) {
            $o->image = (json_decode($o->images ?? '[]', true) ?: [null])[0];
            unset($o->images);

            return $o;
        }));

        return $page;
    }

    public function order(Request $request, int $id): JsonResponse
    {
        $this->ownOrder($request, $id);
        $d = Orders::detail($id);
        $d['reviewed'] = DB::table('reviews')->where('user_id', $request->user()->id)->pluck('product_id');
        $d['payment_info'] = $d['order']->payment_status !== 'paid' && ! in_array($d['order']->status, ['cancelled', 'returned'], true) ? $this->paymentInfo($d['order']) : null;

        return response()->json($d);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $order = $this->ownOrder($request, $id);
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];

        if ($order->status === 'pending') {
            DB::transaction(fn () => Orders::cancel(DB::table('orders')->lockForUpdate()->find($id), 'Customer: '.$reason, $request->user()));
            Audit::log($request->user(), 'cancelled', 'orders', $id, null, null, $reason);

            return response()->json(['cancelled' => true, 'message' => 'Your order has been cancelled.']);
        }
        abort_unless(in_array($order->status, ['accepted', 'packed'], true), 422, 'This order can no longer be cancelled. You can request a return after delivery.');
        abort_if(DB::table('returns')->where('order_id', $id)->where('kind', 'cancel')->whereIn('status', ['requested'])->exists(), 422, 'A cancellation request is already waiting.');
        $no = Numbers::next('RET');
        DB::table('returns')->insert(['return_no' => $no, 'kind' => 'cancel', 'order_id' => $id, 'customer_id' => $request->user()->id, 'reason' => $reason, 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
        Notify::roles([Perm::M, Perm::S], 'return', 'Cancellation request '.$order->order_no, $reason, '#/returns');

        return response()->json(['cancelled' => false, 'message' => 'Your cancellation request has been sent to the shop.']);
    }

    public function requestReturn(Request $request, int $id): JsonResponse
    {
        $order = $this->ownOrder($request, $id);
        abort_unless(in_array($order->status, ['delivered', 'completed'], true), 422, 'You can request a return after the order is delivered.');
        $data = $request->validate([
            'order_item_id' => ['required', fn ($a, $v, $fail) => DB::table('order_items')->where('id', $v)->where('order_id', $id)->exists() ?: $fail('Choose an item from this order.')],
            'quantity' => 'required|integer|min:1', 'reason' => 'required|string|max:255', 'photo' => 'nullable|string|max:255',
        ]);
        $item = DB::table('order_items')->find($data['order_item_id']);
        $open = (int) DB::table('returns')->where('order_item_id', $item->id)->whereIn('status', ['requested', 'received', 'refund_requested'])->sum('quantity');
        abort_if($data['quantity'] > $item->quantity - $item->returned_qty - $open, 422, 'You cannot return more than you bought.');

        $no = Numbers::next('RET');
        DB::table('returns')->insert(['return_no' => $no, 'kind' => 'return', 'order_id' => $id, 'order_item_id' => $item->id, 'customer_id' => $request->user()->id,
            'quantity' => $data['quantity'], 'reason' => $data['reason'], 'photo' => $data['photo'] ?? null, 'status' => 'requested', 'created_at' => now(), 'updated_at' => now()]);
        Notify::roles([Perm::M, Perm::S], 'return', 'Return request '.$order->order_no, "{$item->product_name} × {$data['quantity']} — {$data['reason']}", '#/returns');

        return response()->json(['return_no' => $no], 201);
    }

    public function reorder(Request $request, int $id): JsonResponse
    {
        $this->ownOrder($request, $id);
        $added = 0;
        foreach (DB::table('order_items')->where('order_id', $id)->whereNotNull('variant_id')->get() as $i) {
            $v = Pricing::variants([$i->variant_id])->first();
            if (! $v || ! $v->active || $v->product_status !== 'active' || $v->product_deleted || $v->stock < 1) {
                continue;
            }
            $have = (int) DB::table('cart_items')->where('user_id', $request->user()->id)->where('variant_id', $v->id)->value('quantity');
            DB::table('cart_items')->updateOrInsert(['user_id' => $request->user()->id, 'variant_id' => $v->id], ['quantity' => min($v->stock, $have + $i->quantity), 'updated_at' => now(), 'created_at' => now()]);
            $added++;
        }
        abort_if(! $added, 422, 'None of these items are available right now.');

        return response()->json(['added' => $added, 'count' => $this->count($request)]);
    }

    public function returns(Request $request)
    {
        return DB::table('returns as r')->join('orders as o', 'o.id', '=', 'r.order_id')->leftJoin('order_items as i', 'i.id', '=', 'r.order_item_id')
            ->where('r.customer_id', $request->user()->id)->orderByDesc('r.id')->select('r.*', 'o.order_no', 'i.product_name', 'i.variant_name')->paginate(10);
    }

    /* ---------------- reviews ---------------- */
    public function review(Request $request): JsonResponse
    {
        $u = $request->user();
        $data = $request->validate(['product_id' => 'required|exists:products,id', 'rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:2000', 'photo' => 'nullable|string|max:255']);
        $orderId = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->where('o.customer_id', $u->id)->where('i.product_id', $data['product_id'])
            ->whereIn('o.status', ['delivered', 'completed'])->orderByDesc('o.id')->value('o.id');
        abort_unless($orderId, 422, 'Only customers who received this product can review it.');
        DB::table('reviews')->updateOrInsert(['product_id' => $data['product_id'], 'user_id' => $u->id],
            ['order_id' => $orderId, 'rating' => $data['rating'], 'comment' => $data['comment'] ?? null, 'photo' => $data['photo'] ?? null, 'status' => 'visible', 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true], 201);
    }

    /* ---------------- loyalty ---------------- */
    public function loyalty(Request $request): JsonResponse
    {
        $balance = (int) DB::table('loyalty_points')->where('user_id', $request->user()->id)->sum('points');

        return response()->json([
            'balance' => $balance, 'value' => round($balance * Settings::num('point_value'), 2), 'points_per_dollar' => Settings::num('points_per_dollar'),
            'point_value' => Settings::num('point_value'), 'min_redeem' => (int) Settings::get('min_redeem_points'),
            'earned' => (int) DB::table('loyalty_points')->where('user_id', $request->user()->id)->where('points', '>', 0)->sum('points'),
        ]);
    }
}
