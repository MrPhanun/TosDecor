<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Orders;
use App\Support\Perm;
use App\Support\Pricing;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Data for numbered documents. The browser lays them out for printing and "Save as PDF"
 * (browser PDF keeps Khmer script shaping correct, which server-side PDF libraries do not).
 *   invoice / receipt / packing-slip / delivery-note : order id     purchase-order : PO id
 */
class DocumentController extends Controller
{
    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $u = $request->user();
        $shop = Settings::public();

        if ($type === 'purchase-order') {
            Perm::check($u, 'purchase-orders', 'view');
            $data = app(PurchaseController::class)->show($request, $id)->getData(true);

            return response()->json(['type' => $type, 'shop' => $shop] + $data);
        }
        abort_unless(in_array($type, ['invoice', 'receipt', 'packing-slip', 'delivery-note'], true), 404);

        $order = DB::table('orders')->find($id) ?? abort(404);
        if ($u->role === Perm::C) {
            abort_unless($order->customer_id === $u->id && in_array($type, ['invoice', 'receipt'], true), 404);
        } else {
            Perm::check($u, 'orders', 'view');
            abort_unless(Perm::can($u, 'order-control', 'view') || $order->seller_id === $u->id || ($order->seller_id === null && $order->status === 'pending'), 404);
        }
        $d = Orders::detail($id);
        if ($type === 'delivery-note' && ! $d['delivery']) {
            abort(422, 'This order has no delivery yet. Ship it first.');
        }

        return response()->json(['type' => $type, 'shop' => $shop, 'exchange_rate' => Settings::num('exchange_rate')] + $d);
    }

    /** a printable product label with barcode for the shelf */
    public function label(Request $request, int $variantId): JsonResponse
    {
        Perm::check($request->user(), 'products', 'view');
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variantId)->first(['v.*', 'p.name', 'p.name_km', 'p.category_id']) ?? abort(404);

        return response()->json(['name' => $v->name, 'name_km' => $v->name_km, 'variant' => Pricing::variantName($v), 'sku' => $v->sku, 'barcode' => $v->barcode ?: $v->sku, 'price' => Pricing::variant($v)['unit'], 'shop' => Settings::get('shop_name')]);
    }
}
