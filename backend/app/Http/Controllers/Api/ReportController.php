<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Sales;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reports (sales, profit & loss, stock value, tax, customers, sellers), sales forecast and seller commission.
 * Every report has the same shape { title, period, columns, rows, totals } so the browser can print it (PDF) or ask for CSV (Excel).
 */
class ReportController extends Controller
{
    public const TYPES = ['sales' => 'Sales report', 'profit-loss' => 'Profit and loss', 'stock-value' => 'Stock value', 'tax' => 'Tax report', 'customers' => 'Customer report', 'sellers' => 'Seller report'];

    public function show(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $csv = $request->query('format') === 'csv';
        Perm::check($request->user(), 'reports', $csv ? 'export' : 'view');
        $d = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $from = $d['from'] ?? now()->startOfMonth()->toDateString();
        $to = $d['to'] ?? today()->toDateString();

        $report = ['title' => self::TYPES[$type], 'period' => $type === 'stock-value' ? 'As of '.now()->format('j M Y H:i') : Carbon::parse($from)->format('j M Y').' – '.Carbon::parse($to)->format('j M Y')]
            + $this->{str_replace('-', '', $type)}($from, $to);

        if ($csv) {
            Audit::log($request->user(), 'exported', 'reports', null, null, null, "{$type} {$from} → {$to}");
            $rows = $report['rows'];
            if ($report['totals'] ?? null) {
                $rows[] = $report['totals'];
            }

            return Csv::download("{$type}-{$from}-{$to}.csv", $report['columns'], $rows);
        }

        return response()->json($report + ['shop' => Settings::public()['shop_name'], 'generated_at' => now()->toDateTimeString(), 'money' => $report['money'] ?? []]);
    }

    private function sales(string $from, string $to): array
    {
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 62 ? 'month' : 'day';
        $fmt = $days === 'month' ? '%Y-%m' : '%Y-%m-%d';
        $rows = Sales::orders($from, $to)->groupByRaw("date_format(o.created_at,'$fmt')")->orderByRaw('1')
            ->selectRaw("date_format(o.created_at,'$fmt') as k, count(*) as n, sum(o.channel='pos') as pos, sum(o.channel='online') as online, sum(o.subtotal) as subtotal,
                sum(o.promo_discount + o.coupon_discount + o.manual_discount + o.points_discount) as discounts, sum(o.delivery_fee) as delivery, sum(o.tax_amount) as tax, sum(o.total) as total")->get()
            ->map(fn ($r) => [$r->k, (int) $r->n, (int) $r->pos, (int) $r->online, round($r->subtotal, 2), round($r->discounts, 2), round($r->delivery, 2), round($r->tax, 2), round($r->total, 2)])->all();
        $sum = fn ($i) => round(array_sum(array_column($rows, $i)), 2);
        $refunds = Sales::refunds($from, $to);

        return [
            'columns' => [$days === 'month' ? 'Month' : 'Date', 'Orders', 'Walk-in', 'Online', 'Subtotal', 'Discounts', 'Delivery', 'Tax', 'Total'], 'money' => [4, 5, 6, 7, 8],
            'rows' => $rows, 'totals' => ['Total', $sum(1), $sum(2), $sum(3), $sum(4), $sum(5), $sum(6), $sum(7), $sum(8)],
            'notes' => ['Refunds paid in this period: $'.number_format($refunds, 2).' — net sales $'.number_format($sum(8) - $refunds, 2).'.'],
        ];
    }

    private function profitloss(string $from, string $to): array
    {
        $rows = [];
        for ($m = Carbon::parse($from)->startOfMonth(); $m->lte(Carbon::parse($to)); $m->addMonth()) {
            $f = max($from, $m->toDateString());
            $t = min($to, $m->copy()->endOfMonth()->toDateString());
            $s = Sales::summary($f, $t);
            $rows[] = [$m->format('M Y'), $s['revenue'], $s['cost'], round($s['revenue'] - $s['cost'], 2), $s['refunds'], $s['profit'], $s['revenue'] > 0 ? round($s['profit'] / $s['revenue'] * 100, 1).'%' : '—'];
        }
        $sum = fn ($i) => round(array_sum(array_column($rows, $i)), 2);
        $s = Sales::summary($from, $to);

        return [
            'columns' => ['Month', 'Revenue (goods)', 'Cost of goods', 'Gross profit', 'Refunds', 'Net profit', 'Margin'], 'money' => [1, 2, 3, 4, 5],
            'rows' => $rows, 'totals' => ['Total', $sum(1), $sum(2), $sum(3), $sum(4), $sum(5), $s['revenue'] > 0 ? round($s['profit'] / $s['revenue'] * 100, 1).'%' : '—'],
            'notes' => ['Revenue excludes delivery fees ($'.number_format($s['delivery'], 2).') and tax ($'.number_format($s['tax'], 2).'). Discounts given: $'.number_format($s['discounts'], 2).'.'],
        ];
    }

    private function stockvalue(): array
    {
        $rows = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->whereNull('p.deleted_at')->where('v.active', 1)
            ->groupBy('c.name')->orderBy('c.name')
            ->selectRaw("coalesce(c.name,'(no category)') as cat, count(*) as skus, sum(greatest(v.stock,0)) as units, sum(greatest(v.stock,0)*v.cost_price) as cost, sum(greatest(v.stock,0)*v.price) as retail, sum(v.stock <= v.reorder_point) as low")
            ->get()->map(fn ($r) => [$r->cat, (int) $r->skus, (int) $r->units, round($r->cost, 2), round($r->retail, 2), round($r->retail - $r->cost, 2), (int) $r->low])->all();
        $sum = fn ($i) => round(array_sum(array_column($rows, $i)), 2);

        return ['columns' => ['Category', 'SKUs', 'Units', 'Value at cost', 'Value at price', 'Potential margin', 'Low stock'], 'money' => [3, 4, 5],
            'rows' => $rows, 'totals' => ['Total', $sum(1), $sum(2), $sum(3), $sum(4), $sum(5), $sum(6)]];
    }

    private function tax(string $from, string $to): array
    {
        $rate = Settings::num('tax_rate');
        $rows = Sales::orders($from, $to)->groupByRaw("date_format(o.created_at,'%Y-%m')")->orderByRaw('1')
            ->selectRaw("date_format(o.created_at,'%Y-%m') as m, count(*) as n, sum(o.total - o.delivery_fee) as gross, sum(o.tax_amount) as tax")->get()
            ->map(fn ($r) => [$r->m, (int) $r->n, round($r->gross - (Settings::on('tax_included') ? $r->tax : 0), 2), round($r->tax, 2)])->all();
        $sum = fn ($i) => round(array_sum(array_column($rows, $i)), 2);

        return ['columns' => ['Month', 'Orders', 'Taxable sales', "Tax collected ({$rate}%)"], 'money' => [2, 3], 'rows' => $rows, 'totals' => ['Total', $sum(1), $sum(2), $sum(3)],
            'notes' => [Settings::on('tax_included') ? 'Prices include tax; tax is the included part of each sale.' : 'Tax is added on top of prices.']];
    }

    private function customers(string $from, string $to): array
    {
        $rows = Sales::orders($from, $to)->join('users as u', 'u.id', '=', 'o.customer_id')->groupBy('u.id', 'u.name', 'u.email', 'u.phone')
            ->selectRaw('u.id, u.name, u.email, u.phone, count(*) as n, sum(o.total) as spent, max(o.created_at) as last_order')->orderByDesc('spent')->limit(500)->get();
        $points = DB::table('loyalty_points')->whereIn('user_id', $rows->pluck('id')->all() ?: [0])->groupBy('user_id')->selectRaw('user_id, sum(points) as p')->pluck('p', 'user_id');
        $out = $rows->map(fn ($r) => [$r->name, $r->email, $r->phone, (int) $r->n, round($r->spent, 2), round($r->spent / max(1, $r->n), 2), substr($r->last_order, 0, 10), (int) ($points[$r->id] ?? 0)])->all();
        $walkIn = Sales::orders($from, $to)->whereNull('o.customer_id')->selectRaw('count(*) as n, coalesce(sum(o.total),0) as t')->first();

        return ['columns' => ['Customer', 'Email', 'Phone', 'Orders', 'Spent', 'Average order', 'Last order', 'Points'], 'money' => [4, 5], 'rows' => $out,
            'totals' => ['Total', '', '', array_sum(array_column($out, 3)), round(array_sum(array_column($out, 4)), 2), '', '', ''],
            'notes' => ["Walk-in sales without a customer account: {$walkIn->n} orders, $".number_format($walkIn->t, 2).'.', 'New customers in this period: '.DB::table('users')->where('role', Perm::C)->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->count().'.']];
    }

    private function sellers(string $from, string $to): array
    {
        $rows = [];
        foreach (DB::table('users')->where('role', Perm::S)->whereNull('deleted_at')->orderBy('name')->get() as $s) {
            $sum = Sales::summary($from, $to, $s->id);
            $pos = Sales::orders($from, $to)->where('o.seller_id', $s->id)->where('o.channel', 'pos')->count();
            $rows[] = [$s->name, $sum['orders'], $pos, $sum['orders'] - $pos, $sum['sales'], $sum['profit'], Sales::commissionRate($s).'%',
                round(collect(Carbon::parse($from)->startOfMonth()->monthsUntil(Carbon::parse($to)))->map(fn ($m) => Sales::commission($s, $m->format('Y-m'))['commission'])->sum(), 2)];
        }
        $sum = fn ($i) => round(array_sum(array_column($rows, $i)), 2);

        return ['columns' => ['Seller', 'Orders', 'Walk-in', 'Online', 'Sales', 'Profit', 'Rate', 'Commission (whole months)'], 'money' => [4, 5, 7],
            'rows' => $rows, 'totals' => ['Total', $sum(1), $sum(2), $sum(3), $sum(4), $sum(5), '', $sum(7)]];
    }

    /* ======================= forecast ======================= */

    /**
     * Demand estimate for the coming New Year period (1 April – end of the holiday), per product:
     *  - sold in the same period last year, grown by the shop's year-on-year season trend (clamped to ×0.5 … ×2)
     *  - products without last-season history: recent 90-day daily rate × days in the period × the shop's season lift
     * Suggested order = forecast − stock − already on order.
     */
    public function forecast(Request $request)
    {
        $csv = $request->query('format') === 'csv';
        Perm::check($request->user(), 'forecast', $csv ? 'export' : 'view');
        $target = now()->format('m-d') > Settings::get('season_end', '04-16') ? now()->year + 1 : now()->year;
        [$lf, $lt] = Sales::seasonPeriod($target - 1);
        [$pf, $pt] = Sales::seasonPeriod($target - 2);
        $periodDays = Carbon::parse($lf)->diffInDays(Carbon::parse($lt)) + 1;

        $units = fn ($f, $t) => DB::table('order_items as i')->joinSub(Sales::orders($f, $t)->select('o.id'), 'o', 'o.id', '=', 'i.order_id')->whereNotNull('i.variant_id')
            ->groupBy('i.variant_id')->selectRaw('i.variant_id, sum(i.quantity - i.returned_qty) as n')->pluck('n', 'variant_id');
        $last = $units($lf, $lt);
        $prev = $units($pf, $pt);
        $recent = $units(now()->subDays(90)->toDateString(), today()->toDateString());

        $lastTotal = (float) $last->sum();
        $prevTotal = (float) $prev->sum();
        $trend = $prevTotal > 0 ? max(0.5, min(2, $lastTotal / $prevTotal)) : 1.1;
        // how much busier the season is than an ordinary day (last year's season vs the rest of that year)
        $yearUnits = (float) $units(($target - 1).'-01-01', ($target - 1).'-12-31')->sum();
        $offDaily = max(0.0001, ($yearUnits - $lastTotal) / max(1, 365 - $periodDays));
        $lift = $lastTotal > 0 && $yearUnits > $lastTotal ? max(1, min(10, ($lastTotal / $periodDays) / $offDaily)) : 3.0;

        $variants = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->whereNull('p.deleted_at')->where('v.active', 1)->where('p.status', 'active')
            ->get(['v.id', 'v.sku', 'v.size', 'v.color', 'v.stock', 'v.cost_price', 'p.name', 'p.is_kny_special', 'c.name as category_name',
                DB::raw("(select coalesce(sum(i.quantity - i.received_qty),0) from purchase_items i join purchase_orders po on po.id = i.purchase_order_id where i.variant_id = v.id and po.status in ('ordered','partial')) as on_order")]);

        $rows = $variants->map(function ($v) use ($last, $prev, $recent, $trend, $lift, $periodDays) {
            $l = (int) ($last[$v->id] ?? 0);
            $basis = $l > 0 ? 'last season × trend' : 'recent rate × season lift';
            $forecast = $l > 0 ? $l * $trend : ((int) ($recent[$v->id] ?? 0)) / 90 * $periodDays * $lift;
            if ($forecast < 1 && $v->is_kny_special) {
                [$forecast, $basis] = [5, 'new New Year special (minimum)'];
            }
            $forecast = (int) ceil($forecast);
            $suggest = max(0, $forecast - max(0, (int) $v->stock) - (int) $v->on_order);

            return ['variant_id' => $v->id, 'product' => $v->name, 'variant' => Pricing::variantName($v), 'sku' => $v->sku, 'category' => $v->category_name,
                'prev_season' => (int) ($prev[$v->id] ?? 0), 'last_season' => $l, 'recent_90d' => (int) ($recent[$v->id] ?? 0), 'forecast' => $forecast,
                'stock' => (int) $v->stock, 'on_order' => (int) $v->on_order, 'suggested_order' => $suggest, 'order_cost' => round($suggest * $v->cost_price, 2), 'basis' => $basis];
        })->sortByDesc('forecast')->values();

        if ($csv) {
            return Csv::download("forecast-{$target}.csv", ['Product', 'Variant', 'SKU', 'Category', ($target - 2).' season', ($target - 1).' season', 'Last 90 days', "Forecast {$target}", 'Stock', 'On order', 'Suggested order', 'Order cost', 'Basis'],
                $rows->map(fn ($r) => [$r['product'], $r['variant'], $r['sku'], $r['category'], $r['prev_season'], $r['last_season'], $r['recent_90d'], $r['forecast'], $r['stock'], $r['on_order'], $r['suggested_order'], $r['order_cost'], $r['basis']]));
        }

        return response()->json([
            'target_year' => $target, 'period' => Carbon::parse($target.'-04-01')->format('j M Y').' – '.Carbon::parse($target.'-'.Settings::get('season_end', '04-16'))->format('j M Y'),
            'trend' => round($trend, 2), 'lift' => round($lift, 1), 'last_total' => (int) $lastTotal, 'prev_total' => (int) $prevTotal,
            'forecast_total' => $rows->sum('forecast'), 'order_total' => round($rows->sum('order_cost'), 2), 'rows' => $rows,
            'series' => collect(range($target - 3, $target - 1))->map(fn ($y) => ['label' => (string) $y, 'total' => (int) $units(...Sales::seasonPeriod($y))->sum()])->push(['label' => $target.' (forecast)', 'total' => $rows->sum('forecast'), 'forecast' => true]),
        ]);
    }

    /* ======================= commission ======================= */

    public function commissions(Request $request): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'commissions', 'view');
        $month = $request->validate(['month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']])['month'] ?? now()->format('Y-m');
        $all = Perm::can($u, 'commissions', 'export');           // managers see everyone, sellers see themselves
        $sellers = $all ? DB::table('users')->where('role', Perm::S)->whereNull('deleted_at')->orderBy('name')->get() : collect([DB::table('users')->find($u->id)]);

        return response()->json(['month' => $month, 'rows' => $sellers->map(fn ($s) => collect(Sales::commission($s, $month))->except('lines'))->values()]);
    }

    public function statement(Request $request, int $sellerId): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'commissions', 'view');
        abort_unless(Perm::can($u, 'commissions', 'export') || $u->id === $sellerId, 403, 'You can only see your own statement.');
        $month = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']])['month'];
        $seller = DB::table('users')->where('id', $sellerId)->where('role', Perm::S)->first() ?? abort(404);

        return response()->json(Sales::commission($seller, $month) + ['shop' => Settings::public()]);
    }
}
