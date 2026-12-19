<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Gap-free document numbers per prefix and year: INV-2026-00001, RCP-, PO-, DN-, ORD-, RET-. */
class Numbers
{
    public static function next(string $prefix): string
    {
        $year = now()->year;
        $key = "seq_{$prefix}_{$year}";

        return DB::transaction(function () use ($key, $prefix, $year) {
            $row = DB::table('settings')->where('key', $key)->lockForUpdate()->first();
            $n = ($row ? (int) $row->value : 0) + 1;
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) $n]);

            return sprintf('%s-%d-%05d', $prefix, $year, $n);
        });
    }
}
