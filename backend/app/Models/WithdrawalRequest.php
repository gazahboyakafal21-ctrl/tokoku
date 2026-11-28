<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WithdrawalRequest extends Model
{
    protected $fillable = [
        'wallet_id',
        'withdrawal_number',
        'amount',
        'currency',
        'payout_provider',
        'destination_type',
        'destination_details',
        'destination_details_encrypted',
        'provider_reference',
        'status',
        'notes',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'destination_details' => 'array',
            'destination_details_encrypted' => 'encrypted:array',
            'processed_at' => 'datetime',
        ];
    }

    protected $hidden = [
        'destination_details',
        'destination_details_encrypted',
    ];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(SellerWallet::class, 'wallet_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(WithdrawalStatusHistory::class);
    }
}
