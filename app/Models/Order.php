<?php

namespace App\Models;

use App\Enums\DeliveryMode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\PaymentMethod;
use App\Enums\PromoFunder;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'client_request_id',
    'customer_id',
    'kitchen_id',
    'address_id',
    'delivery_address_snapshot',
    'promotion_id',
    'order_type',
    'scheduled_for',
    'status',
    'delivery_mode',
    'payment_method',
    'currency',
    'subtotal',
    'discount',
    'kitchen_payable',
    'delivery_fee',
    'total',
    'road_distance_meters',
    'estimated_transit_minutes',
    'discount_funded_by',
    'commission_base',
    'commission_bps',
    'commission_amount',
    'customer_notes',
    'estimated_ready_at',
    'prep_started_at',
    'placed_at',
    'delivered_at',
    'cancelled_at',
    'cancelled_by',
])]
class Order extends Model
{
    use HasPublicId;

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            if (empty($order->order_number)) {
                $next = DB::scalar("select nextval('order_number_seq')");
                $order->order_number = 'MB-'.$next;
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function redemption(): HasOne
    {
        return $this->hasOne(PromotionRedemption::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class);
    }

    public function latestReport(): HasOne
    {
        return $this->hasOne(Dispute::class)->latestOfMany('id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_address_snapshot' => 'array',
            'order_type' => OrderType::class,
            'scheduled_for' => 'datetime',
            'status' => OrderStatus::class,
            'delivery_mode' => DeliveryMode::class,
            'payment_method' => PaymentMethod::class,
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'kitchen_payable' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'road_distance_meters' => 'integer',
            'estimated_transit_minutes' => 'integer',
            'discount_funded_by' => PromoFunder::class,
            'commission_base' => 'decimal:2',
            'commission_bps' => 'integer',
            'commission_amount' => 'decimal:2',
            'estimated_ready_at' => 'datetime',
            'prep_started_at' => 'datetime',
            'placed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
