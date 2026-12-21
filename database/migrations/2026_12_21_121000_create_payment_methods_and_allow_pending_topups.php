<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('code', 40)->unique();
            $table->string('name_ar', 200);
            $table->string('recipient_name', 200);
            $table->string('account_code', 100);
            $table->string('instructions_ar', 500);
            $table->text('logo_url')->nullable();
            $table->text('qr_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE wallet_topups ALTER COLUMN amount DROP NOT NULL;
            ALTER TABLE wallet_topups ADD COLUMN rejection_reason text;
            ALTER TABLE wallet_topups DROP CONSTRAINT wallet_topups_confirmed_check;
            ALTER TABLE wallet_topups ADD CONSTRAINT wallet_topups_status_check CHECK (
                (status = 'pending' AND amount IS NULL AND confirmed_at IS NULL AND rejection_reason IS NULL)
                OR (status = 'confirmed' AND amount IS NOT NULL AND confirmed_at IS NOT NULL AND rejection_reason IS NULL)
                OR (status = 'rejected' AND confirmed_at IS NULL AND rejection_reason IS NOT NULL)
            );
            DROP INDEX wallet_topups_confirmed_reference_unique;
            CREATE UNIQUE INDEX wallet_topups_open_reference_unique
                ON wallet_topups (method, reference)
                WHERE status IN ('pending', 'confirmed') AND reference IS NOT NULL;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS wallet_topups_open_reference_unique;
            CREATE UNIQUE INDEX wallet_topups_confirmed_reference_unique
                ON wallet_topups (method, reference)
                WHERE status = 'confirmed' AND reference IS NOT NULL;
            ALTER TABLE wallet_topups DROP CONSTRAINT IF EXISTS wallet_topups_status_check;
            ALTER TABLE wallet_topups ADD CONSTRAINT wallet_topups_confirmed_check CHECK (
                status <> 'confirmed' OR confirmed_at IS NOT NULL
            );
            ALTER TABLE wallet_topups DROP COLUMN IF EXISTS rejection_reason;
            ALTER TABLE wallet_topups ALTER COLUMN amount SET NOT NULL;
        SQL);

        Schema::dropIfExists('payment_methods');
    }
};
