<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SellerOrder extends Model
{
    protected $hidden = ['seller_hidden_at'];

    protected $fillable = [
        'order_id',
        'shop_id',
        'seller_user_id',
        'seller_order_number',
        'shop_name',
        'subtotal',
        'shipping_fee',
        'shipping_details',
        'discount_amount',
        'total_amount',
        'status',
        'buyer_received_at',
        'buyer_received_note',
        'seller_accepted_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'shipping_details' => 'array',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'buyer_received_at' => 'datetime',
            'seller_accepted_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(SellerOrderStatusHistory::class);
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function commission(): HasOne
    {
        return $this->hasOne(PlatformCommission::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function serviceOrders(): HasManyThrough
    {
        return $this->hasManyThrough(
            ServiceOrder::class,
            OrderItem::class,
            'seller_order_id',
            'order_item_id',
            'id',
            'id'
        );
    }
}
