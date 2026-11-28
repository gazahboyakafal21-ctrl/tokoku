<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentGatewayConfig extends Model
{
    protected $fillable = [
        'provider',
        'display_name',
        'environment',
        'is_active',
        'credentials',
        'payment_methods',
        'last_tested_at',
        'connection_status',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'credentials' => 'encrypted:array',
            'payment_methods' => 'array',
            'last_tested_at' => 'datetime',
        ];
    }

    public function audits(): HasMany
    {
        return $this->hasMany(PaymentGatewayAudit::class);
    }
}
