<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingService extends Model
{
    protected $fillable = [
        'carrier_id',
        'code',
        'name',
        'estimated_min_days',
        'estimated_max_days',
        'volumetric_divisor',
        'weight_rounding_grams',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'estimated_min_days' => 'integer',
            'estimated_max_days' => 'integer',
            'volumetric_divisor' => 'integer',
            'weight_rounding_grams' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(ShippingCarrier::class, 'carrier_id');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'shipping_service_id');
    }
}
