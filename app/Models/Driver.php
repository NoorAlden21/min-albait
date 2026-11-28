<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'city_id',
    'vehicle_type',
    'is_online',
    'max_order_cash',
    'rating_avg',
    'rating_count',
    'last_latitude',
    'last_longitude',
    'last_seen_at',
])]
class Driver extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'user_id';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'driver_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'driver_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_online' => 'boolean',
            'max_order_cash' => 'decimal:2',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
            'last_latitude' => 'decimal:7',
            'last_longitude' => 'decimal:7',
            'last_seen_at' => 'datetime',
        ];
    }
}
