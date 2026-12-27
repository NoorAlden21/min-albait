<?php

namespace App\Models;

use App\Enums\DisputeStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'order_id',
    'raised_by',
    'category_id',
    'category',
    'description',
    'status',
    'resolution',
    'refund_amount',
    'resolved_by',
    'resolved_at',
])]
class Dispute extends Model
{
    use HasPublicId;

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function categoryRecord(): BelongsTo
    {
        return $this->belongsTo(ReportCategory::class, 'category_id');
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'refund_amount' => 'decimal:2',
            'resolved_at' => 'datetime',
        ];
    }
}
