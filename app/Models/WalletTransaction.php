<?php

namespace App\Models;

use App\Enums\WalletTxDirection;
use App\Enums\WalletTxKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only. balance_after and kitchen_wallets.balance are written by
 * the wallet_transactions_apply trigger. Do not set them in PHP.
 */
#[Fillable(['kitchen_id', 'order_id', 'topup_id', 'kind', 'direction', 'amount', 'note', 'created_by'])]
class WalletTransaction extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (WalletTransaction $transaction): void {
            $transaction->created_at ??= now();
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(KitchenWallet::class, 'kitchen_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function topup(): BelongsTo
    {
        return $this->belongsTo(WalletTopup::class, 'topup_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => WalletTxKind::class,
            'direction' => WalletTxDirection::class,
            'amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }
}
