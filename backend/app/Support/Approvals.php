<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Approval center. Sellers' new products, price changes, discounts, refunds and stock adjustments wait here
 * until a Manager approves or rejects them (with a reason). Requests made by someone who may approve are applied at once.
 */
class Approvals
{
    public const TYPES = ['product', 'price_change', 'discount', 'refund', 'stock_adjustment'];

    public static function request(string $type, int $refId, string $summary, array $payload, ?User $by): object
    {
        // one open price / discount / product request per thing: a newer one replaces the older
        if (in_array($type, ['product', 'price_change', 'discount'], true)) {
            DB::table('approvals')->where('type', $type)->where('ref_id', $refId)->where('status', 'pending')
                ->update(['status' => 'rejected', 'decision_reason' => 'Replaced by a newer request', 'decided_at' => now(), 'updated_at' => now()]);
        }

        $id = DB::table('approvals')->insertGetId([
            'type' => $type, 'ref_id' => $refId, 'summary' => mb_strimwidth($summary, 0, 250, '…'), 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'status' => 'pending', 'requested_by' => $by?->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $approval = DB::table('approvals')->find($id);

        if (Perm::can($by, 'approvals', 'edit')) {
            self::decide($approval, true, 'Approved automatically (requested by a manager)', $by);

            return DB::table('approvals')->find($id);
        }
        DB::afterCommit(fn () => Notify::roles([Perm::M], 'approval', 'Approval needed: '.str_replace('_', ' ', $type), $summary, '#/approvals'));

        return $approval;
    }

    public static function decide(object $a, bool $approve, ?string $reason, User $by): void
    {
        abort_if($a->status !== 'pending', 422, 'This request was already decided.');
        abort_if(! $approve && ! trim((string) $reason), 422, 'Please give a reason for rejecting.');
        $p = json_decode($a->payload ?? '{}', true) ?: [];

        match ($a->type) {
            'product' => DB::table('products')->where('id', $a->ref_id)->update(['status' => $approve ? 'active' : 'rejected', 'updated_at' => now()]),
            'price_change' => $approve ? DB::table('product_variants')->where('id', $a->ref_id)->update(['price' => $p['price'], 'updated_at' => now()]) : null,
            'discount' => $approve ? DB::table('product_variants')->where('id', $a->ref_id)->update(['sale_price' => $p['sale_price'], 'updated_at' => now()]) : null,
            'stock_adjustment' => self::adjustment($a, $approve, $by),
            'refund' => self::refund($a, $p, $approve, $reason, $by),
        };

        DB::table('approvals')->where('id', $a->id)->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decision_reason' => $reason, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log($by, $approve ? 'approved' : 'rejected', 'approvals', $a->id, null, null, $a->summary.($reason ? " — {$reason}" : ''));

        if ($a->requested_by && $a->requested_by !== $by->id) {
            Notify::user($a->requested_by, 'approval', 'Request '.($approve ? 'approved' : 'rejected'), $a->summary.($reason ? "\nReason: {$reason}" : ''), '#/approvals');
        }
    }

    private static function adjustment(object $a, bool $approve, User $by): void
    {
        $adj = DB::table('stock_adjustments')->find($a->ref_id);
        abort_unless($adj && $adj->status === 'pending', 422, 'This stock adjustment is no longer pending.');
        if ($approve && $adj->quantity_change !== 0) {
            Stock::move($adj->variant_id, $adj->quantity_change, 'adjust', 'adjustment', $adj->id, ucfirst($adj->reason).($adj->note ? ': '.$adj->note : ''), $by, true);
        }
        DB::table('stock_adjustments')->where('id', $adj->id)->update(['status' => $approve ? 'approved' : 'rejected', 'approved_by' => $by->id, 'updated_at' => now()]);
    }

    private static function refund(object $a, array $p, bool $approve, ?string $reason, User $by): void
    {
        $order = DB::table('orders')->find($p['order_id'] ?? 0);
        abort_unless($order, 422, 'The order for this refund no longer exists.');
        $return = isset($p['return_id']) ? DB::table('returns')->find($p['return_id']) : null;

        if (! $approve) {
            if ($return) {
                DB::table('returns')->where('id', $return->id)->update(['status' => 'rejected', 'staff_note' => $reason, 'updated_at' => now()]);
                Orders::notifyCustomer($order, 'Refund for '.$order->order_no.' rejected', $reason);
            }

            return;
        }

        $method = in_array($p['method'] ?? '', ['cash', 'khqr', 'aba', 'wing', 'cod'], true) ? $p['method'] : 'cash';
        Orders::addPayment($order->id, $method === 'cod' ? 'cash' : $method, (float) $p['amount'], 'paid', $by, $return ? $return->return_no : 'Cancellation', 'refund');
        if ($return) {
            DB::table('returns')->where('id', $return->id)->update(['status' => 'refunded', 'refund_amount' => $p['amount'], 'handled_by' => $by->id, 'updated_at' => now()]);
            // points that were earned on refunded goods are taken back
            if ($order->customer_id && $order->points_earned > 0 && (float) $order->total > 0) {
                $back = (int) floor($order->points_earned * min(1, (float) $p['amount'] / (float) $order->total));
                if ($back > 0) {
                    DB::table('loyalty_points')->insert(['user_id' => $order->customer_id, 'points' => -$back, 'reason' => 'adjust', 'order_id' => $order->id, 'note' => 'Refund '.$return->return_no, 'created_at' => now()]);
                }
            }
            $left = DB::table('order_items')->where('order_id', $order->id)->selectRaw('sum(quantity - returned_qty) as n')->value('n');
            if ((int) $left === 0) {
                DB::table('orders')->where('id', $order->id)->update(['status' => 'returned', 'updated_at' => now()]);
            }
        }
        Orders::notifyCustomer($order, 'Refund approved for '.$order->order_no, '$'.number_format($p['amount'], 2).' will be returned by '.strtoupper($method).'.');
    }
}
