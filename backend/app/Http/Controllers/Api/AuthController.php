<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Codes;
use App\Support\Perm;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Throwable;

/** Sign in (lockout + two-factor), client registration and verification, password reset, profile. */
class AuthController extends Controller
{
    private function findByLogin(string $login): ?User
    {
        $login = trim($login);

        return str_contains($login, '@') ? User::where('email', strtolower($login))->first() : User::where('phone', preg_replace('/[^0-9+]/', '', $login))->first();
    }

    private function needsTwoFactor(User $u): bool
    {
        return match (Settings::get('two_factor_mode')) {
            'all' => true,
            'staff' => $u->isStaff() || $u->two_factor_enabled,
            'optional' => $u->two_factor_enabled,
            default => false,
        };
    }

    private function issueToken(User $u, Request $request): JsonResponse
    {
        $u->forceFill(['last_login_at' => now(), 'failed_logins' => 0, 'locked_until' => null])->save();
        $minutes = (int) Settings::get('session_timeout_minutes', '120');
        $token = $u->createToken(mb_strimwidth((string) $request->userAgent(), 0, 120) ?: 'web', ['*'], $minutes > 0 ? now()->addMinutes($minutes) : null);
        Audit::log($u, 'login', 'auth', $u->id, null, null, 'Signed in');

        return response()->json(['token' => $token->plainTextToken, 'user' => $u->profile()]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['login' => 'required|string|max:120', 'password' => 'required|string|max:200']);
        $u = $this->findByLogin($data['login']);

        if ($u && $u->locked_until && $u->locked_until->isFuture()) {
            return response()->json(['message' => 'Too many failed attempts. Try again in '.max(1, (int) ceil(now()->diffInMinutes($u->locked_until))).' minute(s).'], 423);
        }
        if (! $u || ! Hash::check($data['password'], $u->password)) {
            if ($u) {
                $fails = $u->failed_logins + 1;
                $max = (int) Settings::get('max_login_attempts', '5');
                $locked = $max > 0 && $fails >= $max;
                $u->forceFill(['failed_logins' => $locked ? 0 : $fails, 'locked_until' => $locked ? now()->addMinutes((int) Settings::get('lockout_minutes', '15')) : null])->save();
                Audit::log($u, 'login_failed', 'auth', $u->id, null, null, $locked ? 'Account locked after too many attempts' : "Failed attempt {$fails}");
            }

            return response()->json(['message' => 'Incorrect email/phone or password.'], 422);
        }
        if ($u->status !== 'active') {
            return response()->json(['message' => 'This account is blocked. Please contact the shop.'], 403);
        }

        if ($this->needsTwoFactor($u)) {
            $target = $u->email;
            $dev = Codes::send($u->id, $target, 'login');

            return response()->json([
                'two_factor' => true, 'sent_to' => preg_replace('/(?<=.).(?=[^@]*@)/', '•', $target),
                'challenge' => Crypt::encryptString(json_encode(['uid' => $u->id, 'exp' => now()->addMinutes(10)->timestamp])),
            ] + ($dev ? ['dev_code' => $dev] : []));
        }

        return $this->issueToken($u, $request);
    }

    public function loginVerify(Request $request): JsonResponse
    {
        $data = $request->validate(['challenge' => 'required|string', 'code' => 'required|digits:6']);
        try {
            $c = json_decode(Crypt::decryptString($data['challenge']), true);
        } catch (Throwable) {
            $c = null;
        }
        abort_if(! $c || $c['exp'] < now()->timestamp, 422, 'This sign-in has expired. Please sign in again.');
        $u = User::find($c['uid']) ?? abort(422, 'Account not found.');
        abort_unless(Codes::check($u->email, 'login', $data['code']), 422, 'The code is wrong or has expired.');

        return $this->issueToken($u, $request);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email:rfc', 'max:120', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/', Rule::unique('users', 'phone')],
            'password' => ['required', 'confirmed', Settings::passwordRule()],
            'verify_via' => 'required|in:email,phone',
            'language' => 'nullable|in:en,km',
        ], ['email.unique' => 'An account with this email already exists.', 'phone.unique' => 'An account with this phone number already exists.']);
        abort_if($data['verify_via'] === 'phone' && empty($data['phone']), 422, 'Enter a phone number to verify by SMS.');

        $u = User::create([
            'name' => $data['name'], 'email' => strtolower($data['email']), 'phone' => isset($data['phone']) ? preg_replace('/[^0-9+]/', '', $data['phone']) : null,
            'password' => $data['password'], 'role' => Perm::C, 'language' => $data['language'] ?? Settings::get('default_language', 'en'),
        ]);
        Audit::log($u, 'registered', 'users', $u->id, null, ['name' => $u->name, 'email' => $u->email]);
        $dev = Codes::send($u->id, $data['verify_via'] === 'phone' ? $u->phone : $u->email, 'verify');

        return response()->json(json_decode($this->issueToken($u, $request)->getContent(), true) + ['verify_via' => $data['verify_via']] + ($dev ? ['dev_code' => $dev] : []), 201);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $u = $request->user();
        $via = $request->validate(['via' => 'required|in:email,phone'])['via'];
        abort_if($via === 'phone' && ! $u->phone, 422, 'Add a phone number to your profile first.');
        $dev = Codes::send($u->id, $via === 'phone' ? $u->phone : $u->email, 'verify');

        return response()->json(['sent' => true] + ($dev ? ['dev_code' => $dev] : []));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|digits:6', 'via' => 'required|in:email,phone']);
        $u = $request->user();
        $target = $data['via'] === 'phone' ? $u->phone : $u->email;
        abort_unless($target && Codes::check($target, 'verify', $data['code']), 422, 'The code is wrong or has expired.');
        $u->forceFill([$data['via'] === 'phone' ? 'phone_verified_at' : 'email_verified_at' => now()])->save();
        Audit::log($u, 'verified', 'users', $u->id, null, null, 'Verified by '.$data['via']);

        return response()->json($u->profile());
    }

    public function forgot(Request $request): JsonResponse
    {
        $login = $request->validate(['login' => 'required|string|max:120'])['login'];
        $u = $this->findByLogin($login);
        $dev = null;
        if ($u && $u->status === 'active') {
            $dev = Codes::send($u->id, str_contains($login, '@') ? $u->email : $u->phone, 'reset');
        }

        // same answer whether or not the account exists
        return response()->json(['message' => 'If an account exists, a reset code has been sent.'] + ($dev ? ['dev_code' => $dev] : []));
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['login' => 'required|string|max:120', 'code' => 'required|digits:6', 'password' => ['required', 'confirmed', Settings::passwordRule()]]);
        $u = $this->findByLogin($data['login']);
        $target = $u ? (str_contains($data['login'], '@') ? $u->email : $u->phone) : null;
        abort_unless($u && $target && Codes::check($target, 'reset', $data['code']), 422, 'The code is wrong or has expired.');
        $u->forceFill(['password' => $data['password'], 'failed_logins' => 0, 'locked_until' => null])->save();
        $u->tokens()->delete();
        Audit::log($u, 'password_reset', 'users', $u->id);

        return response()->json(['message' => 'Your password has been changed. Please sign in.']);
    }

    public function me(Request $request): array
    {
        return $request->user()->profile();
    }

    public function updateMe(Request $request): array
    {
        $u = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/', Rule::unique('users', 'phone')->ignore($u->id)],
            'language' => 'required|in:en,km', 'avatar' => 'nullable|string|max:255', 'telegram_chat_id' => 'nullable|string|max:60',
            'notify_email' => 'required|boolean', 'notify_telegram' => 'required|boolean', 'two_factor_enabled' => 'required|boolean',
        ]);
        if (isset($data['phone'])) {
            $data['phone'] = preg_replace('/[^0-9+]/', '', $data['phone']);
            if ($data['phone'] !== $u->phone) {
                $data['phone_verified_at'] = null;
            }
        }
        $old = $u->only(array_keys($data));
        $u->update($data);
        Audit::log($u, 'updated', 'profile', $u->id, $old, $u->only(array_keys($data)));

        return $u->profile();
    }

    public function changePassword(Request $request): JsonResponse
    {
        $u = $request->user();
        $data = $request->validate(['current_password' => 'required|string', 'password' => ['required', 'confirmed', 'different:current_password', Settings::passwordRule()]]);
        abort_unless(Hash::check($data['current_password'], $u->password), 422, 'Your current password is not correct.');
        $u->forceFill(['password' => $data['password']])->save();
        $u->tokens()->where('id', '!=', $u->currentAccessToken()->id)->delete();      // sign out other devices
        Audit::log($u, 'password_changed', 'users', $u->id);

        return response()->json(['message' => 'Password changed.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
