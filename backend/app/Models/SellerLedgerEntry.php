<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerLedgerEntry extends Model
{
    protected $fillable = [
        'wallet_id',
        'seller_order_id',
        'entry_type',
        'balance_bucket',
        'direction',
        'amount',
        'balance_after',
        'source_type',
        'source_id',
        'idempotency_key',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(SellerWallet::class, 'wallet_id');
    }

    public function sellerOrder(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class);
    }
}
