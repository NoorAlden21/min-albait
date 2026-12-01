<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE dish_categories
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE dish_categories
                ADD CONSTRAINT dish_categories_public_id_unique UNIQUE (public_id);

            ALTER TABLE cuisines
                ADD COLUMN public_id uuid NOT NULL DEFAULT gen_random_uuid();

            ALTER TABLE cuisines
                ADD CONSTRAINT cuisines_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE cuisines DROP CONSTRAINT IF EXISTS cuisines_public_id_unique;
            ALTER TABLE cuisines DROP COLUMN IF EXISTS public_id;
            ALTER TABLE dish_categories DROP CONSTRAINT IF EXISTS dish_categories_public_id_unique;
            ALTER TABLE dish_categories DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
