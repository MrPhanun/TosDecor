<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Storefront product cards: price after promotions, stock status, rating. */
class Catalog
{
    /** active, not deleted products */
    public static function query(): Builder
    {
        return DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->where('p.status', 'active')->whereNull('p.deleted_at')
            ->whereExists(fn ($q) => $q->from('product_variants as v')->whereColumn('v.product_id', 'p.id')->where('v.active', 1))
            ->select('p.id', 'p.name', 'p.name_km', 'p.images', 'p.is_kny_special', 'p.category_id', 'p.created_at', 'c.name as category_name', 'c.name_km as category_name_km', 'b.name as brand_name');
    }

    public static function stockStatus(int $stock, int $reorder): string
    {
        return $stock <= 0 ? 'out_of_stock' : ($stock <= $reorder ? 'low_stock' : 'in_stock');
    }

    /** @param iterable $products rows from query()  @return array cards */
    public static function cards(iterable $products): array
    {
        $products = collect($products);
        $ids = $products->pluck('id')->all() ?: [0];
        $variants = DB::table('product_variants')->whereIn('product_id', $ids)->where('active', 1)->get()->groupBy('product_id');
        $ratings = DB::table('reviews')->whereIn('product_id', $ids)->where('status', 'visible')->groupBy('product_id')
            ->selectRaw('product_id, avg(rating) as avg, count(*) as n')->get()->keyBy('product_id');

        return $products->map(function ($p) use ($variants, $ratings) {
            $vs = $variants[$p->id] ?? collect();
            $best = null;
            foreach ($vs as $v) {
                $v->category_id = $p->category_id;
                $price = Pricing::variant($v);
                if (! $best || $price['unit'] < $best['unit']) {
                    $best = $price;
                }
            }
            $stock = (int) $vs->sum('stock');
            $r = $ratings[$p->id] ?? null;

            return [
                'id' => $p->id, 'name' => $p->name, 'name_km' => $p->name_km, 'image' => (json_decode($p->images ?? '[]', true) ?: [null])[0],
                'category_name' => $p->category_name, 'category_name_km' => $p->category_name_km ?? null, 'brand_name' => $p->brand_name ?? null,
                'is_kny_special' => (bool) $p->is_kny_special, 'price' => $best['unit'] ?? 0, 'list_price' => $best['list'] ?? 0,
                'promo' => $best['promo'] ?? null, 'flash_ends' => $best['flash_ends'] ?? null, 'variant_count' => $vs->count(),
                'stock_status' => self::stockStatus($stock, (int) $vs->sum('reorder_point')),
                'rating' => $r ? round((float) $r->avg, 1) : null, 'review_count' => $r ? (int) $r->n : 0,
            ];
        })->values()->all();
    }
}
