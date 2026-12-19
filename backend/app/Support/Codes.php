<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** 6-digit one-time codes for account verification, password reset and two-factor login (10 minutes, 5 tries). */
class Codes
{
    public static function issue(?int $userId, string $target, string $purpose): string
    {
        DB::table('verification_codes')->where('target', $target)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
        $code = (string) random_int(100000, 999999);
        DB::table('verification_codes')->insert([
            'user_id' => $userId, 'target' => $target, 'purpose' => $purpose, 'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $code;
    }

    public static function check(string $target, string $purpose, string $code): bool
    {
        $row = DB::table('verification_codes')->where('target', $target)->where('purpose', $purpose)->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->first();
        if (! $row || $row->attempts >= 5) {
            return false;
        }
        if (! Hash::check(trim($code), $row->code_hash)) {
            DB::table('verification_codes')->where('id', $row->id)->increment('attempts');

            return false;
        }
        DB::table('verification_codes')->where('id', $row->id)->update(['used_at' => now()]);

        return true;
    }

    /** send by email or SMS; returns the code only on a developer machine so the demo works without a mail server */
    public static function send(?int $userId, string $target, string $purpose): ?string
    {
        $code = self::issue($userId, $target, $purpose);
        $shop = Settings::get('shop_name');
        $what = ['verify' => 'verification', 'reset' => 'password reset', 'login' => 'sign-in'][$purpose];
        $text = "Your {$shop} {$what} code is {$code}. It expires in 10 minutes.";
        str_contains($target, '@') ? Notify::email($target, ucfirst($what).' code', $text) : Notify::sms($target, $text);

        return app()->environment('local') ? $code : null;
    }
}
