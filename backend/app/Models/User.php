<?php

namespace App\Models;

use App\Support\Perm;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'role', 'status', 'avatar', 'language', 'commission_rate', 'telegram_chat_id',
        'notify_email', 'notify_telegram', 'two_factor_enabled', 'email_verified_at', 'phone_verified_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'failed_logins', 'locked_until'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'phone_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'locked_until' => 'datetime',
            'notify_email' => 'boolean', 'notify_telegram' => 'boolean', 'two_factor_enabled' => 'boolean',
            'commission_rate' => 'float', 'password' => 'hashed',
        ];
    }

    public function isStaff(): bool
    {
        return $this->role !== Perm::C;
    }

    /** what the browser needs about the signed-in user */
    public function profile(): array
    {
        return $this->only(['id', 'name', 'email', 'phone', 'role', 'status', 'avatar', 'language', 'telegram_chat_id', 'notify_email', 'notify_telegram', 'two_factor_enabled'])
            + ['verified' => $this->email_verified_at !== null || $this->phone_verified_at !== null, 'permissions' => Perm::of($this->role)];
    }
}
