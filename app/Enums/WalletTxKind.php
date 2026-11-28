<?php

namespace App\Enums;

enum WalletTxKind: string
{
    case Topup = 'topup';
    case Commission = 'commission';
    case CommissionRefund = 'commission_refund';
    case SignupBonus = 'signup_bonus';
    case PromoCredit = 'promo_credit';
    case Adjustment = 'adjustment';
}
