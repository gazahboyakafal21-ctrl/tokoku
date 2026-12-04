<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'order_number',
        'shipping_address_id',
        'recipient_name',
        'recipient_phone',
        'shipping_address',
        'subtotal',
        'service_fee_total',
        'service_fee_rate',
        'tax_total',
        'tax_rate',
        'shipping_total',
        'discount_total',
        'voucher_code',
        'voucher_discount_total',
        'grand_total',
        'payment_status',
        'status',
        'notes',
        'order_type',
        'property_survey_request_id',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'service_fee_total' => 'decimal:2',
            'service_fee_rate' => 'decimal:4',
            'tax_total' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'shipping_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'voucher_discount_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'shipping_address_id');
    }

    public function sellerOrders(): HasMany
    {
        return $this->hasMany(SellerOrder::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function propertySurveyRequest(): BelongsTo
    {
        return $this->belongsTo(PropertySurveyRequest::class);
    }
}
