<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Declarative CRUD resources served by GenericController.
 *
 *  module                     : permission module (Perm::modules), defaults to the key. 'owner' => true = client's own rows instead
 *  allow                      : hard limit on actions (view, add, edit, delete, export) whatever the role matrix says
 *  table / alias / query      : base query (with joins)
 *  search / filters / custom_filters / sortable : ?q=, ?param=, ?sort=
 *  scope(q, user)             : row-level restriction
 *  rules(row, user)           : validation;  check(data, user, row) : extra checks
 *  defaults(user, data, row)  : server-side fields;  after(event, row, user, old) : side effects
 *  present(row)               : output shape;  soft : soft delete + restore;  export : CSV columns
 */
class Registry
{
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    public static function all(): array
    {
        static $defs;

        return $defs ??= self::build();
    }

    private static function build(): array
    {
        $bool = 'nullable|boolean';
        $money = 'required|numeric|min:0|max:10000000';
        $ownerScope = fn ($q, User $u) => $q->where('x.user_id', $u->id);

        return [
            /* ============================ Master data ============================ */
            'categories' => [
                'table' => 'categories', 'soft' => true, 'order' => 'x.sort, x.name',
                'query' => fn () => DB::table('categories as x')->leftJoin('categories as p', 'p.id', '=', 'x.parent_id')
                    ->select('x.*', 'p.name as parent_name', DB::raw('(select count(*) from products pr where pr.category_id = x.id and pr.deleted_at is null) as product_count')),
                'search' => ['x.name', 'x.name_km'], 'sortable' => ['name' => 'x.name', 'sort' => 'x.sort', 'product_count' => 'product_count'],
                'rules' => fn ($row) => [
                    'name' => ['required', 'string', 'max:80', Rule::unique('categories', 'name')->ignore($row->id ?? null)->whereNull('deleted_at')],
                    'name_km' => 'nullable|string|max:120', 'parent_id' => ['nullable', 'exists:categories,id', Rule::notIn([$row->id ?? 0])],
                    'image' => 'nullable|string|max:255', 'sort' => 'nullable|integer|min:0|max:999',
                ],
                'defaults' => fn (User $u, array $d) => ['sort' => $d['sort'] ?? 0],
            ],

            'brands' => [
                'table' => 'brands', 'soft' => true, 'order' => 'x.name', 'search' => ['x.name', 'x.country'],
                'rules' => fn ($row) => ['name' => ['required', 'string', 'max:80', Rule::unique('brands', 'name')->ignore($row->id ?? null)], 'country' => 'nullable|string|max:60'],
            ],

            'units' => [
                'table' => 'units', 'order' => 'x.name', 'search' => ['x.name', 'x.short'],
                'rules' => fn ($row) => ['name' => ['required', 'string', 'max:40', Rule::unique('units', 'name')->ignore($row->id ?? null)], 'short' => 'required|string|max:12'],
            ],

            'delivery-zones' => [
                'table' => 'delivery_zones', 'order' => 'x.base_fee, x.name', 'search' => ['x.name'],
                'query' => fn () => DB::table('delivery_zones as x')->select('x.*', DB::raw('(select count(*) from provinces p where p.delivery_zone_id = x.id) as province_count')),
                'rules' => fn ($row) => ['name' => ['required', 'string', 'max:60', Rule::unique('delivery_zones', 'name')->ignore($row->id ?? null)], 'base_fee' => $money, 'notes' => 'nullable|string|max:255'],
            ],

            'provinces' => [
                'table' => 'provinces', 'order' => 'x.name', 'per_page' => 25,
                'query' => fn () => DB::table('provinces as x')->leftJoin('delivery_zones as z', 'z.id', '=', 'x.delivery_zone_id')
                    ->select('x.*', 'z.name as zone_name', DB::raw('coalesce(x.delivery_fee, z.base_fee, 0) as effective_fee')),
                'search' => ['x.name', 'x.name_km', 'z.name'], 'filters' => ['delivery_zone_id' => 'x.delivery_zone_id'], 'sortable' => ['name' => 'x.name', 'effective_fee' => 'effective_fee'],
                'rules' => fn ($row) => [
                    'name' => ['required', 'string', 'max:60', Rule::unique('provinces', 'name')->ignore($row->id ?? null)], 'name_km' => 'nullable|string|max:80',
                    'delivery_zone_id' => 'nullable|exists:delivery_zones,id', 'delivery_fee' => 'nullable|numeric|min:0|max:1000', 'delivery_days' => 'required|integer|between:0,30',
                ],
            ],

            'payment-methods' => [
                'table' => 'payment_methods', 'order' => 'x.sort, x.id', 'search' => ['x.name', 'x.code'], 'allow' => ['view', 'edit', 'export'],
                'rules' => fn ($row) => ['name' => 'required|string|max:60', 'name_km' => 'nullable|string|max:80', 'is_online' => $bool, 'pos' => $bool, 'active' => $bool, 'sort' => 'nullable|integer|min:0|max:99'],
            ],

            'couriers' => [
                'table' => 'couriers', 'order' => 'x.name', 'search' => ['x.name', 'x.company', 'x.phone'],
                'rules' => fn ($row) => ['name' => 'required|string|max:80', 'company' => 'nullable|string|max:80', 'phone' => 'nullable|string|max:30', 'tracking_url' => 'nullable|url|max:255', 'active' => $bool],
            ],

            /* ============================ Content ============================ */
            'contents' => [
                'table' => 'contents', 'order' => 'x.type, x.sort, x.id desc', 'search' => ['x.title', 'x.title_km', 'x.body'], 'filters' => ['type' => 'x.type'],
                'rules' => fn ($row) => [
                    'type' => 'required|in:banner,announcement,faq,terms,policy', 'title' => 'required|string|max:160', 'title_km' => 'nullable|string|max:200',
                    'body' => 'nullable|string|max:20000', 'body_km' => 'nullable|string|max:20000', 'image' => 'nullable|string|max:255', 'link' => 'nullable|string|max:255',
                    'season_only' => $bool, 'sort' => 'nullable|integer|min:0|max:999', 'active' => $bool,
                ],
                'defaults' => fn (User $u, array $d) => ['sort' => $d['sort'] ?? 0],
            ],

            /* ============================ Suppliers ============================ */
            'suppliers' => [
                'table' => 'suppliers', 'soft' => true, 'order' => 'x.name',
                'query' => fn () => DB::table('suppliers as x')->select('x.*',
                    DB::raw("(select coalesce(sum(po.total - po.paid_amount),0) from purchase_orders po where po.supplier_id = x.id and po.status in ('ordered','partial','received')) as balance"),
                    DB::raw("(select count(*) from purchase_orders po where po.supplier_id = x.id) as po_count")),
                'search' => ['x.name', 'x.contact_person', 'x.phone', 'x.email'], 'sortable' => ['name' => 'x.name', 'balance' => 'balance'],
                'rules' => fn ($row) => [
                    'name' => ['required', 'string', 'max:120', Rule::unique('suppliers', 'name')->ignore($row->id ?? null)->whereNull('deleted_at')],
                    'contact_person' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:120', 'address' => 'nullable|string|max:255', 'notes' => 'nullable|string|max:255',
                ],
                'export' => ['Supplier' => 'name', 'Contact' => 'contact_person', 'Phone' => 'phone', 'Email' => 'email', 'Balance (USD)' => 'balance'],
            ],

            /* ============================ Pricing & promotions ============================ */
            'coupons' => [
                'table' => 'coupons', 'soft' => true, 'search' => ['x.code'], 'filters' => ['type' => 'x.type'],
                'sortable' => ['code' => 'x.code', 'used_count' => 'x.used_count', 'ends_at' => 'x.ends_at'],
                'rules' => fn ($row) => [
                    'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($row->id ?? null)],
                    'type' => 'required|in:percent,fixed', 'value' => ['required', 'numeric', 'min:0.01', request('type') === 'percent' ? 'max:100' : 'max:100000'],
                    'min_order' => 'nullable|numeric|min:0', 'max_uses' => 'nullable|integer|min:1', 'starts_at' => 'nullable|date', 'ends_at' => 'nullable|date|after_or_equal:starts_at', 'active' => $bool,
                ],
                'defaults' => fn (User $u, array $d) => ['code' => strtoupper($d['code']), 'min_order' => $d['min_order'] ?? 0],
            ],

            'promotions' => [
                'table' => 'promotions', 'order' => 'x.starts_at desc',
                'query' => fn () => DB::table('promotions as x')->leftJoin('categories as c', 'c.id', '=', 'x.category_id')
                    ->select('x.*', 'c.name as category_name', DB::raw('(x.active = 1 and x.starts_at <= now() and x.ends_at >= now()) as running')),
                'search' => ['x.name'], 'filters' => ['type' => 'x.type'],
                'rules' => fn ($row) => [
                    'name' => 'required|string|max:120', 'type' => 'required|in:season,flash,bundle', 'discount_type' => 'required|in:percent,fixed',
                    'value' => ['required', 'numeric', 'min:0.01', request('discount_type') === 'percent' ? 'max:100' : 'max:100000'],
                    'category_id' => 'nullable|exists:categories,id', 'product_ids' => [request('type') === 'season' ? 'nullable' : 'required', 'array', request('type') === 'bundle' ? 'min:2' : 'min:1'],
                    'product_ids.*' => 'integer|exists:products,id', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at', 'active' => $bool,
                ],
                'defaults' => fn (User $u, array $d) => ['product_ids' => isset($d['product_ids']) ? json_encode(array_map('intval', $d['product_ids'])) : null, 'category_id' => ($d['type'] ?? '') === 'season' ? ($d['category_id'] ?? null) : null],
                'present' => function ($r) {
                    $row = (array) $r;
                    $row['product_ids'] = json_decode($r->product_ids ?? '[]', true) ?: [];
                    $row['product_names'] = $row['product_ids'] ? DB::table('products')->whereIn('id', $row['product_ids'])->pluck('name')->all() : [];
                    $row['running'] = (bool) $r->running;

                    return $row;
                },
            ],

            /* ============================ Inventory ============================ */
            'stock-movements' => [
                'table' => 'stock_movements', 'module' => 'inventory', 'allow' => ['view', 'export'], 'per_page' => 25, 'order' => 'x.id desc',
                'query' => fn () => DB::table('stock_movements as x')->join('product_variants as v', 'v.id', '=', 'x.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('users as u', 'u.id', '=', 'x.user_id')
                    ->select('x.*', 'v.sku', 'v.size', 'v.color', 'p.name as product_name', 'u.name as user_name'),
                'search' => ['p.name', 'v.sku', 'x.note'], 'filters' => ['type' => 'x.type', 'variant_id' => 'x.variant_id'],
                'custom_filters' => ['date' => fn ($q, $v) => $q->whereDate('x.created_at', $v)],
                'export' => ['Date' => 'created_at', 'Product' => 'product_name', 'SKU' => 'sku', 'Type' => 'type', 'Quantity' => 'quantity', 'Balance' => 'balance_after', 'Note' => 'note', 'By' => 'user_name'],
            ],

            'stock-adjustments' => [
                'table' => 'stock_adjustments', 'allow' => ['view', 'add', 'export'], 'order' => 'x.id desc',
                'query' => fn () => DB::table('stock_adjustments as x')->join('product_variants as v', 'v.id', '=', 'x.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                    ->leftJoin('users as r', 'r.id', '=', 'x.requested_by')->leftJoin('users as a', 'a.id', '=', 'x.approved_by')
                    ->select('x.*', 'v.sku', 'p.name as product_name', 'v.stock as current_stock', 'r.name as requested_by_name', 'a.name as approved_by_name'),
                'search' => ['p.name', 'v.sku', 'x.note'], 'filters' => ['status' => 'x.status', 'reason' => 'x.reason'],
                'rules' => fn ($row) => [
                    'variant_id' => 'required|exists:product_variants,id', 'reason' => 'required|in:damaged,lost,count,found,other',
                    'counted_qty' => 'required_if:reason,count|nullable|integer|min:0|max:1000000', 'quantity' => 'required_unless:reason,count|nullable|integer|min:1|max:1000000', 'note' => 'nullable|string|max:255',
                ],
                'defaults' => function (User $u, array $d) {
                    $stock = (int) DB::table('product_variants')->where('id', $d['variant_id'])->value('stock');
                    $change = match ($d['reason']) {
                        'count' => (int) $d['counted_qty'] - $stock,
                        'found' => (int) $d['quantity'],
                        'other' => -(int) $d['quantity'],
                        default => -(int) $d['quantity'],              // damaged, lost
                    };
                    abort_if($change === 0, 422, 'The counted quantity matches the system stock — nothing to adjust.');

                    return ['system_qty' => $stock, 'quantity_change' => $change, 'requested_by' => $u->id, 'status' => 'pending', 'counted_qty' => null, 'quantity' => null];
                },
                'strip' => ['counted_qty', 'quantity'],
                'after' => function (string $event, $row, User $u) {
                    if ($event === 'created') {
                        $name = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $row->variant_id)->value(DB::raw("concat(p.name,' (',v.sku,')')"));
                        Approvals::request('stock_adjustment', $row->id, sprintf('%s: %s%d (%s)', $name, $row->quantity_change > 0 ? '+' : '', $row->quantity_change, $row->reason), ['variant_id' => $row->variant_id, 'change' => $row->quantity_change], $u);
                    }
                },
            ],

            'stock-requests' => [
                'table' => 'stock_requests', 'order' => 'x.id desc',
                'query' => fn () => DB::table('stock_requests as x')->join('product_variants as v', 'v.id', '=', 'x.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                    ->leftJoin('users as r', 'r.id', '=', 'x.requested_by')->leftJoin('users as d', 'd.id', '=', 'x.decided_by')
                    ->select('x.*', 'v.sku', 'v.stock', 'v.reorder_point', 'p.name as product_name', 'r.name as requested_by_name', 'd.name as decided_by_name'),
                'search' => ['p.name', 'v.sku', 'x.note'], 'filters' => ['status' => 'x.status'],
                'scope' => fn ($q, User $u) => Perm::can($u, 'stock-requests', 'edit') ? null : $q->where('x.requested_by', $u->id),
                'rules' => fn ($row, User $u) => [
                    'variant_id' => [$row ? 'sometimes' : 'required', 'exists:product_variants,id'], 'quantity' => [$row ? 'sometimes' : 'required', 'integer', 'min:1', 'max:100000'],
                    'note' => 'nullable|string|max:255', 'status' => [$row ? 'required' : 'prohibited', 'in:pending,approved,ordered,rejected'], 'decision_note' => 'nullable|string|max:255',
                ],
                'defaults' => fn (User $u, array $d, $row) => $row ? ['decided_by' => $u->id] : ['requested_by' => $u->id, 'status' => 'pending'],
                'after' => function (string $event, $row, User $u) {
                    if ($event === 'created') {
                        Notify::roles([Perm::M], 'stock', 'Stock request', DB::table('product_variants')->where('id', $row->variant_id)->value('sku')." × {$row->quantity}".($row->note ? " — {$row->note}" : ''), '#/stock-requests');
                    } elseif ($event === 'updated' && $row->requested_by && $row->requested_by !== $u->id) {
                        Notify::user($row->requested_by, 'stock', 'Stock request '.$row->status, $row->decision_note, '#/stock-requests');
                    }
                },
            ],

            /* ============================ Sales ============================ */
            'approvals' => [
                'table' => 'approvals', 'allow' => ['view', 'export'], 'order' => "field(x.status,'pending','approved','rejected'), x.id desc",
                'query' => fn () => DB::table('approvals as x')->leftJoin('users as r', 'r.id', '=', 'x.requested_by')->leftJoin('users as d', 'd.id', '=', 'x.decided_by')
                    ->select('x.*', 'r.name as requested_by_name', 'r.role as requested_by_role', 'd.name as decided_by_name'),
                'search' => ['x.summary', 'r.name'], 'filters' => ['status' => 'x.status', 'type' => 'x.type'],
                'present' => fn ($r) => array_merge((array) $r, ['payload' => json_decode($r->payload ?? '{}', true)]),
            ],

            'returns' => [
                'table' => 'returns', 'allow' => ['view', 'export'], 'order' => "field(x.status,'requested','received','refund_requested','refunded','rejected'), x.id desc",
                'query' => fn () => DB::table('returns as x')->join('orders as o', 'o.id', '=', 'x.order_id')->leftJoin('order_items as i', 'i.id', '=', 'x.order_item_id')->leftJoin('users as c', 'c.id', '=', 'x.customer_id')
                    ->select('x.*', 'o.order_no', 'o.status as order_status', 'o.seller_id', 'o.payment_method', 'i.product_name', 'i.variant_name', 'i.unit_price', 'c.name as customer_name'),
                'search' => ['x.return_no', 'o.order_no', 'i.product_name', 'c.name', 'x.reason'], 'filters' => ['status' => 'x.status', 'kind' => 'x.kind'],
            ],

            'cash-closings' => [
                'table' => 'cash_closings', 'allow' => ['view', 'export'], 'order' => 'x.date desc, x.id desc',
                'query' => fn () => DB::table('cash_closings as x')->join('users as s', 's.id', '=', 'x.seller_id')->select('x.*', 's.name as seller_name'),
                'search' => ['s.name', 'x.note'], 'filters' => ['seller_id' => 'x.seller_id', 'date' => 'x.date'],
                'scope' => fn ($q, User $u) => Perm::can($u, 'cash-closings', 'export') ? null : $q->where('x.seller_id', $u->id),
                'export' => ['Date' => 'date', 'Seller' => 'seller_name', 'Opening float' => 'opening_float', 'Cash sales' => 'cash_sales', 'Expected' => 'expected_cash', 'Counted' => 'counted_cash', 'Difference' => 'difference', 'Note' => 'note'],
            ],

            'reviews' => [
                'table' => 'reviews', 'allow' => ['view', 'edit', 'delete', 'export'], 'order' => 'x.id desc',
                'query' => fn () => DB::table('reviews as x')->join('products as p', 'p.id', '=', 'x.product_id')->join('users as u', 'u.id', '=', 'x.user_id')
                    ->select('x.*', 'p.name as product_name', 'u.name as user_name'),
                'search' => ['p.name', 'u.name', 'x.comment'], 'filters' => ['status' => 'x.status', 'rating' => 'x.rating'],
                'rules' => fn ($row) => ['status' => 'required|in:visible,hidden'],
            ],

            'customers' => [
                'table' => 'users', 'allow' => ['view', 'export'], 'order' => 'x.id desc',
                'query' => fn () => DB::table('users as x')->where('x.role', 'client')->whereNull('x.deleted_at')
                    ->select('x.id', 'x.name', 'x.email', 'x.phone', 'x.status', 'x.email_verified_at', 'x.phone_verified_at', 'x.created_at', 'x.last_login_at',
                        DB::raw("(select count(*) from orders o where o.customer_id = x.id and o.status not in ('cancelled')) as order_count"),
                        DB::raw("(select coalesce(sum(o.total),0) from orders o where o.customer_id = x.id and o.status not in ('cancelled','returned')) as total_spent"),
                        DB::raw('(select coalesce(sum(l.points),0) from loyalty_points l where l.user_id = x.id) as points')),
                'search' => ['x.name', 'x.email', 'x.phone'], 'sortable' => ['name' => 'x.name', 'total_spent' => 'total_spent', 'order_count' => 'order_count', 'created_at' => 'x.created_at'],
                'export' => ['Name' => 'name', 'Email' => 'email', 'Phone' => 'phone', 'Orders' => 'order_count', 'Total spent (USD)' => 'total_spent', 'Points' => 'points', 'Joined' => 'created_at'],
            ],

            /* ============================ Administration ============================ */
            'audit-logs' => [
                'table' => 'audit_logs', 'allow' => ['view', 'export'], 'per_page' => 25, 'order' => 'x.id desc',
                'query' => fn () => DB::table('audit_logs as x')->leftJoin('users as u', 'u.id', '=', 'x.user_id')->select('x.*', 'u.name as user_name', 'u.role as user_role'),
                'search' => ['x.entity', 'x.action', 'x.description', 'u.name', 'x.ip'], 'filters' => ['action' => 'x.action', 'entity' => 'x.entity', 'user_id' => 'x.user_id'],
                'custom_filters' => ['date' => fn ($q, $v) => $q->whereDate('x.created_at', $v)],
                'present' => fn ($r) => array_merge((array) $r, ['old_values' => json_decode($r->old_values ?? 'null', true), 'new_values' => json_decode($r->new_values ?? 'null', true)]),
                'export' => ['Time' => 'created_at', 'User' => 'user_name', 'Action' => 'action', 'Entity' => 'entity', 'ID' => 'entity_id', 'Description' => 'description', 'Old' => 'old_values', 'New' => 'new_values', 'IP' => 'ip'],
            ],

            /* ============================ Client's own records ============================ */
            'addresses' => [
                'table' => 'addresses', 'owner' => true, 'order' => 'x.is_default desc, x.id',
                'query' => fn () => DB::table('addresses as x')->join('provinces as p', 'p.id', '=', 'x.province_id')->select('x.*', 'p.name as province_name', 'p.name_km as province_name_km'),
                'scope' => $ownerScope,
                'rules' => fn ($row) => [
                    'label' => 'required|string|max:40', 'recipient' => 'required|string|max:120', 'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+ ()-]{6,30}$/'],
                    'province_id' => 'required|exists:provinces,id', 'address_line' => 'required|string|max:255', 'is_default' => $bool,
                ],
                'defaults' => fn (User $u, array $d, $row) => ($row ? [] : ['user_id' => $u->id]) + ['is_default' => ! empty($d['is_default']) || ! DB::table('addresses')->where('user_id', $u->id)->where('id', '!=', $row->id ?? 0)->exists()],
                'after' => function (string $event, $row) {
                    if ($event !== 'deleted' && $row->is_default) {
                        DB::table('addresses')->where('user_id', $row->user_id)->where('id', '!=', $row->id)->update(['is_default' => 0]);
                    }
                },
            ],

            'loyalty' => [
                'table' => 'loyalty_points', 'owner' => true, 'allow' => ['view'], 'order' => 'x.id desc',
                'query' => fn () => DB::table('loyalty_points as x')->leftJoin('orders as o', 'o.id', '=', 'x.order_id')->select('x.*', 'o.order_no'),
                'scope' => $ownerScope,
            ],
        ];
    }
}
