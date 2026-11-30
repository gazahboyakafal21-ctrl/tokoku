<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingZone extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function postcodes(): HasMany
    {
        return $this->hasMany(ShippingZonePostcode::class);
    }

    public function originRates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'origin_zone_id');
    }

    public function destinationRates(): HasMany
    {
        return $this->hasMany(ShippingRate::class, 'destination_zone_id');
    }
}
