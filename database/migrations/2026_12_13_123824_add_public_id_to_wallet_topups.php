<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE wallet_topups
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE wallet_topups
                ADD CONSTRAINT wallet_topups_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE wallet_topups DROP CONSTRAINT IF EXISTS wallet_topups_public_id_unique;
            ALTER TABLE wallet_topups DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
