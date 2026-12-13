<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE delivery_fee_tiers
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE delivery_fee_tiers
                ADD CONSTRAINT delivery_fee_tiers_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE delivery_fee_tiers DROP CONSTRAINT IF EXISTS delivery_fee_tiers_public_id_unique;
            ALTER TABLE delivery_fee_tiers DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
