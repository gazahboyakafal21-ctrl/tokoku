<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingZonePostcode extends Model
{
    protected $fillable = [
        'shipping_zone_id',
        'postal_code',
        'province',
        'city',
        'district',
    ];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }
}
