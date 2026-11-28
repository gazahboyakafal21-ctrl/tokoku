<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceRevision extends Model
{
    protected $fillable = [
        'service_order_id',
        'requested_by',
        'revision_number',
        'description',
        'status',
        'is_free',
        'response_note',
        'requested_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'is_free' => 'boolean',
            'requested_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
