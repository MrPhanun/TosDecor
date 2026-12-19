<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Csv;
use App\Support\Numbers;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Purchase orders, goods receiving (stock in, cost updated) and payments to suppliers. */
class PurchaseController extends Controller
{
    public function index(Request $request)
    {
        $export = $request->query('export') === 'csv';
        Perm::check($request->user(), 'purchase-orders', $export ? 'export' : 'view');
        $q = DB::table('purchase_orders as x')->join('suppliers as s', 's.id', '=', 'x.supplier_id')->leftJoin('users as u', 'u.id', '=', 'x.created_by')
            ->select('x.*', 's.name as supplier_name', 'u.name as created_by_name', DB::raw('(select count(*) from purchase_items i where i.purchase_order_id = x.id) as line_count'))->orderByDesc('x.id');
        foreach (['status' => 'x.status', 'supplier_id' => 'x.supplier_id'] as $p => $c) {
            if ($v = $request->query($p)) {
                $q->where($c, $v);
            }
        }
        if (($t = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('x.po_number', 'like', "%$t%")->orWhere('s.name', 'like', "%$t%"));
        }
        if ($export) {
            return Csv::download('purchase-orders-'.now()->format('Ymd').'.csv', ['PO', 'Supplier', 'Status', 'Order date', 'Expected', 'Total', 'Paid', 'Balance'],
                $q->get()->map(fn ($r) => [$r->po_number, $r->supplier_name, $r->status, $r->order_date, $r->expected_date, $r->total, $r->paid_amount, $r->total - $r->paid_amount]));
        }

        return $q->paginate(15);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'view');
        $po = DB::table('purchase_orders as x')->join('suppliers as s', 's.id', '=', 'x.supplier_id')->where('x.id', $id)
            ->first(['x.*', 's.name as supplier_name', 's.phone as supplier_phone', 's.email as supplier_email', 's.address as supplier_address', 's.contact_person']) ?? abort(404);
        $items = DB::table('purchase_items as i')->join('product_variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('i.purchase_order_id', $id)->get(['i.*', 'v.sku', 'v.size', 'v.color', 'v.stock', 'p.name as product_name'])
            ->map(fn ($i) => (array) $i + ['variant_name' => Pricing::variantName($i)]);

        return response()->json(['po' => $po, 'items' => $items]);
    }

    private function rules(): array
    {
        return [
            'supplier_id' => 'required|exists:suppliers,id', 'order_date' => 'required|date', 'expected_date' => 'nullable|date|after_or_equal:order_date', 'notes' => 'nullable|string|max:255',
            'status' => 'required|in:draft,ordered', 'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'required|distinct|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1|max:100000', 'items.*.unit_cost' => 'required|numeric|min:0|max:1000000',
        ];
    }

    private function saveItems(int $poId, array $items): float
    {
        DB::table('purchase_items')->where('purchase_order_id', $poId)->delete();
        $total = 0;
        foreach ($items as $i) {
            $line = round($i['quantity'] * $i['unit_cost'], 2);
            $total += $line;
            DB::table('purchase_items')->insert(['purchase_order_id' => $poId, 'variant_id' => $i['variant_id'], 'quantity' => $i['quantity'], 'unit_cost' => $i['unit_cost'], 'line_total' => $line]);
        }

        return round($total, 2);
    }

    public function store(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'add');
        $d = $request->validate($this->rules());
        $id = DB::transaction(function () use ($d, $request) {
            $id = DB::table('purchase_orders')->insertGetId(['po_number' => Numbers::next('PO'), 'supplier_id' => $d['supplier_id'], 'status' => $d['status'], 'order_date' => $d['order_date'],
                'expected_date' => $d['expected_date'] ?? null, 'notes' => $d['notes'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('purchase_orders')->where('id', $id)->update(['total' => $this->saveItems($id, $d['items'])]);
            // stock requests for these items are now on order
            DB::table('stock_requests')->whereIn('variant_id', array_column($d['items'], 'variant_id'))->whereIn('status', ['pending', 'approved'])->update(['status' => 'ordered', 'decided_by' => $request->user()->id, 'updated_at' => now()]);

            return $id;
        });
        Audit::log($request->user(), 'created', 'purchase-orders', $id, null, DB::table('purchase_orders')->find($id));

        return response()->json(['id' => $id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'edit');
        $po = DB::table('purchase_orders')->find($id) ?? abort(404);
        abort_unless(in_array($po->status, ['draft', 'ordered'], true) && ! DB::table('purchase_items')->where('purchase_order_id', $id)->where('received_qty', '>', 0)->exists(), 422, 'Goods were already received; this purchase order can no longer be edited.');
        $d = $request->validate($this->rules());
        DB::transaction(function () use ($id, $d) {
            DB::table('purchase_orders')->where('id', $id)->update(['supplier_id' => $d['supplier_id'], 'status' => $d['status'], 'order_date' => $d['order_date'], 'expected_date' => $d['expected_date'] ?? null,
                'notes' => $d['notes'] ?? null, 'total' => $this->saveItems($id, $d['items']), 'updated_at' => now()]);
        });
        Audit::log($request->user(), 'updated', 'purchase-orders', $id, $po, DB::table('purchase_orders')->find($id));

        return response()->json(['id' => $id]);
    }

    /** goods receiving: quantities that arrived now (partial deliveries allowed); stock goes up and the variant cost follows the purchase cost */
    public function receive(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'edit');
        $d = $request->validate(['items' => 'required|array', 'items.*.id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:0|max:100000', 'note' => 'nullable|string|max:255']);

        DB::transaction(function () use ($id, $d, $request) {
            $po = DB::table('purchase_orders')->lockForUpdate()->find($id) ?? abort(404);
            abort_unless(in_array($po->status, ['ordered', 'partial'], true), 422, 'Only ordered purchase orders can be received.');
            $any = false;
            foreach ($d['items'] as $row) {
                $item = DB::table('purchase_items')->where('purchase_order_id', $id)->where('id', $row['id'])->lockForUpdate()->first() ?? abort(422, 'Unknown line on this purchase order.');
                $qty = (int) $row['quantity'];
                if ($qty === 0) {
                    continue;
                }
                abort_if($qty > $item->quantity - $item->received_qty, 422, 'You are receiving more than was ordered.');
                DB::table('purchase_items')->where('id', $item->id)->increment('received_qty', $qty);
                Stock::move($item->variant_id, $qty, 'purchase', 'purchase_order', $id, $po->po_number.(! empty($d['note']) ? ' — '.$d['note'] : ''), $request->user());
                DB::table('product_variants')->where('id', $item->variant_id)->update(['cost_price' => $item->unit_cost]);
                $any = true;
            }
            abort_unless($any, 422, 'Enter the quantity received for at least one line.');
            $open = DB::table('purchase_items')->where('purchase_order_id', $id)->whereColumn('received_qty', '<', 'quantity')->exists();
            DB::table('purchase_orders')->where('id', $id)->update(['status' => $open ? 'partial' : 'received', 'updated_at' => now()]);
        });
        Audit::log($request->user(), 'received', 'purchase-orders', $id, null, ['lines' => $d['items']]);

        return response()->json(['status' => DB::table('purchase_orders')->where('id', $id)->value('status')]);
    }

    public function pay(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'edit');
        $po = DB::table('purchase_orders')->find($id) ?? abort(404);
        $due = round($po->total - $po->paid_amount, 2);
        $amount = (float) $request->validate(['amount' => "required|numeric|min:0.01|max:{$due}"])['amount'];
        DB::table('purchase_orders')->where('id', $id)->update(['paid_amount' => DB::raw('paid_amount + '.round($amount, 2)), 'updated_at' => now()]);
        Audit::log($request->user(), 'paid', 'purchase-orders', $id, ['paid_amount' => $po->paid_amount], ['paid_amount' => $po->paid_amount + $amount]);

        return response()->json(['paid_amount' => DB::table('purchase_orders')->where('id', $id)->value('paid_amount')]);
    }

    public function setStatus(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'edit');
        $status = $request->validate(['status' => 'required|in:ordered,cancelled'])['status'];
        $po = DB::table('purchase_orders')->find($id) ?? abort(404);
        abort_if($status === 'cancelled' && ! in_array($po->status, ['draft', 'ordered'], true), 422, 'Received orders cannot be cancelled.');
        abort_if($status === 'ordered' && $po->status !== 'draft', 422, 'Only a draft can be sent to the supplier.');
        DB::table('purchase_orders')->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
        Audit::log($request->user(), $status, 'purchase-orders', $id, ['status' => $po->status], ['status' => $status]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'purchase-orders', 'delete');
        $po = DB::table('purchase_orders')->find($id) ?? abort(404);
        abort_unless($po->status === 'draft', 422, 'Only drafts can be deleted. Cancel the order instead.');
        DB::table('purchase_orders')->where('id', $id)->delete();
        Audit::log($request->user(), 'deleted', 'purchase-orders', $id, $po);

        return response()->json(null, 204);
    }
}
