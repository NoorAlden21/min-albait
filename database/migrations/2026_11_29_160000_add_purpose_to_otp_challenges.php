<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE otp_challenges
                ADD COLUMN purpose text NOT NULL DEFAULT 'login';

            ALTER TABLE otp_challenges
                ADD CONSTRAINT otp_challenges_purpose_check
                CHECK (purpose IN ('login', 'phone_current', 'phone_new'));

            CREATE INDEX otp_challenges_phone_purpose_id_idx
                ON otp_challenges (phone, purpose, id DESC);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS otp_challenges_phone_purpose_id_idx;
            ALTER TABLE otp_challenges DROP CONSTRAINT IF EXISTS otp_challenges_purpose_check;
            ALTER TABLE otp_challenges DROP COLUMN IF EXISTS purpose;
        SQL);
    }
};
