<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE reviews
                ADD COLUMN public_id uuid,
                ADD COLUMN rating integer;

            UPDATE reviews
            SET public_id = gen_random_uuid()
            WHERE public_id IS NULL;

            UPDATE reviews
            SET rating = GREATEST(1, LEAST(5, ROUND((rating_food + rating_hygiene) / 2.0)))
            WHERE rating IS NULL;

            ALTER TABLE reviews
                ALTER COLUMN public_id SET DEFAULT gen_random_uuid(),
                ALTER COLUMN public_id SET NOT NULL,
                ALTER COLUMN rating SET NOT NULL,
                ADD CONSTRAINT reviews_public_id_unique UNIQUE (public_id),
                ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5),
                DROP CONSTRAINT reviews_rating_food_check,
                DROP CONSTRAINT reviews_rating_hygiene_check,
                DROP CONSTRAINT reviews_rating_driver_check,
                DROP COLUMN rating_food,
                DROP COLUMN rating_hygiene,
                DROP COLUMN rating_driver;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE reviews
                ADD COLUMN rating_food integer,
                ADD COLUMN rating_hygiene integer,
                ADD COLUMN rating_driver integer;

            UPDATE reviews
            SET rating_food = rating,
                rating_hygiene = rating
            WHERE rating_food IS NULL;

            ALTER TABLE reviews
                ALTER COLUMN rating_food SET NOT NULL,
                ALTER COLUMN rating_hygiene SET NOT NULL,
                ADD CONSTRAINT reviews_rating_food_check CHECK (rating_food BETWEEN 1 AND 5),
                ADD CONSTRAINT reviews_rating_hygiene_check CHECK (rating_hygiene BETWEEN 1 AND 5),
                ADD CONSTRAINT reviews_rating_driver_check CHECK (
                    rating_driver IS NULL OR rating_driver BETWEEN 1 AND 5
                ),
                DROP CONSTRAINT reviews_rating_check,
                DROP CONSTRAINT reviews_public_id_unique,
                DROP COLUMN rating,
                DROP COLUMN public_id;
        SQL);
    }
};
