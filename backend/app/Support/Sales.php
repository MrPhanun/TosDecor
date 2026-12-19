<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures used by dashboards, reports, forecast and commission.
 *  sales   = order totals of orders that were not cancelled, minus refunds paid
 *  revenue = goods sold without delivery fee and tax (what profit is measured on)
 *  profit  = revenue - cost of goods - refunds
 */
class Sales
{
    public const COUNTED = ['pending', 'accepted', 'packed', 'shipped', 'delivered', 'completed', 'returned'];

    public static function orders(string $from, string $to): Builder
    {
        return DB::table('orders as o')->whereIn('o.status', self::COUNTED)->whereBetween('o.created_at', [$from.' 00:00:00', $to.' 23:59:59']);
    }

    public static function refunds(string $from, string $to, ?int $sellerId = null): float
    {
        return (float) DB::table('payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->where('p.kind', 'refund')->where('p.status', 'paid')
            ->whereBetween('p.paid_at', [$from.' 00:00:00', $to.' 23:59:59'])->when($sellerId, fn ($q) => $q->where('o.seller_id', $sellerId))->sum('p.amount');
    }

    public static function summary(string $from, string $to, ?int $sellerId = null): array
    {
        $r = self::orders($from, $to)->when($sellerId, fn ($q) => $q->where('o.seller_id', $sellerId))
            ->selectRaw('count(*) as orders, coalesce(sum(o.total),0) as gross, coalesce(sum(o.delivery_fee),0) as delivery, coalesce(sum(o.tax_amount),0) as tax, coalesce(sum(o.cost_total),0) as cost,
                coalesce(sum(o.promo_discount + o.coupon_discount + o.manual_discount + o.points_discount),0) as discounts')->first();
        $refunds = self::refunds($from, $to, $sellerId);
        $revenue = $r->gross - $r->delivery - $r->tax;                 // tax is collected for the state, not earned

        return [
            'orders' => (int) $r->orders, 'sales' => round($r->gross - $refunds, 2), 'gross' => round($r->gross, 2), 'refunds' => round($refunds, 2),
            'discounts' => round($r->discounts, 2), 'delivery' => round($r->delivery, 2), 'tax' => round($r->tax, 2), 'revenue' => round($revenue, 2),
            'cost' => round($r->cost, 2), 'profit' => round($revenue - $r->cost - $refunds, 2),
        ];
    }

    public static function topProducts(string $from, string $to, int $limit = 5): array
    {
        return DB::table('order_items as i')->joinSub(self::orders($from, $to)->select('o.id'), 'o', 'o.id', '=', 'i.order_id')
            ->groupBy('i.product_id', 'i.product_name')->selectRaw('i.product_id, i.product_name, sum(i.quantity - i.returned_qty) as units, sum(i.line_total) as revenue')
            ->orderByDesc('revenue')->limit($limit)->get()->all();
    }

    public static function topSellers(string $from, string $to, int $limit = 5): array
    {
        return self::orders($from, $to)->join('users as u', 'u.id', '=', 'o.seller_id')->groupBy('u.id', 'u.name')
            ->selectRaw('u.id, u.name, count(*) as orders, sum(o.total) as sales')->orderByDesc('sales')->limit($limit)->get()->all();
    }

    /** total per day (or month) for bar charts */
    public static function series(string $from, string $to, string $unit = 'day', ?int $sellerId = null): array
    {
        $fmt = $unit === 'month' ? '%Y-%m' : '%Y-%m-%d';
        $rows = self::orders($from, $to)->when($sellerId, fn ($q) => $q->where('o.seller_id', $sellerId))
            ->groupByRaw("date_format(o.created_at, '$fmt')")->selectRaw("date_format(o.created_at, '$fmt') as k, sum(o.total) as total, count(*) as n")->pluck('total', 'k');
        $out = [];
        for ($d = \Carbon\Carbon::parse($from); $d->lte(\Carbon\Carbon::parse($to)); $unit === 'month' ? $d->addMonth() : $d->addDay()) {
            $k = $d->format($unit === 'month' ? 'Y-m' : 'Y-m-d');
            $out[] = ['label' => $unit === 'month' ? $d->format('M y') : $d->format('d M'), 'key' => $k, 'total' => round((float) ($rows[$k] ?? 0), 2)];
        }

        return $out;
    }

    /** the New Year selling period: 1 April (decorations sell in the run-up) to the last day of the holiday */
    public static function seasonPeriod(int $year): array
    {
        return [$year.'-04-01', $year.'-'.Settings::get('season_end', '04-16')];
    }

    /** the most recent season that has started (this year's if we are past 1 April) */
    public static function latestSeasonYear(): int
    {
        return now()->format('m-d') >= '04-01' ? now()->year : now()->year - 1;
    }

    public static function commissionRate(object $user): float
    {
        return $user->commission_rate !== null ? (float) $user->commission_rate : Settings::num('commission_rate');
    }

    /** a seller's commission for a month: POS sales they rang up + online orders assigned to them that were delivered */
    public static function commission(object $seller, string $month): array
    {
        $from = $month.'-01';
        $to = \Carbon\Carbon::parse($from)->endOfMonth()->toDateString();
        $orders = DB::table('orders as o')->where('o.seller_id', $seller->id)
            ->where(fn ($w) => $w->where(fn ($p) => $p->where('o.channel', 'pos')->whereIn('o.status', ['completed', 'returned'])->whereBetween('o.created_at', [$from.' 00:00:00', $to.' 23:59:59']))
                ->orWhere(fn ($p) => $p->where('o.channel', 'online')->whereIn('o.status', ['delivered', 'completed', 'returned'])->whereBetween('o.delivered_at', [$from.' 00:00:00', $to.' 23:59:59'])))
            ->orderBy('o.created_at')->get(['o.id', 'o.order_no', 'o.channel', 'o.created_at', 'o.delivered_at', 'o.total', 'o.delivery_fee', 'o.tax_amount', 'o.customer_name']);
        $refunds = DB::table('payments')->where('kind', 'refund')->where('status', 'paid')->whereIn('order_id', $orders->pluck('id')->all() ?: [0])->groupBy('order_id')->selectRaw('order_id, sum(amount) as amount')->pluck('amount', 'order_id');
        $rate = self::commissionRate($seller);
        $lines = $orders->map(function ($o) use ($refunds, $rate) {
            $base = max(0, (float) $o->total - (float) $o->delivery_fee - (float) ($refunds[$o->id] ?? 0));

            return (array) $o + ['refunded' => (float) ($refunds[$o->id] ?? 0), 'base' => round($base, 2), 'commission' => round($base * $rate / 100, 2)];
        });

        return [
            'seller' => ['id' => $seller->id, 'name' => $seller->name, 'email' => $seller->email ?? null], 'month' => $month, 'rate' => $rate,
            'orders' => $lines->count(), 'pos_orders' => $lines->where('channel', 'pos')->count(), 'online_orders' => $lines->where('channel', 'online')->count(),
            'base' => round($lines->sum('base'), 2), 'commission' => round($lines->sum('commission'), 2), 'lines' => $lines->values(),
        ];
    }
}
