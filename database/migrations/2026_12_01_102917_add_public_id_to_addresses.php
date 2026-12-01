<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE addresses
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE addresses
                ADD CONSTRAINT addresses_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE addresses DROP CONSTRAINT IF EXISTS addresses_public_id_unique;
            ALTER TABLE addresses DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
