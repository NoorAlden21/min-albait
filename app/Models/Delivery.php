<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\FailureLiability;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'driver_id',
    'status',
    'driver_earning',
    'kitchen_paid_amount',
    'kitchen_paid_at',
    'cash_collected',
    'failure_liability',
    'driver_compensation',
    'assigned_at',
    'picked_up_at',
    'delivered_at',
    'failure_reason',
])]
class Delivery extends Model
{
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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
            'status' => DeliveryStatus::class,
            'driver_earning' => 'decimal:2',
            'kitchen_paid_amount' => 'decimal:2',
            'kitchen_paid_at' => 'datetime',
            'cash_collected' => 'decimal:2',
            'failure_liability' => FailureLiability::class,
            'driver_compensation' => 'decimal:2',
            'assigned_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }
}
