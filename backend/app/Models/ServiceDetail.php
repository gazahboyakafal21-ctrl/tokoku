<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDetail extends Model
{
    protected $fillable = [
        'listing_id',
        'dp_percentage',
        'free_revision_limit',
    ];

    protected function casts(): array
    {
        return [
            'dp_percentage' => 'decimal:2',
            'free_revision_limit' => 'integer',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
