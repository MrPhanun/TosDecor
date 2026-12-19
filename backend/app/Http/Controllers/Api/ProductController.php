<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Product management (staff). A Seller's new product, price change or discount waits in the Approval center;
 * a Manager's is applied at once. Stock is never edited here — it moves through purchases, sales and adjustments.
 */
class ProductController extends Controller
{
    private function listQuery(Request $request)
    {
        $q = DB::table('products as p')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')->leftJoin('users as u', 'u.id', '=', 'p.created_by')
            ->select('p.id', 'p.name', 'p.name_km', 'p.images', 'p.status', 'p.is_kny_special', 'p.created_at', 'p.deleted_at', 'c.name as category_name', 'b.name as brand_name', 'u.name as created_by_name',
                DB::raw('(select count(*) from product_variants v where v.product_id = p.id and v.active = 1) as variant_count'),
                DB::raw('(select coalesce(sum(v.stock),0) from product_variants v where v.product_id = p.id and v.active = 1) as stock'),
                DB::raw('(select min(v.price) from product_variants v where v.product_id = p.id and v.active = 1) as min_price'),
                DB::raw('(select max(v.price) from product_variants v where v.product_id = p.id and v.active = 1) as max_price'),
                DB::raw('(select count(*) from product_variants v where v.product_id = p.id and v.active = 1 and v.stock <= v.reorder_point) as low_variants'),
                DB::raw("(select count(*) from approvals a where a.status = 'pending' and ((a.type = 'product' and a.ref_id = p.id) or (a.type in ('price_change','discount') and a.ref_id in (select id from product_variants where product_id = p.id)))) as pending_approvals"));

        $request->boolean('trashed') && Perm::can($request->user(), 'products', 'delete') ? $q->whereNotNull('p.deleted_at') : $q->whereNull('p.deleted_at');
        foreach (['status' => 'p.status', 'category_id' => 'p.category_id', 'brand_id' => 'p.brand_id'] as $param => $col) {
            if ($v = $request->query($param)) {
                $q->where($col, $v);
            }
        }
        if ($request->boolean('special')) {
            $q->where('p.is_kny_special', 1);
        }
        if ($request->boolean('low')) {
            $q->whereExists(fn ($e) => $e->from('product_variants as v')->whereColumn('v.product_id', 'p.id')->where('v.active', 1)->whereColumn('v.stock', '<=', 'v.reorder_point'));
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.name_km', 'like', $like)->orWhere('c.name', 'like', $like)
                ->orWhereExists(fn ($e) => $e->from('product_variants as v')->whereColumn('v.product_id', 'p.id')->where(fn ($x) => $x->where('v.sku', 'like', $like)->orWhere('v.barcode', $t))));
        }
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';
        match ($request->query('sort')) {
            'name' => $q->orderBy('p.name', $dir), 'stock' => $q->orderBy('stock', $dir), 'min_price' => $q->orderBy('min_price', $dir), 'created_at' => $q->orderBy('p.created_at', $dir),
            default => $q->orderByRaw("field(p.status,'pending','active','inactive','rejected'), p.id desc"),
        };

        return $q;
    }

    public function index(Request $request)
    {
        if ($request->query('export') === 'csv') {
            Perm::check($request->user(), 'products', 'export');
            $rows = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->whereNull('p.deleted_at')->orderBy('p.name')
                ->get(['p.name', 'c.name as category', 'v.size', 'v.color', 'v.sku', 'v.barcode', 'v.cost_price', 'v.price', 'v.sale_price', 'v.stock', 'v.reorder_point', 'p.status', 'p.is_kny_special']);
            Audit::log($request->user(), 'exported', 'products', null, null, null, $rows->count().' rows');

            return Csv::download('products-'.now()->format('Ymd').'.csv', ['Product', 'Category', 'Size', 'Color', 'SKU', 'Barcode', 'Cost', 'Price', 'Sale price', 'Stock', 'Reorder point', 'Status', 'KNY special'], $rows->map(fn ($r) => array_values((array) $r)));
        }
        Perm::check($request->user(), 'products', 'view');
        $page = $this->listQuery($request)->paginate(min(100, max(1, (int) $request->query('per_page', 15))));
        $page->setCollection($page->getCollection()->map(function ($p) {
            $p->image = (json_decode($p->images ?? '[]', true) ?: [null])[0];
            unset($p->images);

            return $p;
        }));

        return $page;
    }

    public function show(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'products', 'view');
        $p = DB::table('products')->find($id) ?? abort(404);
        $p->images = json_decode($p->images ?? '[]', true) ?: [];
        $variants = DB::table('product_variants')->where('product_id', $id)->orderByDesc('active')->orderBy('id')->get();
        $pending = DB::table('approvals')->where('status', 'pending')->where(fn ($q) => $q->where(fn ($a) => $a->where('type', 'product')->where('ref_id', $id))
            ->orWhere(fn ($a) => $a->whereIn('type', ['price_change', 'discount'])->whereIn('ref_id', $variants->pluck('id')->all() ?: [0])))->get(['id', 'type', 'ref_id', 'summary', 'payload']);

        return response()->json(['product' => $p, 'variants' => $variants, 'pending' => $pending]);
    }

    private function rules(?int $productId): array
    {
        $variantIds = $productId ? DB::table('product_variants')->where('product_id', $productId)->pluck('id')->all() : [];

        return [
            'name' => 'required|string|max:160', 'name_km' => 'nullable|string|max:200', 'description' => 'nullable|string|max:5000',
            'category_id' => 'required|exists:categories,id', 'brand_id' => 'nullable|exists:brands,id', 'unit_id' => 'nullable|exists:units,id',
            'images' => 'nullable|array|max:8', 'images.*' => 'string|max:255', 'is_kny_special' => 'nullable|boolean',
            'status' => 'nullable|in:active,inactive', 'confirm_duplicate' => 'nullable|boolean',
            'variants' => 'required|array|min:1|max:50',
            'variants.*.id' => ['nullable', 'integer', Rule::in($variantIds)],
            'variants.*.size' => 'nullable|string|max:40', 'variants.*.color' => 'nullable|string|max:40',
            'variants.*.sku' => 'required|string|max:60|distinct', 'variants.*.barcode' => 'nullable|string|max:60|distinct',
            'variants.*.cost_price' => 'required|numeric|min:0|max:1000000', 'variants.*.price' => 'required|numeric|min:0.01|max:1000000',
            'variants.*.sale_price' => 'nullable|numeric|min:0|max:1000000|lt:variants.*.price',
            'variants.*.stock' => 'nullable|integer|min:0|max:1000000', 'variants.*.reorder_point' => 'required|integer|min:0|max:100000', 'variants.*.active' => 'nullable|boolean',
        ];
    }

    /** SKU / barcode must be unique across all products; same product name in the same category is flagged as a likely duplicate */
    private function checkUnique(array $data, ?int $productId): void
    {
        $errors = [];
        foreach ($data['variants'] as $i => $v) {
            $clash = fn ($col, $val) => $val !== null && $val !== '' && DB::table('product_variants')->where($col, $val)->when(! empty($v['id']), fn ($q) => $q->where('id', '!=', $v['id']))->exists();
            if ($clash('sku', $v['sku'])) {
                $errors["variants.$i.sku"] = ["SKU {$v['sku']} is already used by another product."];
            }
            if ($clash('barcode', $v['barcode'] ?? null)) {
                $errors["variants.$i.barcode"] = ["Barcode {$v['barcode']} is already used by another product."];
            }
        }
        if ($errors) {
            abort(response()->json(['message' => 'Some codes are already in use.', 'errors' => $errors], 422));
        }
        if (empty($data['confirm_duplicate'])) {
            $dup = DB::table('products')->whereNull('deleted_at')->where('category_id', $data['category_id'])->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])
                ->when($productId, fn ($q) => $q->where('id', '!=', $productId))->first(['id', 'name']);
            if ($dup) {
                abort(response()->json(['message' => "A product called \"{$dup->name}\" already exists in this category.", 'duplicate' => $dup], 409));
            }
        }
    }

    private function productFields(array $d): array
    {
        return ['name' => trim($d['name']), 'name_km' => $d['name_km'] ?? null, 'description' => $d['description'] ?? null, 'category_id' => $d['category_id'],
            'brand_id' => $d['brand_id'] ?? null, 'unit_id' => $d['unit_id'] ?? null, 'images' => json_encode(array_values($d['images'] ?? [])), 'is_kny_special' => (int) ! empty($d['is_kny_special'])];
    }

    private function variantFields(array $v): array
    {
        return ['size' => $v['size'] ?? null, 'color' => $v['color'] ?? null, 'sku' => strtoupper(trim($v['sku'])), 'barcode' => ($v['barcode'] ?? '') !== '' ? trim($v['barcode']) : null,
            'cost_price' => $v['cost_price'], 'reorder_point' => $v['reorder_point'], 'active' => (int) ($v['active'] ?? true)];
    }

    public function store(Request $request): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'products', 'add');
        $data = $request->validate($this->rules(null));
        $this->checkUnique($data, null);
        $direct = Perm::can($u, 'approvals', 'edit');

        $id = DB::transaction(function () use ($data, $u, $direct) {
            $id = DB::table('products')->insertGetId($this->productFields($data) + ['status' => $direct ? ($data['status'] ?? 'active') : 'pending', 'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($data['variants'] as $v) {
                $vid = DB::table('product_variants')->insertGetId($this->variantFields($v) + ['product_id' => $id, 'price' => $v['price'], 'sale_price' => $v['sale_price'] ?? null, 'stock' => 0, 'created_at' => now(), 'updated_at' => now()]);
                if (($v['stock'] ?? 0) > 0) {
                    Stock::move($vid, (int) $v['stock'], 'initial', 'product', $id, 'Opening stock', $u);
                }
            }
            if (! $direct) {
                Approvals::request('product', $id, 'New product: '.$data['name'].' ('.count($data['variants']).' variant'.(count($data['variants']) > 1 ? 's' : '').')', [], $u);
            }

            return $id;
        });
        Audit::log($u, 'created', 'products', $id, null, $this->productFields($data) + ['variants' => count($data['variants'])]);

        return response()->json(['id' => $id, 'status' => DB::table('products')->where('id', $id)->value('status'), 'pending_approval' => ! $direct], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'products', 'edit');
        $product = DB::table('products')->whereNull('deleted_at')->find($id) ?? abort(404);
        $data = $request->validate($this->rules($id));
        $this->checkUnique($data, $id);
        $direct = Perm::can($u, 'approvals', 'edit');
        $requests = 0;

        DB::transaction(function () use ($data, $u, $id, $product, $direct, &$requests) {
            $fields = $this->productFields($data);
            if ($direct && isset($data['status']) && in_array($product->status, ['active', 'inactive'], true)) {
                $fields['status'] = $data['status'];
            }
            if ($product->status === 'rejected') {                 // edited after rejection -> ask again
                $fields['status'] = $direct ? 'active' : 'pending';
            }
            DB::table('products')->where('id', $id)->update($fields + ['updated_at' => now()]);
            if ($product->status === 'rejected' && ! $direct) {
                Approvals::request('product', $id, 'Updated product (was rejected): '.$data['name'], [], $u);
            }

            $kept = [];
            foreach ($data['variants'] as $v) {
                if (empty($v['id'])) {
                    $vid = DB::table('product_variants')->insertGetId($this->variantFields($v) + ['product_id' => $id, 'price' => $v['price'], 'sale_price' => $direct ? ($v['sale_price'] ?? null) : null, 'stock' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    if (($v['stock'] ?? 0) > 0) {
                        Stock::move($vid, (int) $v['stock'], 'initial', 'product', $id, 'Opening stock (new variant)', $u);
                    }
                    if (! $direct && ($v['sale_price'] ?? null) !== null) {
                        Approvals::request('discount', $vid, "{$data['name']} ({$v['sku']}): sale price \${$v['sale_price']}", ['sale_price' => $v['sale_price'], 'old' => null], $u);
                        $requests++;
                    }
                    $kept[] = $vid;

                    continue;
                }
                $old = DB::table('product_variants')->find($v['id']);
                DB::table('product_variants')->where('id', $old->id)->update($this->variantFields($v) + ['updated_at' => now()]);
                $kept[] = $old->id;

                if ((float) $v['price'] !== (float) $old->price) {
                    Approvals::request('price_change', $old->id, "{$data['name']} ({$old->sku}): price \${$old->price} → \${$v['price']}", ['price' => (float) $v['price'], 'old' => (float) $old->price], $u);
                    $requests += $direct ? 0 : 1;
                }
                $newSale = ($v['sale_price'] ?? null) === null || $v['sale_price'] === '' ? null : (float) $v['sale_price'];
                $oldSale = $old->sale_price === null ? null : (float) $old->sale_price;
                if ($newSale !== $oldSale) {
                    Approvals::request('discount', $old->id, "{$data['name']} ({$old->sku}): ".($newSale === null ? 'remove sale price' : 'sale price $'.number_format($newSale, 2)), ['sale_price' => $newSale, 'old' => $oldSale], $u);
                    $requests += $direct ? 0 : 1;
                }
            }
            // variants left out of the form are switched off (kept for order history)
            DB::table('product_variants')->where('product_id', $id)->whereNotIn('id', $kept ?: [0])->update(['active' => 0, 'updated_at' => now()]);
        });
        Audit::log($u, 'updated', 'products', $id, (array) $product, (array) DB::table('products')->find($id));

        return response()->json(['id' => $id, 'pending_requests' => $requests]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'products', 'delete');
        $old = DB::table('products')->whereNull('deleted_at')->find($id) ?? abort(404);
        DB::table('products')->where('id', $id)->update(['deleted_at' => now()]);
        DB::table('cart_items')->whereIn('variant_id', DB::table('product_variants')->where('product_id', $id)->pluck('id'))->delete();
        Audit::log($request->user(), 'deleted', 'products', $id, $old);

        return response()->json(null, 204);
    }

    public function restore(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'products', 'delete');
        DB::table('products')->whereNotNull('deleted_at')->find($id) ?? abort(404);
        DB::table('products')->where('id', $id)->update(['deleted_at' => null]);
        Audit::log($request->user(), 'restored', 'products', $id);

        return response()->json(['ok' => true]);
    }

    /** variants for pickers (stock requests, adjustments, purchase orders, POS search) */
    public function variants(Request $request): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $t = trim((string) $request->query('q', ''));
        $q = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->whereNull('p.deleted_at')->where('v.active', 1)
            ->when($request->boolean('sellable'), fn ($q) => $q->where('p.status', 'active'));
        if ($t !== '') {
            $like = '%'.addcslashes($t, '%_\\').'%';
            $q->where(fn ($w) => $w->where('p.name', 'like', $like)->orWhere('p.name_km', 'like', $like)->orWhere('v.sku', 'like', $like)->orWhere('v.barcode', $t));
        }
        if ($request->boolean('low')) {
            $q->whereColumn('v.stock', '<=', 'v.reorder_point');
        }
        if ($id = (int) $request->query('id')) {
            $q->where('v.id', $id);
        }

        return response()->json($q->orderBy('p.name')->limit(30)->get(['v.id', 'v.sku', 'v.barcode', 'v.size', 'v.color', 'v.stock', 'v.cost_price', 'v.price', 'v.sale_price', 'v.reorder_point', 'p.id as product_id', 'p.name', 'p.category_id', 'p.images'])
            ->map(function ($v) {
                $price = Pricing::variant($v);

                return ['id' => $v->id, 'label' => $v->name.' — '.Pricing::variantName($v)." ({$v->sku})", 'name' => $v->name, 'variant' => Pricing::variantName($v), 'sku' => $v->sku, 'barcode' => $v->barcode,
                    'stock' => $v->stock, 'reorder_point' => $v->reorder_point, 'cost_price' => (float) $v->cost_price, 'price' => $price['unit'], 'list_price' => $price['list'],
                    'image' => (json_decode($v->images ?? '[]', true) ?: [null])[0]];
            }));
    }
}
