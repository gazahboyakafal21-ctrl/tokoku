<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    public const CATEGORIES = [
        'shipping' => [
            'key' => 'shipping',
            'label' => 'Potongan Ongkos Kirim',
            'description' => 'Memotong otomatis biaya ongkos kirim ekspedisi.',
        ],
        'product' => [
            'key' => 'product',
            'label' => 'Potongan Harga Produk',
            'description' => 'Memotong otomatis harga produk fisik di keranjang.',
        ],
        'service' => [
            'key' => 'service',
            'label' => 'Potongan Harga Layanan',
            'description' => 'Memotong otomatis biaya/DP pemesanan layanan.',
        ],
        'service_fee' => [
            'key' => 'service_fee',
            'label' => 'Potongan Biaya Layanan Platform',
            'description' => 'Memotong otomatis biaya layanan platform (5%).',
        ],
        'all' => [
            'key' => 'all',
            'label' => 'Potongan Total Pesanan',
            'description' => 'Memotong otomatis gabungan harga produk, layanan, biaya layanan, dan ongkir.',
        ],
    ];

    public const DISCOUNT_MODES = ['percent', 'fixed'];

    protected $fillable = [
        'code',
        'name',
        'description',
        'category',
        'category_label',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'min_order_amount',
        'max_claims',
        'new_user_only',
        'starts_at',
        'ends_at',
        'is_active',
        'created_by',
        'shop_id',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'max_claims' => 'integer',
            'new_user_only' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'shop_id' => 'integer',
        ];
    }

    public function resolvedCategory(): string
    {
        $category = strtolower((string) ($this->category ?: ''));
        if (isset(self::CATEGORIES[$category])) {
            return $category;
        }

        $type = strtolower((string) $this->discount_type);
        foreach (array_keys(self::CATEGORIES) as $key) {
            if (str_starts_with($type, $key.'_')) {
                return $key;
            }
        }

        return 'shipping';
    }

    public function resolvedMode(): string
    {
        return str_ends_with(strtolower((string) $this->discount_type), '_fixed')
            ? 'fixed'
            : 'percent';
    }

    public function resolvedCategoryLabel(): string
    {
        if (is_string($this->category_label) && trim($this->category_label) !== '') {
            return trim($this->category_label);
        }

        $key = $this->resolvedCategory();

        return self::CATEGORIES[$key]['label'] ?? 'Voucher Potongan';
    }

    public function claims(): HasMany
    {
        return $this->hasMany(VoucherClaim::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }
}
