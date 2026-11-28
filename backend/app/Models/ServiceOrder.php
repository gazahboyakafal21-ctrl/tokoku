<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceOrder extends Model
{
    protected $fillable = [
        'order_item_id',
        'seller_user_id',
        'buyer_user_id',
        'agreed_price',
        'dp_percentage',
        'dp_amount',
        'remaining_amount',
        'free_revision_limit',
        'agreed_scope',
        'deadline',
        'delivered_at',
        'complaint_deadline_at',
        'status',
        'accepted_at',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'agreed_price' => 'decimal:2',
            'dp_percentage' => 'decimal:2',
            'dp_amount' => 'decimal:2',
            'remaining_amount' => 'decimal:2',
            'free_revision_limit' => 'integer',
            'deadline' => 'datetime',
            'delivered_at' => 'datetime',
            'complaint_deadline_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_user_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ServiceMilestone::class);
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(ServiceDeliverable::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ServiceAttachment::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ServiceRevision::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(ServiceDispute::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ServiceOrderStatusHistory::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ServiceMessage::class);
    }
}
