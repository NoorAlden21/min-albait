<?php

namespace App\Enums;

enum NotificationType: string
{
    case OrderPlaced = 'order.placed';
    case OrderCancelled = 'order.cancelled';
    case OrderAccepted = 'order.accepted';
    case OrderRejected = 'order.rejected';
    case OrderReadyForPickup = 'order.ready_for_pickup';
    case OrderPickedUp = 'order.picked_up';
    case OrderDelivered = 'order.delivered';
    case ReviewRequested = 'review.requested';
    case ReportOpened = 'report.opened';
    case KitchenSubmitted = 'kitchen.submitted';
    case KitchenApproved = 'kitchen.approved';
    case KitchenRejected = 'kitchen.rejected';
    case WalletTopupRequested = 'topup.requested';
    case WalletTopupConfirmed = 'topup.confirmed';
    case WalletTopupRejected = 'topup.rejected';
}
