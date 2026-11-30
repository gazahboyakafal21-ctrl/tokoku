<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyDetail extends Model
{
    protected $fillable = [
        'listing_id',
        'property_type',
        'land_area_sqm',
        'building_area_sqm',
        'bedrooms',
        'bathrooms',
        'location',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'land_area_sqm' => 'decimal:2',
            'building_area_sqm' => 'decimal:2',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
