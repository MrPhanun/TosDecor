<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Notify;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** System settings, Season mode, Security center rules and Integrations — one group per screen. */
class SettingsController extends Controller
{
    private const MODULE = ['general' => 'settings', 'season' => 'season', 'design' => 'design', 'security' => 'security', 'integrations' => 'integrations'];

    public const THEMES = ['sangkran', 'neak', 'cartoon', 'royal', 'ricefield'];

    /** a picture is a file of this site (built-in /img/ or an upload), never an outside link */
    private const PATH = '/(?:img|uploads)/[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*\.(?:webp|png|jpe?g|gif|svg)';
    private const PICTURE = '#^'.self::PATH.'$#';
    private const PICTURES = '#^'.self::PATH.'(?:\|'.self::PATH.')*$#';

    private function rules(string $group): array
    {
        $flag = 'required|in:0,1';
        $mmdd = ['required', 'regex:/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/'];

        return match ($group) {
            'general' => [
                'shop_name' => 'required|string|max:80', 'shop_name_km' => 'nullable|string|max:120', 'logo' => 'nullable|string|max:255', 'shop_phone' => 'nullable|string|max:40',
                'shop_email' => 'nullable|email|max:120', 'shop_address' => 'nullable|string|max:255', 'exchange_rate' => 'required|numeric|min:1000|max:10000',
                'tax_rate' => 'required|numeric|min:0|max:50', 'tax_included' => $flag, 'default_language' => 'required|in:en,km', 'gift_wrap_fee' => 'required|numeric|min:0|max:100',
                'commission_rate' => 'required|numeric|min:0|max:50', 'points_per_dollar' => 'required|numeric|min:0|max:100', 'point_value' => 'required|numeric|min:0|max:1', 'min_redeem_points' => 'required|integer|min:0|max:100000',
            ],
            'design' => [
                'design_theme' => 'required|in:'.implode(',', self::THEMES),
                'design_login_image' => ['nullable', 'string', 'max:255', 'regex:'.self::PICTURE],
                'design_banner_images' => ['nullable', 'string', 'max:2000', 'regex:'.self::PICTURES],
                'design_gallery' => ['nullable', 'string', 'max:6000', 'regex:'.self::PICTURES],
                'design_divider' => 'required|in:theme,flags,naga,none', 'design_garland' => 'required|in:theme,on,off', 'design_watermark' => 'required|in:theme,village,naga,none',
            ],
            'season' => ['season_mode' => 'required|in:auto,on,off', 'season_start' => $mmdd, 'season_end' => $mmdd, 'season_greeting_en' => 'required|string|max:120', 'season_greeting_km' => 'required|string|max:120'],
            'security' => [
                'password_min_length' => 'required|integer|between:6,64', 'password_mixed_case' => $flag, 'password_numbers' => $flag, 'password_symbols' => $flag,
                'max_login_attempts' => 'required|integer|between:0,50', 'lockout_minutes' => 'required|integer|between:1,1440', 'session_timeout_minutes' => 'required|integer|between:0,10080',
                'two_factor_mode' => 'required|in:off,optional,staff,all',
            ],
            'integrations' => collect(Settings::GROUPS['integrations'])->mapWithKeys(fn ($k) => [$k => str_ends_with($k, '_enabled') ? $flag : 'nullable|string|max:255'])->all(),
        };
    }

    public function show(Request $request, string $group): JsonResponse
    {
        abort_unless(isset(self::MODULE[$group]), 404);
        Perm::check($request->user(), self::MODULE[$group], 'view');

        return response()->json(Settings::group($group) + ($group === 'season' ? ['active_now' => Settings::seasonActive()] : []));
    }

    public function update(Request $request, string $group): JsonResponse
    {
        abort_unless(isset(self::MODULE[$group]), 404);
        Perm::check($request->user(), self::MODULE[$group], 'edit');
        $data = $request->validate($this->rules($group));
        if ($group === 'design') {
            abort_if(count(array_filter(explode('|', (string) ($data['design_banner_images'] ?? '')))) > 6, 422, 'Choose at most 6 banner pictures.');
            abort_if(count(array_filter(explode('|', (string) ($data['design_gallery'] ?? '')))) > 40, 422, 'The picture gallery holds at most 40 pictures.');
        }
        if ($group === 'season') {
            abort_if($data['season_end'] < $data['season_start'], 422, 'The season must end after it starts.');
        }
        $old = Settings::group($group);
        foreach ($data as $k => $v) {
            if (in_array($k, Settings::SECRETS, true) && (str_starts_with((string) $v, '••••') || $v === null)) {
                continue;                                         // masked value sent back unchanged
            }
            Settings::set($k, $v === null ? '' : (string) $v);
        }
        Audit::log($request->user(), 'updated', 'settings.'.$group, null, $old, Settings::group($group));

        return $this->show($request, $group);
    }

    /** "Send test" buttons on the Integrations screen */
    public function test(Request $request, string $channel): JsonResponse
    {
        Perm::check($request->user(), 'integrations', 'edit');
        $u = $request->user();
        $text = 'Test message from '.Settings::get('shop_name').' at '.now()->format('H:i');
        $ok = match ($channel) {
            'email' => Notify::email($u->email, 'Test email', $text),
            'telegram' => Settings::get('telegram_chat_id') ? Notify::telegram($text, Settings::get('telegram_chat_id')) : false,
            'sms' => $u->phone ? Notify::sms($u->phone, $text) : false,
            default => abort(404),
        };
        $hint = match ($channel) {
            'email' => config('mail.default') === 'log' ? ' (mail driver is "log": the message was written to storage/logs/laravel.log)' : '',
            'telegram' => Settings::on('telegram_enabled') && Settings::get('telegram_bot_token') ? '' : ' — turn Telegram on and add the bot token and chat ID first',
            'sms' => Settings::on('sms_enabled') ? '' : ' — turn SMS on and add the provider URL first',
        };

        return response()->json(['ok' => $ok, 'message' => ($ok ? 'Sent' : 'Not sent').$hint.'.'], $ok ? 200 : 422);
    }
}
