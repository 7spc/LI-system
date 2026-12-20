<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** @property int $recovery_generation */
final class User extends Authenticatable
{
    use HasUlids, Notifiable;

    protected $guarded = ['*'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_pending_secret', 'recovery_codes'];

    protected $casts = ['email_verified_at' => 'datetime', 'mfa_confirmed_at' => 'datetime', 'recovery_codes' => 'array'];
}
