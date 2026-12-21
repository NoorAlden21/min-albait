<?php

namespace App\Models;

use App\Enums\TopupStatus;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'kitchen_id',
    'amount',
    'currency',
    'method',
    'reference',
    'receipt_storage_key',
    'status',
    'confirmed_by',
    'confirmed_at',
    'rejection_reason',
])]
class WalletTopup extends Model
{
    use HasPublicId;

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(KitchenWallet::class, 'kitchen_id');
    }

    public function kitchen(): BelongsTo
    {
        return $this->belongsTo(Kitchen::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'method', 'code');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(WalletTransaction::class, 'topup_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => TopupStatus::class,
            'confirmed_at' => 'datetime',
        ];
    }
}
