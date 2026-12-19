<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Khqr;
use App\Support\Orders;
use App\Support\Perm;
use App\Support\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Walk-in sales at the counter: scan, discount, split payment (cash + QR), receipt. */
class PosController extends Controller
{
    public function lookup(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'pos', 'add');
        $code = trim((string) $request->query('code', ''));
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.status', 'active')->whereNull('p.deleted_at')->where('v.active', 1)
            ->where(fn ($q) => $q->where('v.barcode', $code)->orWhere('v.sku', $code))->first(['v.*', 'p.name', 'p.category_id', 'p.images']);
        abort_unless($v, 404, "No product with barcode or SKU \"{$code}\".");
        $price = Pricing::variant($v);

        return response()->json(['id' => $v->id, 'name' => $v->name, 'variant' => Pricing::variantName($v), 'sku' => $v->sku, 'stock' => $v->stock, 'price' => $price['unit'], 'list_price' => $price['list'], 'promo' => $price['promo'],
            'image' => (json_decode($v->images ?? '[]', true) ?: [null])[0]]);
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'items' => 'required|array|min:1|max:200', 'items.*.variant_id' => 'required|integer|exists:product_variants,id', 'items.*.quantity' => 'required|integer|min:1|max:10000',
            'discount_type' => 'nullable|in:amount,percent', 'discount_value' => 'nullable|numeric|min:0|max:100000', 'coupon' => 'nullable|string|max:30',
            'customer_phone' => 'nullable|string|max:30', 'customer_name' => 'nullable|string|max:120',
            'payments' => 'nullable|array|max:4', 'payments.*.method' => 'required|in:cash,khqr,aba,wing', 'payments.*.amount' => 'required|numeric|min:0|max:1000000',
            'payments.*.reference' => 'nullable|string|max:80', 'cash_given' => 'nullable|numeric|min:0|max:10000000',
        ]);
    }

    private function quote(array $d): array
    {
        $lines = array_map(fn ($i) => [(int) $i['variant_id'], (int) $i['quantity']], $d['items']);
        $base = Pricing::quote($lines, ['coupon' => $d['coupon'] ?? null]);
        $value = (float) ($d['discount_value'] ?? 0);
        if ($value <= 0) {
            return $base;
        }
        abort_if(($d['discount_type'] ?? 'amount') === 'percent' && $value > 100, 422, 'A percent discount cannot be over 100%.');
        $goods = $base['subtotal'] - $base['promo_discount'] - $base['coupon_discount'];
        $manual = ($d['discount_type'] ?? 'amount') === 'percent' ? $goods * $value / 100 : $value;

        return Pricing::quote($lines, ['coupon' => $d['coupon'] ?? null, 'manual_discount' => $manual]);
    }

    private function customer(?string $phone): ?object
    {
        $phone = $phone ? preg_replace('/[^0-9+]/', '', $phone) : null;

        return $phone ? DB::table('users')->where('role', 'client')->where('phone', $phone)->whereNull('deleted_at')->first(['id', 'name', 'phone']) : null;
    }

    /** totals while the cashier builds the sale */
    public function preview(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'pos', 'add');
        $d = $this->input($request);
        $q = $this->quote($d);
        $c = $this->customer($d['customer_phone'] ?? null);

        return response()->json($q + ['customer' => $c ? ['id' => $c->id, 'name' => $c->name, 'points' => (int) DB::table('loyalty_points')->where('user_id', $c->id)->sum('points')] : null]);
    }

    public function khqr(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'pos', 'add');
        $amount = (float) $request->validate(['amount' => 'required|numeric|min:0.01'])['amount'];

        return response()->json(['qr' => Khqr::payload($amount, 'POS-'.now()->format('His'))]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'pos', 'add');
        $d = $this->input($request);
        abort_if(empty($d['payments']), 422, 'Add at least one payment.');

        $order = DB::transaction(function () use ($d, $u) {
            $q = $this->quote($d);
            abort_if(! empty($d['coupon']) && $q['coupon_error'], 422, (string) $q['coupon_error']);
            $total = $q['total'];
            $nonCash = round(array_sum(array_map(fn ($p) => $p['method'] !== 'cash' ? (float) $p['amount'] : 0, $d['payments'])), 2);
            $cash = round(array_sum(array_map(fn ($p) => $p['method'] === 'cash' ? (float) $p['amount'] : 0, $d['payments'])), 2);
            abort_if($nonCash > $total + 0.004, 422, 'QR / card payments are more than the total.');
            abort_if($nonCash + $cash < $total - 0.004, 422, 'The payments do not cover the total of $'.number_format($total, 2).'.');

            $c = $this->customer($d['customer_phone'] ?? null);
            $order = Orders::create($q, [
                'channel' => 'pos', 'status' => 'completed', 'seller_id' => $u->id, 'customer_id' => $c->id ?? null,
                'customer_name' => $c->name ?? ($d['customer_name'] ?? 'Walk-in customer'), 'customer_phone' => $d['customer_phone'] ?? null,
                'payment_method' => count($d['payments']) > 1 ? 'split' : $d['payments'][0]['method'],
            ], $u);
            foreach ($d['payments'] as $p) {
                $amount = $p['method'] === 'cash' ? $total - $nonCash : (float) $p['amount'];       // cash keeps only what was owed; the rest is change
                if ($amount > 0.004) {
                    Orders::addPayment($order->id, $p['method'], $amount, 'paid', $u, $p['reference'] ?? null);
                }
            }
            Orders::earnPoints(DB::table('orders')->find($order->id));

            return $order;
        });

        Audit::log($u, 'created', 'pos', $order->id, null, ['order_no' => $order->order_no, 'total' => $order->total]);
        $detail = Orders::detail($order->id);
        $given = (float) ($d['cash_given'] ?? 0);
        $cashDue = (float) collect($detail['payments'])->where('method', 'cash')->sum('amount');

        return response()->json($detail + ['change' => $given > $cashDue ? round($given - $cashDue, 2) : 0, 'cash_given' => $given], 201);
    }
}
