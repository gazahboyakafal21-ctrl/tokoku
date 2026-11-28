<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentGatewayAudit extends Model
{
    protected $fillable = [
        'admin_id',
        'payment_gateway_config_id',
        'provider',
        'action',
        'changes',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(
            PaymentGatewayConfig::class,
            'payment_gateway_config_id'
        );
    }
}
