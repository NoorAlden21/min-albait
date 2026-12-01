<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE cities
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE cities
                ADD CONSTRAINT cities_public_id_unique UNIQUE (public_id);

            ALTER TABLE districts
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE districts
                ADD CONSTRAINT districts_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE districts DROP CONSTRAINT IF EXISTS districts_public_id_unique;
            ALTER TABLE districts DROP COLUMN IF EXISTS public_id;
            ALTER TABLE cities DROP CONSTRAINT IF EXISTS cities_public_id_unique;
            ALTER TABLE cities DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
