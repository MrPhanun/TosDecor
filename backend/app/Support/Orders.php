<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Order life cycle. Every method expects to run inside DB::transaction() so stock, payments and points always match. */
class Orders
{
    /** next allowed status for the seller's process buttons */
    public const FLOW = ['pending' => 'accepted', 'accepted' => 'packed', 'packed' => 'shipped', 'shipped' => 'delivered'];

    public const LABEL = ['accepted' => 'accepted', 'packed' => 'packed', 'shipped' => 'on its way', 'delivered' => 'delivered', 'cancelled' => 'cancelled'];

    /**
     * Turn a Pricing::quote() into an order with items, stock movements and an invoice.
     * $meta: channel, customer_id, customer_name, customer_phone, province_id, shipping_address, seller_id, payment_method, gift_wrap, greeting_card, greeting_message, note, status
     */
    public static function create(array $quote, array $meta, ?User $actor): object
    {
        abort_if(! $quote['items'], 422, 'The cart is empty.');
        foreach ($quote['items'] as $i) {
            abort_unless($i['available'], 422, "{$i['product_name']} is no longer for sale.");
        }

        $orderNo = Numbers::next('ORD');
        $id = DB::table('orders')->insertGetId([
            'order_no' => $orderNo, 'channel' => $meta['channel'], 'customer_id' => $meta['customer_id'] ?? null,
            'customer_name' => $meta['customer_name'] ?? null, 'customer_phone' => $meta['customer_phone'] ?? null,
            'province_id' => $meta['province_id'] ?? null, 'shipping_address' => $meta['shipping_address'] ?? null, 'seller_id' => $meta['seller_id'] ?? null,
            'status' => $meta['status'] ?? 'pending', 'payment_status' => 'unpaid', 'payment_method' => $meta['payment_method'] ?? null,
            'subtotal' => $quote['subtotal'], 'promo_discount' => $quote['promo_discount'],
            'coupon_id' => $quote['coupon']['id'] ?? null, 'coupon_code' => $quote['coupon']['code'] ?? null, 'coupon_discount' => $quote['coupon_discount'],
            'manual_discount' => $quote['manual_discount'], 'points_used' => $quote['points_used'], 'points_discount' => $quote['points_discount'],
            'delivery_fee' => $quote['delivery_fee'], 'gift_wrap' => (bool) ($meta['gift_wrap'] ?? false), 'gift_wrap_fee' => $quote['gift_wrap_fee'],
            'greeting_card' => $meta['greeting_card'] ?? 'none', 'greeting_message' => $meta['greeting_message'] ?? null,
            'tax_amount' => $quote['tax_amount'], 'total' => $quote['total'], 'cost_total' => $quote['cost_total'], 'note' => $meta['note'] ?? null,
            'accepted_at' => ($meta['status'] ?? '') === 'completed' ? now() : null, 'delivered_at' => ($meta['status'] ?? '') === 'completed' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($quote['items'] as $i) {
            DB::table('order_items')->insert([
                'order_id' => $id, 'variant_id' => $i['variant_id'], 'product_id' => $i['product_id'], 'product_name' => $i['product_name'],
                'variant_name' => $i['variant_name'], 'sku' => $i['sku'], 'quantity' => $i['quantity'], 'unit_price' => $i['unit_price'],
                'list_price' => $i['list_price'], 'unit_cost' => $i['unit_cost'], 'line_total' => $i['line_total'],
            ]);
            Stock::move($i['variant_id'], -$i['quantity'], $meta['channel'] === 'pos' ? 'pos' : 'sale', 'order', $id, $orderNo, $actor);
        }

        if ($quote['coupon']) {
            DB::table('coupons')->where('id', $quote['coupon']['id'])->increment('used_count');
        }
        if ($quote['points_used'] > 0 && ! empty($meta['customer_id'])) {
            DB::table('loyalty_points')->insert(['user_id' => $meta['customer_id'], 'points' => -$quote['points_used'], 'reason' => 'redeem', 'order_id' => $id, 'note' => $orderNo, 'created_at' => now()]);
        }
        DB::table('invoices')->insert(['invoice_no' => Numbers::next('INV'), 'order_id' => $id, 'total' => $quote['total'], 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('orders')->find($id);
    }

    public static function addPayment(int $orderId, string $method, float $amount, string $status, ?User $by, ?string $reference = null, string $kind = 'payment'): int
    {
        $id = DB::table('payments')->insertGetId([
            'payment_no' => Numbers::next($kind === 'refund' ? 'RFD' : 'RCP'), 'order_id' => $orderId, 'method' => $method, 'kind' => $kind,
            'amount' => round($amount, 2), 'status' => $status, 'reference' => $reference, 'received_by' => $by?->id,
            'paid_at' => $status === 'paid' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::syncPaymentStatus($orderId);

        return $id;
    }

    public static function syncPaymentStatus(int $orderId): void
    {
        $o = DB::table('orders')->find($orderId);
        $paid = (float) DB::table('payments')->where('order_id', $orderId)->where('status', 'paid')->where('kind', 'payment')->sum('amount');
        $refunded = (float) DB::table('payments')->where('order_id', $orderId)->where('status', 'paid')->where('kind', 'refund')->sum('amount');
        $pending = DB::table('payments')->where('order_id', $orderId)->where('status', 'pending')->exists();
        $status = match (true) {
            $refunded > 0 && $refunded >= $paid - 0.004 => 'refunded',
            $paid >= (float) $o->total - 0.004 => 'paid',
            $paid > 0 => 'partial',
            $pending => 'pending',
            default => 'unpaid',
        };
        DB::table('orders')->where('id', $orderId)->update(['payment_status' => $status]);
    }

    /** seller / manager moves an online order one step forward */
    public static function advance(object $order, string $to, User $by, array $delivery = []): void
    {
        abort_unless((self::FLOW[$order->status] ?? null) === $to, 422, "An order that is {$order->status} cannot be marked {$to}.");
        $changes = ['status' => $to, "{$to}_at" => now(), 'updated_at' => now()];
        if (! $order->seller_id) {
            $changes['seller_id'] = $by->id;
        }
        DB::table('orders')->where('id', $order->id)->update($changes);

        if ($to === 'shipped') {
            $existing = DB::table('deliveries')->where('order_id', $order->id)->first();
            $data = array_filter(['courier_id' => $delivery['courier_id'] ?? null, 'tracking_no' => $delivery['tracking_no'] ?? null]) + ['status' => 'in_transit', 'shipped_at' => now(), 'updated_at' => now()];
            $existing
                ? DB::table('deliveries')->where('id', $existing->id)->update($data)
                : DB::table('deliveries')->insert($data + ['delivery_no' => Numbers::next('DN'), 'order_id' => $order->id, 'fee' => $order->delivery_fee, 'created_at' => now()]);
        }
        if ($to === 'delivered') {
            DB::table('deliveries')->where('order_id', $order->id)->update(['status' => 'delivered', 'delivered_at' => now(), 'updated_at' => now()]);
            if ($order->payment_method === 'cod') {                       // cash collected by the courier
                $due = (float) $order->total - (float) DB::table('payments')->where('order_id', $order->id)->where('status', 'paid')->where('kind', 'payment')->sum('amount');
                DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->delete();
                if ($due > 0) {
                    self::addPayment($order->id, 'cod', $due, 'paid', $by, 'Collected on delivery');
                }
            }
            self::earnPoints(DB::table('orders')->find($order->id));
        }
        self::notifyCustomer($order, 'Order '.$order->order_no.' '.(self::LABEL[$to] ?? $to), $to === 'shipped' && ! empty($delivery['tracking_no']) ? 'Tracking number: '.$delivery['tracking_no'] : null);
    }

    public static function earnPoints(object $order): void
    {
        if (! $order->customer_id || $order->points_earned > 0) {
            return;
        }
        $goods = (float) $order->total - (float) $order->delivery_fee;
        $points = (int) floor(max(0, $goods) * Settings::num('points_per_dollar'));
        if ($points > 0) {
            DB::table('loyalty_points')->insert(['user_id' => $order->customer_id, 'points' => $points, 'reason' => 'earn', 'order_id' => $order->id, 'note' => $order->order_no, 'created_at' => now()]);
            DB::table('orders')->where('id', $order->id)->update(['points_earned' => $points]);
        }
    }

    /** cancel: put stock back, give back redeemed points, reverse points earned; paid orders get a pending refund */
    public static function cancel(object $order, string $reason, ?User $by): void
    {
        abort_if(in_array($order->status, ['cancelled', 'returned', 'shipped', 'delivered', 'completed'], true), 422, 'This order can no longer be cancelled.');
        foreach (DB::table('order_items')->where('order_id', $order->id)->get() as $i) {
            if ($i->variant_id && $i->quantity - $i->returned_qty > 0) {
                Stock::move($i->variant_id, $i->quantity - $i->returned_qty, 'cancel', 'order', $order->id, 'Cancelled '.$order->order_no, $by);
            }
        }
        if ($order->points_used > 0 && $order->customer_id) {
            DB::table('loyalty_points')->insert(['user_id' => $order->customer_id, 'points' => $order->points_used, 'reason' => 'refund', 'order_id' => $order->id, 'note' => 'Cancelled '.$order->order_no, 'created_at' => now()]);
        }
        if ($order->coupon_id) {
            DB::table('coupons')->where('id', $order->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
        }
        DB::table('payments')->where('order_id', $order->id)->where('status', 'pending')->update(['status' => 'failed', 'updated_at' => now()]);
        DB::table('orders')->where('id', $order->id)->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now(), 'updated_at' => now()]);
        DB::table('deliveries')->where('order_id', $order->id)->delete();

        $paid = (float) DB::table('payments')->where('order_id', $order->id)->where('status', 'paid')->where('kind', 'payment')->sum('amount');
        if ($paid > 0) {
            Approvals::request('refund', $order->id, "Refund {$order->order_no} (cancelled) — $".number_format($paid, 2), ['order_id' => $order->id, 'amount' => $paid, 'method' => $order->payment_method], $by);
        }
        self::syncPaymentStatus($order->id);
        self::notifyCustomer($order, 'Order '.$order->order_no.' cancelled', $reason);
    }

    public static function notifyCustomer(object $order, string $title, ?string $body = null): void
    {
        if ($order->customer_id) {
            Notify::user($order->customer_id, 'order', $title, $body, '#/my-orders?open='.$order->id);
        }
    }

    /** full order with items, payments, invoice, delivery and timeline (for detail views and documents) */
    public static function detail(int $id): ?array
    {
        $o = DB::table('orders as o')->leftJoin('users as c', 'c.id', '=', 'o.customer_id')->leftJoin('users as s', 's.id', '=', 'o.seller_id')->leftJoin('provinces as p', 'p.id', '=', 'o.province_id')
            ->where('o.id', $id)->first(['o.*', 'c.name as customer_account', 'c.email as customer_email', 's.name as seller_name', 'p.name as province_name']);
        if (! $o) {
            return null;
        }
        $delivery = DB::table('deliveries as d')->leftJoin('couriers as c', 'c.id', '=', 'd.courier_id')->where('d.order_id', $id)->first(['d.*', 'c.name as courier_name', 'c.phone as courier_phone', 'c.tracking_url']);
        if ($delivery && $delivery->tracking_url && $delivery->tracking_no) {
            $delivery->tracking_link = str_replace('{code}', urlencode($delivery->tracking_no), $delivery->tracking_url);
        }
        $timeline = array_values(array_filter([
            ['status' => 'placed', 'at' => $o->created_at],
            ['status' => 'accepted', 'at' => $o->accepted_at],
            ['status' => 'packed', 'at' => $o->packed_at],
            ['status' => 'shipped', 'at' => $o->shipped_at],
            ['status' => 'delivered', 'at' => $o->delivered_at],
            $o->cancelled_at ? ['status' => 'cancelled', 'at' => $o->cancelled_at] : null,
        ]));

        return [
            'order' => $o,
            'items' => DB::table('order_items as i')->leftJoin('products as p', 'p.id', '=', 'i.product_id')->where('i.order_id', $id)->get(['i.*', 'p.images'])
                ->map(function ($i) {
                    $i->image = (json_decode($i->images ?? '[]', true) ?: [null])[0];
                    unset($i->images);

                    return $i;
                }),
            'payments' => DB::table('payments as p')->leftJoin('users as u', 'u.id', '=', 'p.received_by')->where('p.order_id', $id)->orderBy('p.id')->get(['p.*', 'u.name as received_by_name']),
            'invoice' => DB::table('invoices')->where('order_id', $id)->first(),
            'delivery' => $delivery,
            'returns' => DB::table('returns')->where('order_id', $id)->orderBy('id')->get(),
            'timeline' => $timeline,
        ];
    }
}
