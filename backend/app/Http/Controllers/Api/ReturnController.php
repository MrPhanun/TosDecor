<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Approvals;
use App\Support\Audit;
use App\Support\Orders;
use App\Support\Perm;
use App\Support\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Returns handling. Seller receives the item (back to stock or written off) and raises a refund request;
 * the refund itself is approved in the Approval center. Cancellation requests are approved or rejected here.
 */
class ReturnController extends Controller
{
    private function find(int $id): object
    {
        return DB::table('returns')->find($id) ?? abort(404);
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'returns', 'edit');
        $d = $request->validate(['restock' => 'required|boolean', 'note' => 'nullable|string|max:255']);
        $r = $this->find($id);
        abort_unless($r->kind === 'return' && $r->status === 'requested', 422, 'This return is not waiting to be received.');

        DB::transaction(function () use ($r, $d, $request) {
            $item = DB::table('order_items')->lockForUpdate()->find($r->order_item_id);
            abort_if($r->quantity > $item->quantity - $item->returned_qty, 422, 'More items than were sold.');
            DB::table('order_items')->where('id', $item->id)->increment('returned_qty', $r->quantity);
            if ($d['restock'] && $item->variant_id) {
                Stock::move($item->variant_id, $r->quantity, 'return', 'return', $r->id, $r->return_no, $request->user());
            }
            DB::table('returns')->where('id', $r->id)->update(['status' => 'received', 'staff_note' => trim(($d['restock'] ? 'Back to stock. ' : 'Not restocked (damaged). ').($d['note'] ?? '')), 'handled_by' => $request->user()->id, 'updated_at' => now()]);
        });
        Audit::log($request->user(), 'received', 'returns', $id, ['status' => $r->status], ['status' => 'received', 'restock' => $d['restock']]);

        return response()->json(['ok' => true]);
    }

    public function requestRefund(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'returns', 'edit');
        $r = $this->find($id);
        abort_unless($r->kind === 'return' && $r->status === 'received', 422, 'Receive the item before asking for a refund.');
        $item = DB::table('order_items')->find($r->order_item_id);
        $order = DB::table('orders')->find($r->order_id);
        $max = round($item->unit_price * $r->quantity, 2);
        $amount = (float) $request->validate(['amount' => "required|numeric|min:0.01|max:{$max}"])['amount'];

        DB::transaction(function () use ($r, $order, $item, $amount, $request) {
            DB::table('returns')->where('id', $r->id)->update(['status' => 'refund_requested', 'refund_amount' => $amount, 'updated_at' => now()]);
            Approvals::request('refund', $r->id, "Refund {$r->return_no} ({$order->order_no}): {$item->product_name} × {$r->quantity} — \$".number_format($amount, 2),
                ['order_id' => $order->id, 'return_id' => $r->id, 'amount' => $amount, 'method' => $order->payment_method === 'split' ? 'cash' : $order->payment_method], $request->user());
        });
        Audit::log($request->user(), 'refund_requested', 'returns', $id, null, ['amount' => $amount]);

        return response()->json(['ok' => true, 'status' => DB::table('returns')->where('id', $id)->value('status')]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'returns', 'edit');
        $reason = $request->validate(['reason' => 'required|string|max:255'])['reason'];
        $r = $this->find($id);
        abort_unless(in_array($r->status, ['requested', 'received'], true), 422, 'This request can no longer be rejected here.');
        DB::table('returns')->where('id', $id)->update(['status' => 'rejected', 'staff_note' => $reason, 'handled_by' => $request->user()->id, 'updated_at' => now()]);
        Orders::notifyCustomer(DB::table('orders')->find($r->order_id), ($r->kind === 'cancel' ? 'Cancellation' : 'Return').' request '.$r->return_no.' declined', $reason);
        Audit::log($request->user(), 'rejected', 'returns', $id, null, null, $reason);

        return response()->json(['ok' => true]);
    }

    /** approve a customer's cancellation request for an order that was already accepted */
    public function approveCancel(Request $request, int $id): JsonResponse
    {
        Perm::check($request->user(), 'order-control', 'edit');
        $r = $this->find($id);
        abort_unless($r->kind === 'cancel' && $r->status === 'requested', 422, 'This cancellation is not waiting.');
        DB::transaction(function () use ($r, $request) {
            Orders::cancel(DB::table('orders')->lockForUpdate()->find($r->order_id), 'Customer request: '.$r->reason, $request->user());
            DB::table('returns')->where('id', $r->id)->update(['status' => 'received', 'staff_note' => 'Cancellation approved', 'handled_by' => $request->user()->id, 'updated_at' => now()]);
        });
        Audit::log($request->user(), 'cancel_approved', 'returns', $id);

        return response()->json(['ok' => true]);
    }
}
