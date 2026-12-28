<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE dishes
                ALTER COLUMN availability SET DEFAULT 'preorder';
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE dishes
                ALTER COLUMN availability SET DEFAULT 'ready_now';
        SQL);
    }
};
