<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleDetail extends Model
{
    protected $fillable = [
        'listing_id',
        'vehicle_brand',
        'vehicle_model',
        'vehicle_year',
        'transmission',
        'fuel_type',
        'mileage_km',
    ];

    protected function casts(): array
    {
        return [
            'vehicle_year' => 'integer',
            'mileage_km' => 'integer',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
