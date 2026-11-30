<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Shop extends Model
{
    protected $hidden = ['owner_last_seen_at'];

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'public_contact',
        'logo',
        'banner',
        'status',
        'reviewed_at',
        'reviewed_by',
        'rejection_reason',
        'province',
        'city',
        'district',
        'subdistrict',
        'postal_code',
        'address_line',
    ];

    protected function casts(): array
    {
        return [
            'suspended_at' => 'datetime',
            'owner_last_seen_at' => 'datetime',
            'suspended_due_to_user' => 'boolean',
        ];
    }

    public function isAvailable(): bool
    {
        return $this->status === 'active' && $this->suspended_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function suspensionAppeals(): HasMany
    {
        return $this->hasMany(SuspensionAppeal::class);
    }

    public function buyerSellerConversations(): HasMany
    {
        return $this->hasMany(BuyerSellerConversation::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(SellerWallet::class);
    }

    public function payoutAccount(): HasOne
    {
        return $this->hasOne(SellerPayoutAccount::class);
    }
}
