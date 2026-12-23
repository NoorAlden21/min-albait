<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE notifications
                ADD COLUMN public_id uuid;

            UPDATE notifications
                SET public_id = gen_random_uuid()
                WHERE public_id IS NULL;

            ALTER TABLE notifications
                ALTER COLUMN public_id SET NOT NULL,
                ALTER COLUMN public_id SET DEFAULT gen_random_uuid();

            ALTER TABLE notifications
                ADD CONSTRAINT notifications_public_id_unique UNIQUE (public_id);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_public_id_unique;
            ALTER TABLE notifications DROP COLUMN IF EXISTS public_id;
        SQL);
    }
};
