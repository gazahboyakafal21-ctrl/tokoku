<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDeliverable extends Model
{
    protected $fillable = [
        'service_order_id',
        'uploaded_by',
        'storage_disk',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'checksum_sha256',
        'version',
        'preview_path',
        'preview_generated_at',
        'status',
        'uploaded_at',
        'released_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'version' => 'integer',
            'preview_generated_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
