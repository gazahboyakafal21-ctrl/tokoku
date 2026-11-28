<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OtpChallenge extends Model
{
    protected $table = 'otp_challenges';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = [
        'code_hash',
        'destination',
    ];

    protected $fillable = [
        'id',
        'user_id',
        'purpose',
        'channel',
        'destination',
        'code_hash',
        'provider_reference',
        'delivery_status',
        'attempt_count',
        'max_attempts',
        'expires_at',
        'resend_available_at',
        'consumed_at',
        'verified_at',
        'proof_used_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'datetime',
            'resend_available_at' => 'datetime',
            'consumed_at' => 'datetime',
            'verified_at' => 'datetime',
            'proof_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
