<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $hidden = [
        'provider_response',
    ];

    protected $fillable = [
        'order_id',
        'payment_number',
        'provider',
        'provider_reference',
        'amount',
        'currency',
        'payment_method',
        'status',
        'paid_at',
        'expired_at',
        'provider_response',
        'service_milestone_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'provider_response' => 'array',
            'paid_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function serviceMilestone(): BelongsTo
    {
        return $this->belongsTo(ServiceMilestone::class);
    }

    public function webhookEvents(): HasMany
    {
        return $this->hasMany(PaymentWebhookEvent::class);
    }

    public function transferProofs(): HasMany
    {
        return $this->hasMany(PaymentTransferProof::class);
    }
}
