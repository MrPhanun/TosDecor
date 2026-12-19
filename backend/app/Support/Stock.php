<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only place that changes product_variants.stock. Every change writes a stock_movements row
 * with the running balance. Callers must already be inside DB::transaction().
 */
class Stock
{
    public static function move(int $variantId, int $qty, string $type, ?string $refType = null, ?int $refId = null, ?string $note = null, ?User $user = null, bool $allowNegative = false): int
    {
        $v = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('v.id', $variantId)->lockForUpdate()->first(['v.id', 'v.stock', 'v.reorder_point', 'v.sku', 'p.name']);
        abort_unless($v, 422, 'That product variant no longer exists.');

        $balance = $v->stock + $qty;
        if ($balance < 0 && ! $allowNegative) {
            abort(422, "Only {$v->stock} of {$v->name} ({$v->sku}) left in stock.");
        }
        DB::table('product_variants')->where('id', $variantId)->update(['stock' => $balance, 'updated_at' => now()]);
        DB::table('stock_movements')->insert([
            'variant_id' => $variantId, 'type' => $type, 'quantity' => $qty, 'balance_after' => $balance,
            'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note, 'user_id' => $user?->id, 'created_at' => now(),
        ]);

        if ($qty < 0 && $v->stock > $v->reorder_point && $balance <= $v->reorder_point) {
            DB::afterCommit(function () use ($v, $balance) {
                Notify::roles([Perm::M], 'stock', 'Low stock: '.$v->name, "{$v->sku} has {$balance} left (reorder point {$v->reorder_point}).", '#/inventory');
                Notify::shop("⚠️ Low stock: {$v->name} ({$v->sku}) — {$balance} left");
            });
        }

        return $balance;
    }
}
