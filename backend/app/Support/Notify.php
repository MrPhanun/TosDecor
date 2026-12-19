<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notifications: in-app bell (always), plus email and Telegram when the user opted in and the integration is on.
 * A delivery that fails is recorded in failed_jobs so it shows up in System health.
 */
class Notify
{
    public static function user(?int $userId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        if (! $userId) {
            return;
        }
        DB::table('notifications')->insert(['user_id' => $userId, 'type' => $type, 'title' => $title, 'body' => $body, 'link' => $link, 'created_at' => now(), 'updated_at' => now()]);

        $u = DB::table('users')->where('id', $userId)->first(['email', 'notify_email', 'notify_telegram', 'telegram_chat_id', 'status']);
        if (! $u || $u->status !== 'active') {
            return;
        }
        if ($u->notify_email && Settings::on('mail_enabled')) {
            self::email($u->email, $title, trim($title."\n\n".($body ?? '')));
        }
        if ($u->notify_telegram && $u->telegram_chat_id) {
            self::telegram($title."\n".($body ?? ''), $u->telegram_chat_id);
        }
    }

    /** every active user with one of these roles */
    public static function roles(array $roles, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        foreach (DB::table('users')->whereIn('role', $roles)->where('status', 'active')->whereNull('deleted_at')->pluck('id') as $id) {
            self::user($id, $type, $title, $body, $link);
        }
    }

    /** message to the shop's own Telegram group (new orders, low stock) */
    public static function shop(string $text): void
    {
        if (Settings::on('telegram_enabled') && Settings::get('telegram_chat_id')) {
            self::telegram($text, Settings::get('telegram_chat_id'));
        }
    }

    public static function email(string $to, string $subject, string $text): bool
    {
        try {
            Mail::raw($text, fn ($m) => $m->to($to)->subject('['.Settings::get('shop_name').'] '.$subject));

            return true;
        } catch (Throwable $e) {
            self::failed('email', ['to' => $to, 'subject' => $subject], $e);

            return false;
        }
    }

    public static function telegram(string $text, string $chatId): bool
    {
        $token = Settings::get('telegram_bot_token');
        if (! Settings::on('telegram_enabled') || ! $token) {
            return false;
        }
        try {
            Http::timeout(6)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage", ['chat_id' => $chatId, 'text' => $text])->throw();

            return true;
        } catch (Throwable $e) {
            self::failed('telegram', ['chat_id' => $chatId], $e);

            return false;
        }
    }

    public static function sms(string $phone, string $text): bool
    {
        if (! Settings::on('sms_enabled') || ! Settings::get('sms_api_url')) {
            Log::info("SMS (not sent, SMS integration off) to {$phone}: {$text}");

            return false;
        }
        try {
            Http::timeout(6)->withToken((string) Settings::get('sms_api_key'))->post(Settings::get('sms_api_url'), ['to' => $phone, 'from' => Settings::get('sms_sender'), 'text' => $text])->throw();

            return true;
        } catch (Throwable $e) {
            self::failed('sms', ['to' => $phone], $e);

            return false;
        }
    }

    public static function failed(string $channel, array $payload, Throwable $e): void
    {
        try {
            DB::table('failed_jobs')->insert([
                'uuid' => (string) Str::uuid(), 'connection' => 'notify', 'queue' => $channel,
                'payload' => json_encode($payload), 'exception' => mb_strimwidth($e->getMessage(), 0, 2000), 'failed_at' => now(),
            ]);
        } catch (Throwable) {
            // never let a notification failure break the request
        }
    }
}
