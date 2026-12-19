<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Notify;
use App\Support\Perm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Daily cash closing: cash in the drawer against the cash sales the system recorded for this seller today. */
class CashClosingController extends Controller
{
    private function figures(int $sellerId, string $date): array
    {
        $cash = fn (string $kind) => (float) DB::table('payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->where('p.received_by', $sellerId)
            ->where('p.method', 'cash')->where('p.status', 'paid')->where('p.kind', $kind)->whereDate('p.paid_at', $date)->sum('p.amount');
        $other = DB::table('payments')->where('received_by', $sellerId)->where('status', 'paid')->where('kind', 'payment')->where('method', '!=', 'cash')->whereDate('paid_at', $date)
            ->groupBy('method')->selectRaw('method, sum(amount) as total, count(*) as n')->get();

        return [
            'cash_sales' => round($cash('payment'), 2), 'cash_refunds' => round($cash('refund'), 2), 'other' => $other,
            'sales_count' => DB::table('orders')->where('seller_id', $sellerId)->where('channel', 'pos')->whereDate('created_at', $date)->where('status', 'completed')->count(),
        ];
    }

    public function preview(Request $request): JsonResponse
    {
        Perm::check($request->user(), 'cash-closings', 'add');
        $date = $request->validate(['date' => 'nullable|date|before_or_equal:today'])['date'] ?? now()->toDateString();

        return response()->json($this->figures($request->user()->id, $date) + [
            'date' => $date, 'closed' => DB::table('cash_closings')->where('seller_id', $request->user()->id)->where('date', $date)->first(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $u = $request->user();
        Perm::check($u, 'cash-closings', 'add');
        $d = $request->validate(['date' => 'required|date|before_or_equal:today', 'opening_float' => 'required|numeric|min:0|max:1000000', 'counted_cash' => 'required|numeric|min:0|max:10000000', 'note' => 'nullable|string|max:255']);
        abort_if(DB::table('cash_closings')->where('seller_id', $u->id)->where('date', $d['date'])->exists(), 422, 'You already closed the cash drawer for this day.');
        $f = $this->figures($u->id, $d['date']);
        $expected = round($d['opening_float'] + $f['cash_sales'] - $f['cash_refunds'], 2);
        $diff = round($d['counted_cash'] - $expected, 2);
        abort_if(abs($diff) >= 0.01 && empty(trim((string) ($d['note'] ?? ''))), 422, 'The drawer is $'.number_format(abs($diff), 2).($diff < 0 ? ' short' : ' over').'. Please add a note explaining the difference.');

        $id = DB::table('cash_closings')->insertGetId(['seller_id' => $u->id, 'date' => $d['date'], 'opening_float' => $d['opening_float'], 'cash_sales' => $f['cash_sales'] - $f['cash_refunds'],
            'expected_cash' => $expected, 'counted_cash' => $d['counted_cash'], 'difference' => $diff, 'note' => $d['note'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log($u, 'created', 'cash-closings', $id, null, ['expected' => $expected, 'counted' => $d['counted_cash'], 'difference' => $diff]);
        if (abs($diff) >= 0.01) {
            Notify::roles([Perm::M], 'cash', "Cash difference: {$u->name}", $d['date'].': $'.number_format($diff, 2).' — '.($d['note'] ?? ''), '#/cash-closings');
        }

        return response()->json(DB::table('cash_closings')->find($id), 201);
    }
}
