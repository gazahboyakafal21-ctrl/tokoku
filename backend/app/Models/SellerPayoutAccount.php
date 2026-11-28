<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SellerPayoutAccount extends Model
{
    protected $fillable = [
        'shop_id',
        'bank_code',
        'account_holder',
        'account_number',
    ];

    protected $hidden = [
        'account_holder',
        'account_number',
    ];

    protected function casts(): array
    {
        return [
            'account_holder' => 'encrypted',
            'account_number' => 'encrypted',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
