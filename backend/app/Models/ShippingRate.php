<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingRate extends Model
{
    protected $fillable = [
        'shipping_service_id',
        'origin_zone_id',
        'destination_zone_id',
        'min_weight_grams',
        'max_weight_grams',
        'price',
        'effective_from',
        'effective_until',
        'source_url',
        'verified_at',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'min_weight_grams' => 'integer',
            'max_weight_grams' => 'integer',
            'price' => 'decimal:2',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'verified_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ShippingService::class, 'shipping_service_id');
    }

    public function originZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'origin_zone_id');
    }

    public function destinationZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'destination_zone_id');
    }
}
