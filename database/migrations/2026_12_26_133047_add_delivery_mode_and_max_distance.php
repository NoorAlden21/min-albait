<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TYPE delivery_mode AS ENUM ('kitchen', 'platform');

            ALTER TABLE kitchens
                ADD COLUMN delivery_mode delivery_mode NOT NULL DEFAULT 'kitchen';

            ALTER TABLE orders
                ADD COLUMN delivery_mode delivery_mode;
        SQL);

        DB::table('app_settings')->insertOrIgnore([
            'key' => 'max_delivery_meters',
            'value' => '8000',
            'description' => 'Customers see and order from kitchens whose priced distance is below this many meters. Default 8 km.',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE orders DROP COLUMN IF EXISTS delivery_mode;
            ALTER TABLE kitchens DROP COLUMN IF EXISTS delivery_mode;
            DROP TYPE IF EXISTS delivery_mode;
        SQL);

        DB::table('app_settings')->where('key', 'max_delivery_meters')->delete();
    }
};
