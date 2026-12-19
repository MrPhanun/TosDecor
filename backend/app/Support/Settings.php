<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Key/value shop settings with defaults. Secrets are never sent to the browser in full. */
class Settings
{
    public const DEFAULTS = [
        /* general */
        'shop_name' => 'Tos Decor', 'shop_name_km' => 'តោះ ដេគ័រ', 'logo' => '', 'shop_phone' => '+855 12 345 678',
        'shop_email' => 'hello@tosdecor.test', 'shop_address' => 'Street 271, Phnom Penh, Cambodia',
        'exchange_rate' => '4100', 'tax_rate' => '10', 'tax_included' => '1', 'default_language' => 'en',
        'gift_wrap_fee' => '1.50', 'commission_rate' => '3',
        'points_per_dollar' => '1', 'point_value' => '0.01', 'min_redeem_points' => '100',
        /* season */
        'season_mode' => 'auto', 'season_start' => '04-13', 'season_end' => '04-16',
        'season_greeting_en' => 'Happy Khmer New Year!', 'season_greeting_km' => 'សួស្តីឆ្នាំថ្មី',
        /* design & theme (Administrator → Design & theme); empty / 'theme' = use the theme's own choice */
        'design_theme' => 'sangkran', 'design_login_image' => '', 'design_banner_images' => '', 'design_gallery' => '',
        'design_divider' => 'theme', 'design_garland' => 'theme', 'design_watermark' => 'theme',
        /* security */
        'password_min_length' => '8', 'password_mixed_case' => '1', 'password_numbers' => '1', 'password_symbols' => '0',
        'max_login_attempts' => '5', 'lockout_minutes' => '15', 'session_timeout_minutes' => '120', 'two_factor_mode' => 'optional',
        /* integrations */
        'khqr_enabled' => '1', 'khqr_account_id' => 'tos_decor@aclb', 'khqr_merchant_name' => 'Tos Decor', 'khqr_city' => 'Phnom Penh',
        'aba_enabled' => '1', 'aba_merchant_id' => '', 'aba_api_key' => '', 'aba_api_url' => 'https://checkout-sandbox.payway.com.kh',
        'wing_enabled' => '1', 'wing_merchant_id' => '', 'wing_api_key' => '',
        'telegram_enabled' => '0', 'telegram_bot_token' => '', 'telegram_chat_id' => '',
        'sms_enabled' => '0', 'sms_api_url' => '', 'sms_api_key' => '', 'sms_sender' => 'TOSDECOR',
        'mail_enabled' => '1',
        'gsheet_enabled' => '0', 'gsheet_url' => '', 'gsheet_token' => '', 'last_sheet_backup_at' => '',
        /* system */
        'backup_keep' => '14', 'last_backup_at' => '',
    ];

    public const SECRETS = ['aba_api_key', 'wing_api_key', 'telegram_bot_token', 'sms_api_key', 'gsheet_url', 'gsheet_token'];

    public const GROUPS = [
        'general' => ['shop_name', 'shop_name_km', 'logo', 'shop_phone', 'shop_email', 'shop_address', 'exchange_rate', 'tax_rate', 'tax_included', 'default_language', 'gift_wrap_fee', 'commission_rate', 'points_per_dollar', 'point_value', 'min_redeem_points'],
        'season' => ['season_mode', 'season_start', 'season_end', 'season_greeting_en', 'season_greeting_km'],
        'design' => ['design_theme', 'design_login_image', 'design_banner_images', 'design_gallery', 'design_divider', 'design_garland', 'design_watermark'],
        'security' => ['password_min_length', 'password_mixed_case', 'password_numbers', 'password_symbols', 'max_login_attempts', 'lockout_minutes', 'session_timeout_minutes', 'two_factor_mode'],
        'integrations' => ['khqr_enabled', 'khqr_account_id', 'khqr_merchant_name', 'khqr_city', 'aba_enabled', 'aba_merchant_id', 'aba_api_key', 'aba_api_url', 'wing_enabled', 'wing_merchant_id', 'wing_api_key',
            'telegram_enabled', 'telegram_bot_token', 'telegram_chat_id', 'sms_enabled', 'sms_api_url', 'sms_api_key', 'sms_sender', 'mail_enabled', 'gsheet_enabled', 'gsheet_url', 'gsheet_token'],
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        return self::$cache ??= array_merge(self::DEFAULTS, DB::table('settings')->pluck('value', 'key')->map(fn ($v) => (string) $v)->all());
    }

    public static function get(string $key, $default = null): ?string
    {
        return self::all()[$key] ?? $default;
    }

    public static function num(string $key): float
    {
        return (float) self::get($key, '0');
    }

    public static function on(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function set(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        self::$cache = null;
    }

    /** settings of one group for the admin screen, secrets masked */
    public static function group(string $group): array
    {
        $out = [];
        foreach (self::GROUPS[$group] ?? [] as $k) {
            $v = self::get($k, '');
            $out[$k] = in_array($k, self::SECRETS, true) && $v !== '' ? '••••'.substr($v, -4) : $v;
        }

        return $out;
    }

    /** Khmer New Year mode: forced on/off, or automatic between season_start and season_end (MM-DD) */
    public static function seasonActive(): bool
    {
        return match (self::get('season_mode')) {
            'on' => true,
            'off' => false,
            default => (function () {
                $today = now()->format('m-d');

                return $today >= self::get('season_start', '04-13') && $today <= self::get('season_end', '04-16');
            })(),
        };
    }

    /** the date range of this year's (or the most recent) New Year season, and the same range one year earlier */
    public static function seasonWindow(int $year): array
    {
        return [$year.'-'.self::get('season_start', '04-13'), $year.'-'.self::get('season_end', '04-16')];
    }

    /** what any visitor (even a guest) may know */
    public static function public(): array
    {
        $s = self::all();

        return [
            'shop_name' => $s['shop_name'], 'shop_name_km' => $s['shop_name_km'], 'logo' => $s['logo'], 'shop_phone' => $s['shop_phone'], 'shop_email' => $s['shop_email'], 'shop_address' => $s['shop_address'],
            'exchange_rate' => (float) $s['exchange_rate'], 'tax_rate' => (float) $s['tax_rate'], 'tax_included' => $s['tax_included'] === '1', 'default_language' => $s['default_language'],
            'gift_wrap_fee' => (float) $s['gift_wrap_fee'], 'points_per_dollar' => (float) $s['points_per_dollar'], 'point_value' => (float) $s['point_value'], 'min_redeem_points' => (int) $s['min_redeem_points'],
            'season' => ['active' => self::seasonActive(), 'start' => $s['season_start'], 'end' => $s['season_end'], 'greeting_en' => $s['season_greeting_en'], 'greeting_km' => $s['season_greeting_km']],
            'password_rules' => self::passwordRules(),
            'design' => self::design(),
        ];
    }

    /** the look chosen by the Administrator; picture lists are '|'-separated paths */
    public static function design(): array
    {
        $list = fn (string $k) => array_values(array_filter(explode('|', (string) self::get($k, ''))));

        return [
            'theme' => self::get('design_theme', 'sangkran'), 'login_image' => self::get('design_login_image', ''),
            'banner_images' => $list('design_banner_images'), 'divider' => self::get('design_divider', 'theme'),
            'garland' => self::get('design_garland', 'theme'), 'watermark' => self::get('design_watermark', 'theme'),
        ];
    }

    public static function passwordRules(): array
    {
        return ['min' => (int) self::get('password_min_length', '8'), 'mixed' => self::on('password_mixed_case'), 'numbers' => self::on('password_numbers'), 'symbols' => self::on('password_symbols')];
    }

    /** Laravel validation rule built from the Security center settings */
    public static function passwordRule(): \Illuminate\Validation\Rules\Password
    {
        $r = self::passwordRules();
        $rule = \Illuminate\Validation\Rules\Password::min(max(6, $r['min']));
        if ($r['mixed']) {
            $rule->mixedCase();
        }
        if ($r['numbers']) {
            $rule->numbers();
        }
        if ($r['symbols']) {
            $rule->symbols();
        }

        return $rule;
    }
}
