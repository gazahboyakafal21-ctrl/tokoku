<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected $casts = [
        'phone_verified_at' => 'datetime',
    ];

    protected $fillable = [
        'user_id',
        'username',
        'phone',
        'avatar_path',
        'bio',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
