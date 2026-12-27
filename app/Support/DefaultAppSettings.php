<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class DefaultAppSettings
{
    /**
     * Required keys. 1800 and 1260 are the v7 schema examples.
     * The other values are placeholders until operations confirms them.
     *
     * @return list<array{key: string, value: string, description: string, updated_at: Carbon}>
     */
    public static function rows(): array
    {
        $updatedAt = now();

        return [
            [
                'key' => 'default_commission_bps',
                'value' => '1800',
                'description' => 'Schema example: 1800 basis points = 18.00%. Used when kitchens.commission_rate_bps is null.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'default_signup_bonus',
                'value' => '0',
                'description' => 'Credited when a kitchen is approved, not when the zero wallet row is created. 0 until operations sets a bonus.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'osrm_fallback_multiplier',
                'value' => '1.4',
                'description' => 'Placeholder straight-line multiplier used only when OSRM is unavailable. Operations must confirm.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'default_preorder_cutoff_minutes',
                'value' => '1260',
                'description' => 'Schema example: minutes from midnight in Asia/Damascus (1260 = 21:00). Used when a kitchen leaves preorder_cutoff_minutes null.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'no_show_block_threshold',
                'value' => '3',
                'description' => 'Placeholder. A customer at or above this no_show_count cannot place a COD order. Operations must confirm.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'max_delivery_meters',
                'value' => '8000',
                'description' => 'Customers see and order from kitchens whose priced distance is below this many meters. Default 8 km.',
                'updated_at' => $updatedAt,
            ],
            [
                'key' => 'failed_delivery_driver_bonus',
                'value' => '0',
                'description' => 'Added to kitchen_paid_amount when reimbursing a driver after pickup on a failed delivery. 0 until operations sets a bonus.',
                'updated_at' => $updatedAt,
            ],
        ];
    }
}
