<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Perm;
use App\Support\Pricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Inventory control: stock per variant, reorder points, low-stock alerts, stock value and stock counts. */
class InventoryController extends Controller
{
    public function index(Request $request)
    {
        $export = $request->query('export') === 'csv';
        Perm::check($request->user(), 'inventory', $export ? 'export' : 'view');
        $q = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->whereNull('p.deleted_at')->where('v.active', 1)
            ->select('v.id', 'v.sku', 'v.barcode', 'v.size', 'v.color', 'v.stock', 'v.reorder_point', 'v.cost_price', 'v.price', 'p.id as product_id', 'p.name', 'p.status', 'c.name as category_name',
                DB::raw('v.stock * v.cost_price as stock_value'),
                DB::raw("(select coalesce(sum(i.quantity - i.received_qty),0) from purchase_items i join purchase_orders po on po.id = i.purchase_order_id where i.variant_id = v.id and po.status in ('ordered','partial')) as on_order"),
                DB::raw("(select coalesce(-sum(m.quantity),0) from stock_movements m where m.variant_id = v.id and m.type in ('sale','pos') and m.created_at >= now() - interval 30 day) as sold_30d"));

        match ($request->query('level')) {
            'low' => $q->whereColumn('v.stock', '<=', 'v.reorder_point')->where('v.stock', '>', 0),
            'out' => $q->where('v.stock', '<=', 0),
            'alert' => $q->whereColumn('v.stock', '<=', 'v.reorder_point'),
            default => null,
        };
        if ($c = $request->query('category_id')) {
            $q->where('p.category_id', $c);
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('v.sku', 'like', $like)->orWhere('v.barcode', $t));
        }
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        match ($request->query('sort')) {
            'stock' => $q->orderBy('v.stock', $dir), 'stock_value' => $q->orderBy('stock_value', $dir), 'sold_30d' => $q->orderBy('sold_30d', $dir), 'name' => $q->orderBy('p.name', $dir),
            default => $q->orderByRaw('(v.stock <= v.reorder_point) desc, p.name, v.sku'),
        };

        if ($export) {
            Audit::log($request->user(), 'exported', 'inventory');

            return Csv::download('stock-'.now()->format('Ymd').'.csv', ['Product', 'Variant', 'SKU', 'Barcode', 'Category', 'Stock', 'Reorder point', 'On order', 'Sold 30 days', 'Unit cost', 'Stock value'],
                $q->get()->map(fn ($r) => [$r->name, Pricing::variantName($r), $r->sku, $r->barcode, $r->category_name, $r->stock, $r->reorder_point, $r->on_order, $r->sold_30d, $r->cost_price, round($r->stock_value, 2)]));
        }
        $page = $q->paginate(min(100, (int) $request->query('per_page', 20)));
        $page->setCollection($page->getCollection()->map(fn ($r) => (array) $r + ['variant' => Pricing::variantName($r), 'level' => $r->stock <= 0 ? 'out' : ($r->stock <= $r->reorder_point ? 'low' : 'ok')]));

        return $page;
    }

    public function summary(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'inventory', 'view');
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereNull('p.deleted_at')->where('v.active', 1);

        return response()->json([
            'skus' => (clone $v)->count(), 'units' => (int) (clone $v)->sum('v.stock'),
            'cost_value' => round((float) (clone $v)->sum(DB::raw('greatest(v.stock,0) * v.cost_price')), 2), 'retail_value' => round((float) (clone $v)->sum(DB::raw('greatest(v.stock,0) * v.price')), 2),
            'low' => (clone $v)->whereColumn('v.stock', '<=', 'v.reorder_point')->where('v.stock', '>', 0)->count(), 'out' => (clone $v)->where('v.stock', '<=', 0)->count(),
            'pending_adjustments' => DB::table('stock_adjustments')->where('status', 'pending')->count(), 'open_requests' => DB::table('stock_requests')->where('status', 'pending')->count(),
        ]);
    }

    /** stock count: enter what is on the shelf; every difference becomes a "count" adjustment for approval */
    public function count(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'stock-adjustments', 'add');
        $d = $request->validate(['lines' => 'required|array|min:1|max:500', 'lines.*.variant_id' => 'required|distinct|exists:product_variants,id', 'lines.*.counted' => 'required|integer|min:0|max:1000000', 'note' => 'nullable|string|max:200']);
        $created = 0;
        DB::transaction(function () use ($d, $request, &$created) {
            foreach ($d['lines'] as $line) {
                $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $line['variant_id'])->first(['v.id', 'v.stock', 'v.sku', 'p.name']);
                $change = (int) $line['counted'] - (int) $v->stock;
                if ($change === 0) {
                    continue;
                }
                $id = DB::table('stock_adjustments')->insertGetId(['variant_id' => $v->id, 'reason' => 'count', 'system_qty' => $v->stock, 'quantity_change' => $change, 'note' => $d['note'] ?? 'Stock count',
                    'status' => 'pending', 'requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
                Approvals::request('stock_adjustment', $id, sprintf('Stock count %s (%s): system %d, counted %d (%s%d)', $v->name, $v->sku, $v->stock, $line['counted'], $change > 0 ? '+' : '', $change), ['variant_id' => $v->id, 'change' => $change], $request->user());
                $created++;
            }
        });
        Audit::log($request->user(), 'stock_count', 'inventory', null, null, ['lines' => count($d['lines']), 'differences' => $created]);

        return response()->json(['differences' => $created]);
    }
}
