<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationInvite extends Model
{
    protected $fillable = ['invite_code', 'email', 'expires_at'];

    protected $hidden = ['invite_code', 'email', 'binggan'];

    protected $casts = [
        'is_used' => 'boolean',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}
