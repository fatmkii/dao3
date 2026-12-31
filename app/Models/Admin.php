<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Admin extends Model
{
    use HasFactory, SoftDeletes;

    protected $casts = [
        'forums' => 'array',
    ];

    protected static function booted(): void
    {
        $revoke = function (self $admin) {
            if ($user = $admin->User()->first()) {
                app(\App\Services\MobileSessionService::class)->revokeAllForUser($user, 'forums');
            }
        };
        static::created($revoke);
        static::updated(function (self $admin) use ($revoke) {
            if ($admin->wasChanged('user_id') && ($previous = User::find($admin->getRawOriginal('user_id')))) {
                app(\App\Services\MobileSessionService::class)->revokeAllForUser($previous, 'forums');
            }
            if ($admin->wasChanged(['user_id', 'forums', 'deleted_at'])) {
                $revoke($admin);
            }
        });
        static::deleted($revoke);
    }

    public function User()
    {
        return $this->belongsTo(User::class);
    }
}
