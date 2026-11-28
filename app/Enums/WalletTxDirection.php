<?php

namespace App\Enums;

enum WalletTxDirection: string
{
    case Credit = 'credit';
    case Debit = 'debit';
}
