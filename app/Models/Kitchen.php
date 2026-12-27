<?php

namespace App\Models;

use App\Enums\DeliveryMode;
use App\Enums\HygieneTier;
use App\Enums\KitchenStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The kitchen_wallets row is inserted by the kitchens_create_wallet trigger.
 * Do not create it from Eloquent.
 */
#[Fillable([
    'owner_id',
    'city_id',
    'name_ar',
    'bio_ar',
    'latitude',
    'longitude',
    'status',
    'hygiene_tier',
    'is_open_now',
    'delivery_mode',
    'max_active_orders',
    'accepts_preorders',
    'max_preorders_per_day',
    'preorder_cutoff_minutes',
    'commission_rate_bps',
    'min_wallet_balance',
    'rating_avg',
    'rating_count',
    'cover_path',
    'portrait_path',
])]
#[Hidden(['location'])]
class Kitchen extends Model
{
    use HasPublicId, SoftDeletes;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(KitchenWallet::class, 'kitchen_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KitchenDocument::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(KitchenVerification::class);
    }

    public function latestVerification(): HasOne
    {
        return $this->hasOne(KitchenVerification::class)->latestOfMany('id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(KitchenMedia::class);
    }

    public function cuisines(): BelongsToMany
    {
        return $this->belongsToMany(Cuisine::class, 'kitchen_cuisines');
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'delivery_mode' => 'kitchen',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'status' => KitchenStatus::class,
            'hygiene_tier' => HygieneTier::class,
            'is_open_now' => 'boolean',
            'delivery_mode' => DeliveryMode::class,
            'max_active_orders' => 'integer',
            'accepts_preorders' => 'boolean',
            'max_preorders_per_day' => 'integer',
            'preorder_cutoff_minutes' => 'integer',
            'commission_rate_bps' => 'integer',
            'min_wallet_balance' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
        ];
    }
}
