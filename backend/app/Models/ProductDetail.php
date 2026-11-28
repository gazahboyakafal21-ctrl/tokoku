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
    ];

    protected function casts(): array
    {
        return [
            'stock' => 'integer',
            'weight_grams' => 'integer',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
