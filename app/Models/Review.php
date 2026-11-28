<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'customer_id',
    'kitchen_id',
    'driver_id',
    'rating_food',
    'rating_hygiene',
    'rating_driver',
    'comment',
    'is_visible',
])]
class Review extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating_food' => 'integer',
            'rating_hygiene' => 'integer',
            'rating_driver' => 'integer',
            'is_visible' => 'boolean',
        ];
    }
}
