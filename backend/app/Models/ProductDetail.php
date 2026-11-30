<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductDetail extends Model
{
    protected $fillable = [
        'listing_id',
        'condition',
        'brand',
        'stock',
        'weight_grams',
        'package_length_cm',
        'package_width_cm',
        'package_height_cm',
    ];

    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'weight_grams' => 'integer',
            'package_length_cm' => 'decimal:2',
            'package_width_cm' => 'decimal:2',
            'package_height_cm' => 'decimal:2',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
