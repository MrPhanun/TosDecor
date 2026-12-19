<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Catalog;
use App\Support\Pricing;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Storefront data anyone may see, signed in or not. */
class PublicController extends Controller
{
    public function settings(): JsonResponse
    {
        return response()->json(Settings::public() + [
            'payment_methods' => DB::table('payment_methods')->where('active', 1)->orderBy('sort')->get(['code', 'name', 'name_km', 'is_online', 'pos']),
            'categories' => DB::table('categories')->whereNull('deleted_at')->orderBy('sort')->orderBy('name')->get(['id', 'name', 'name_km', 'parent_id', 'image']),
        ]);
    }

    private function contents(string $type, int $limit = 50)
    {
        $season = Settings::seasonActive();

        return DB::table('contents')->where('type', $type)->where('active', 1)->when(! $season, fn ($q) => $q->where('season_only', 0))
            ->orderBy('sort')->orderByDesc('id')->limit($limit)->get(['id', 'type', 'title', 'title_km', 'body', 'body_km', 'image', 'link', 'season_only']);
    }

    public function home(): JsonResponse
    {
        $sold = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->whereNotIn('o.status', ['cancelled'])
            ->groupBy('i.product_id')->selectRaw('i.product_id, sum(i.quantity) as n');

        return response()->json([
            'banners' => $this->contents('banner', 6),
            'announcements' => $this->contents('announcement', 3),
            'specials' => Catalog::cards(Catalog::query()->where('p.is_kny_special', 1)->orderByDesc('p.id')->limit(8)->get()),
            'best_sellers' => Catalog::cards(Catalog::query()->joinSub($sold, 's', 's.product_id', '=', 'p.id')->orderByDesc('s.n')->limit(8)->get()),
            'new_arrivals' => Catalog::cards(Catalog::query()->orderByDesc('p.created_at')->limit(8)->get()),
            'flash' => DB::table('promotions')->where('type', 'flash')->where('active', 1)->where('starts_at', '<=', now())->where('ends_at', '>=', now())->orderBy('ends_at')->first(['name', 'ends_at', 'discount_type', 'value']),
        ]);
    }

    public function products(Request $request)
    {
        $q = Catalog::query();
        if ($cat = (int) $request->query('category_id')) {
            $q->where(fn ($w) => $w->where('p.category_id', $cat)->orWhereIn('p.category_id', DB::table('categories')->where('parent_id', $cat)->pluck('id')));
        }
        if ($request->boolean('special')) {
            $q->where('p.is_kny_special', 1);
        }
        if (($term = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.name_km', 'like', $like)->orWhere('p.description', 'like', $like)->orWhere('c.name', 'like', $like)
                ->orWhereExists(fn ($e) => $e->from('product_variants as v')->whereColumn('v.product_id', 'p.id')->where(fn ($x) => $x->where('v.sku', $term)->orWhere('v.barcode', $term))));
        }
        $priceExpr = '(select min(coalesce(least(v.price, v.sale_price), v.price)) from product_variants v where v.product_id = p.id and v.active = 1)';
        if (is_numeric($min = $request->query('min'))) {
            $q->whereRaw("$priceExpr >= ?", [(float) $min]);
        }
        if (is_numeric($max = $request->query('max'))) {
            $q->whereRaw("$priceExpr <= ?", [(float) $max]);
        }
        match ($request->query('sort')) {
            'price_asc' => $q->orderByRaw("$priceExpr asc"),
            'price_desc' => $q->orderByRaw("$priceExpr desc"),
            'popular' => $q->orderByRaw("(select coalesce(sum(i.quantity),0) from order_items i join orders o on o.id = i.order_id where i.product_id = p.id and o.status <> 'cancelled') desc"),
            'rating' => $q->orderByRaw("(select coalesce(avg(r.rating),0) from reviews r where r.product_id = p.id and r.status = 'visible') desc"),
            default => $q->orderByDesc('p.is_kny_special')->orderByDesc('p.id'),
        };
        $page = $q->paginate(min(48, max(4, (int) $request->query('per_page', 12))));
        $page->setCollection(collect(Catalog::cards($page->getCollection())));

        return $page;
    }

    public function suggest(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }
        $like = '%'.addcslashes($term, '%_\\').'%';
        $products = Catalog::query()->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.name_km', 'like', $like))->orderByRaw('p.name like ? desc', [addcslashes($term, '%_\\').'%'])->limit(6)->get();
        $categories = DB::table('categories')->whereNull('deleted_at')->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('name_km', 'like', $like))->limit(3)->get(['id', 'name', 'name_km']);

        return response()->json([
            ...$categories->map(fn ($c) => ['type' => 'category', 'id' => $c->id, 'label' => $c->name, 'label_km' => $c->name_km]),
            ...$products->map(fn ($p) => ['type' => 'product', 'id' => $p->id, 'label' => $p->name, 'label_km' => $p->name_km, 'image' => (json_decode($p->images ?? '[]', true) ?: [null])[0]]),
        ]);
    }

    public function product(int $id): JsonResponse
    {
        $p = DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.id', $id)->where('p.status', 'active')->whereNull('p.deleted_at')
            ->first(['p.*', 'c.name as category_name', 'c.name_km as category_name_km', 'b.name as brand_name', 'u.name as unit_name']) ?? abort(404, 'This product is not available.');

        $variants = DB::table('product_variants')->where('product_id', $id)->where('active', 1)->orderBy('price')->get()->map(function ($v) use ($p) {
            $v->category_id = $p->category_id;
            $price = Pricing::variant($v);

            return ['id' => $v->id, 'size' => $v->size, 'color' => $v->color, 'sku' => $v->sku, 'name' => Pricing::variantName($v),
                'price' => $price['unit'], 'list_price' => $price['list'], 'promo' => $price['promo'], 'flash_ends' => $price['flash_ends'],
                'stock' => max(0, (int) $v->stock), 'stock_status' => Catalog::stockStatus((int) $v->stock, (int) $v->reorder_point)];
        });

        $reviews = DB::table('reviews as r')->join('users as u', 'u.id', '=', 'r.user_id')->where('r.product_id', $id)->where('r.status', 'visible')
            ->orderByDesc('r.id')->limit(30)->get(['r.id', 'r.rating', 'r.comment', 'r.photo', 'r.created_at', 'u.name']);
        $related = Catalog::cards(Catalog::query()->where('p.category_id', $p->category_id)->where('p.id', '!=', $id)->inRandomOrder()->limit(4)->get());

        return response()->json([
            'product' => [
                'id' => $p->id, 'name' => $p->name, 'name_km' => $p->name_km, 'description' => $p->description, 'images' => json_decode($p->images ?? '[]', true) ?: [],
                'is_kny_special' => (bool) $p->is_kny_special, 'category_id' => $p->category_id, 'category_name' => $p->category_name, 'category_name_km' => $p->category_name_km,
                'brand_name' => $p->brand_name, 'unit_name' => $p->unit_name,
            ],
            'variants' => $variants,
            'rating' => $reviews->count() ? round($reviews->avg('rating'), 1) : null,
            'reviews' => $reviews->map(fn ($r) => ['id' => $r->id, 'rating' => $r->rating, 'comment' => $r->comment, 'photo' => $r->photo, 'created_at' => $r->created_at,
                'name' => mb_substr($r->name, 0, 1).str_repeat('•', max(1, mb_strlen($r->name) - 2)).mb_substr($r->name, -1)]),
            'related' => $related,
        ]);
    }

    public function pages(Request $request): JsonResponse
    {
        $type = $request->query('type');
        abort_unless(in_array($type, ['faq', 'terms', 'policy', 'announcement'], true), 404);

        return response()->json($this->contents($type));
    }

    public function provinces(): JsonResponse
    {
        return response()->json(DB::table('provinces as p')->leftJoin('delivery_zones as z', 'z.id', '=', 'p.delivery_zone_id')->orderBy('p.name')
            ->get(['p.id', 'p.name', 'p.name_km', 'p.delivery_days', DB::raw('coalesce(p.delivery_fee, z.base_fee, 0) as fee')]));
    }
}
