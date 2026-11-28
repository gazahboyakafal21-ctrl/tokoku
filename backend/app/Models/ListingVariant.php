<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingVariant extends Model
{
    protected $fillable = [
        'listing_id',
        'attributes',
        'stock',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'stock' => 'integer',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
