<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertySurveyRequest extends Model
{
    protected $fillable = [
        'listing_id',
        'buyer_user_id',
        'seller_user_id',
        'requested_at',
        'proposed_at',
        'scheduled_at',
        'confirmed_at',
        'status',
        'buyer_note',
        'seller_note',
        'booking_fee_amount',
        'booking_order_id',
        'final_order_id',
        'external_payment_reference',
        'external_payment_reported_at',
        'external_payment_confirmed_at',
        'released_at',
        'sold_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'proposed_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'booking_fee_amount' => 'decimal:2',
            'external_payment_reported_at' => 'datetime',
            'external_payment_confirmed_at' => 'datetime',
            'released_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function bookingOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'booking_order_id');
    }

    public function finalOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'final_order_id');
    }
}
