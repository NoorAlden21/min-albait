<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Preparing = 'preparing';
    case ReadyForPickup = 'ready_for_pickup';
    case PickedUp = 'picked_up';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    /**
     * Statuses whose commission is reserved against the kitchen wallet.
     *
     * @return list<self>
     */
    public static function reservingCommission(): array
    {
        return [
            self::Accepted,
            self::Preparing,
            self::ReadyForPickup,
            self::PickedUp,
        ];
    }

    /**
     * Statuses that occupy the kitchen's cooking cap.
     *
     * @return list<self>
     */
    public static function cooking(): array
    {
        return [
            self::Accepted,
            self::Preparing,
        ];
    }

    /**
     * Statuses a customer may report.
     *
     * @return list<self>
     */
    public static function reportable(): array
    {
        return [
            self::Accepted,
            self::Preparing,
            self::ReadyForPickup,
            self::PickedUp,
            self::Delivered,
            self::Failed,
        ];
    }
}
