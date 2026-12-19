<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Price engine shared by the storefront, the cart, checkout and the POS.
 *   unit price = lowest of: price, approved sale price, best running season / flash promotion
 *   then bundle deals, coupon, loyalty points, delivery, gift wrap and tax (included or added).
 */
class Pricing
{
    private static ?array $promos = null;

    public static function activePromotions(): array
    {
        return self::$promos ??= DB::table('promotions')->where('active', 1)->where('starts_at', '<=', now())->where('ends_at', '>=', now())->get()
            ->map(function ($p) {
                $p->product_ids = array_map('intval', json_decode($p->product_ids ?? '[]', true) ?: []);

                return $p;
            })->all();
    }

    private static function apply(float $price, $promo): float
    {
        return max(0, $promo->discount_type === 'percent' ? $price * (1 - $promo->value / 100) : $price - $promo->value);
    }

    /** @param object $v variant row with price, sale_price, product_id, category_id  @return array{list: float, unit: float, promo: ?string, flash_ends: ?string} */
    public static function variant(object $v): array
    {
        $list = (float) $v->price;
        $best = $v->sale_price !== null ? min($list, (float) $v->sale_price) : $list;
        $label = $best < $list ? 'Sale' : null;
        $ends = null;
        foreach (self::activePromotions() as $p) {
            $applies = match ($p->type) {
                'season' => $p->category_id === null || (int) $p->category_id === (int) ($v->category_id ?? 0),
                'flash' => in_array((int) $v->product_id, $p->product_ids, true),
                default => false,
            };
            if ($applies && ($price = self::apply($list, $p)) < $best) {
                [$best, $label, $ends] = [$price, $p->name, $p->type === 'flash' ? $p->ends_at : null];
            }
        }

        return ['list' => round($list, 2), 'unit' => round($best, 2), 'promo' => $label, 'flash_ends' => $ends];
    }

    /** variant rows (with product + category) for a list of ids */
    public static function variants(array $ids)
    {
        return DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->whereIn('v.id', $ids ?: [0])
            ->get(['v.*', 'p.name as product_name', 'p.name_km as product_name_km', 'p.category_id', 'p.status as product_status', 'p.deleted_at as product_deleted', 'p.images'])
            ->keyBy('id');
    }

    public static function variantName(object $v): string
    {
        return trim(implode(' / ', array_filter([$v->size, $v->color]))) ?: 'Standard';
    }

    /**
     * @param array $lines [[variant_id, quantity], ...]
     * @param array $opt   coupon, points, user_id, province_id, gift_wrap, manual_discount, delivery (bool)
     */
    public static function quote(array $lines, array $opt = []): array
    {
        $variants = self::variants(array_column($lines, 0));
        $items = [];
        $subtotal = $promo = 0.0;
        foreach ($lines as [$id, $qty]) {
            $v = $variants[$id] ?? null;
            $qty = (int) $qty;
            if (! $v || $qty < 1) {
                continue;
            }
            $p = self::variant($v);
            $items[] = [
                'variant_id' => $v->id, 'product_id' => $v->product_id, 'product_name' => $v->product_name, 'product_name_km' => $v->product_name_km,
                'variant_name' => self::variantName($v), 'sku' => $v->sku, 'image' => (json_decode($v->images ?? '[]', true) ?: [null])[0],
                'quantity' => $qty, 'stock' => (int) $v->stock, 'available' => $v->active && $v->product_status === 'active' && ! $v->product_deleted,
                'list_price' => $p['list'], 'unit_price' => $p['unit'], 'unit_cost' => (float) $v->cost_price, 'promo' => $p['promo'],
                'line_total' => round($p['unit'] * $qty, 2),
            ];
            $subtotal += $p['list'] * $qty;
            $promo += ($p['list'] - $p['unit']) * $qty;
        }

        /* bundle deals: every product of the bundle in the cart -> discount once */
        $bundles = [];
        $inCart = array_unique(array_column($items, 'product_id'));
        foreach (self::activePromotions() as $b) {
            if ($b->type !== 'bundle' || ! $b->product_ids || array_diff($b->product_ids, $inCart)) {
                continue;
            }
            $base = array_sum(array_map(fn ($i) => in_array($i['product_id'], $b->product_ids, true) ? $i['unit_price'] : 0, $items));
            $off = round(min($base, $b->discount_type === 'percent' ? $base * $b->value / 100 : (float) $b->value), 2);
            if ($off > 0) {
                $bundles[] = ['name' => $b->name, 'discount' => $off];
                $promo += $off;
            }
        }

        $afterPromo = max(0, $subtotal - $promo);

        /* coupon */
        $coupon = null;
        $couponDiscount = 0.0;
        $couponError = null;
        if (! empty($opt['coupon'])) {
            $c = DB::table('coupons')->whereNull('deleted_at')->where('code', strtoupper(trim($opt['coupon'])))->first();
            $couponError = match (true) {
                ! $c || ! $c->active => 'This coupon code is not valid.',
                $c->starts_at && $c->starts_at > now() => 'This coupon is not active yet.',
                $c->ends_at && $c->ends_at < now() => 'This coupon has expired.',
                $c->max_uses !== null && $c->used_count >= $c->max_uses => 'This coupon has been fully used.',
                $afterPromo < (float) $c->min_order => 'Spend at least $'.number_format($c->min_order, 2).' to use this coupon.',
                default => null,
            };
            if (! $couponError) {
                $coupon = $c;
                $couponDiscount = round(min($afterPromo, $c->type === 'percent' ? $afterPromo * $c->value / 100 : (float) $c->value), 2);
            }
        }

        $manual = round(min(max(0, (float) ($opt['manual_discount'] ?? 0)), $afterPromo - $couponDiscount), 2);

        /* loyalty points */
        $pointsBalance = ! empty($opt['user_id']) ? (int) DB::table('loyalty_points')->where('user_id', $opt['user_id'])->sum('points') : 0;
        $pointValue = Settings::num('point_value');
        $points = min(max(0, (int) ($opt['points'] ?? 0)), $pointsBalance);
        $pointsError = null;
        if ($points > 0 && $points < (int) Settings::get('min_redeem_points')) {
            $pointsError = 'You can redeem from '.Settings::get('min_redeem_points').' points.';
            $points = 0;
        }
        $remaining = max(0, $afterPromo - $couponDiscount - $manual);
        if ($pointValue > 0 && $points * $pointValue > $remaining) {
            $points = (int) floor($remaining / $pointValue);
        }
        $pointsDiscount = round($points * $pointValue, 2);

        $goods = round(max(0, $afterPromo - $couponDiscount - $manual - $pointsDiscount), 2);

        /* delivery + gift wrap */
        $delivery = 0.0;
        if (! empty($opt['province_id'])) {
            $prov = DB::table('provinces as p')->leftJoin('delivery_zones as z', 'z.id', '=', 'p.delivery_zone_id')->where('p.id', $opt['province_id'])->first(['p.delivery_fee', 'z.base_fee']);
            $delivery = (float) ($prov->delivery_fee ?? $prov->base_fee ?? 0);
        }
        $gift = ! empty($opt['gift_wrap']) ? Settings::num('gift_wrap_fee') : 0.0;

        /* tax */
        $rate = Settings::num('tax_rate');
        $included = Settings::on('tax_included');
        $taxBase = $goods + $gift;
        $tax = round($included ? $taxBase * $rate / (100 + $rate) : $taxBase * $rate / 100, 2);
        $total = round($goods + $delivery + $gift + ($included ? 0 : $tax), 2);

        return [
            'items' => $items, 'bundles' => $bundles,
            'subtotal' => round($subtotal, 2), 'promo_discount' => round($promo, 2),
            'coupon' => $coupon ? ['id' => $coupon->id, 'code' => $coupon->code] : null, 'coupon_discount' => $couponDiscount, 'coupon_error' => $couponError,
            'manual_discount' => $manual,
            'points_balance' => $pointsBalance, 'points_used' => $points, 'points_discount' => $pointsDiscount, 'points_error' => $pointsError,
            'delivery_fee' => round($delivery, 2), 'gift_wrap_fee' => round($gift, 2),
            'tax_rate' => $rate, 'tax_included' => $included, 'tax_amount' => $tax,
            'total' => $total, 'total_khr' => (int) round($total * Settings::num('exchange_rate'), -2),
            'cost_total' => round(array_sum(array_map(fn ($i) => $i['unit_cost'] * $i['quantity'], $items)), 2),
            'points_to_earn' => (int) floor($goods * Settings::num('points_per_dollar')),
        ];
    }
}
