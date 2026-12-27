<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS postgis;
            CREATE EXTENSION IF NOT EXISTS pgcrypto;
            CREATE EXTENSION IF NOT EXISTS btree_gist;

            -- migrate:fresh drops tables but leaves functions and enums behind.
            -- Drop only our objects so PostGIS types stay in place.
            DROP FUNCTION IF EXISTS reviews_match_order() CASCADE;
            DROP FUNCTION IF EXISTS wallet_transactions_immutable() CASCADE;
            DROP FUNCTION IF EXISTS apply_wallet_transaction() CASCADE;
            DROP FUNCTION IF EXISTS prevent_self_delivery() CASCADE;
            DROP FUNCTION IF EXISTS order_status_history_immutable() CASCADE;
            DROP FUNCTION IF EXISTS prevent_self_order() CASCADE;
            DROP FUNCTION IF EXISTS badge_assignment_matches_scope() CASCADE;
            DROP FUNCTION IF EXISTS create_kitchen_wallet() CASCADE;
            DROP FUNCTION IF EXISTS audit_logs_immutable() CASCADE;
            DROP FUNCTION IF EXISTS grant_customer_role() CASCADE;

            DROP DOMAIN IF EXISTS syp_balance;
            DROP DOMAIN IF EXISTS syp_money;

            DROP TYPE IF EXISTS dispute_status;
            DROP TYPE IF EXISTS wallet_tx_direction;
            DROP TYPE IF EXISTS wallet_tx_kind;
            DROP TYPE IF EXISTS topup_status;
            DROP TYPE IF EXISTS failure_liability;
            DROP TYPE IF EXISTS delivery_mode;
            DROP TYPE IF EXISTS delivery_status;
            DROP TYPE IF EXISTS payment_method;
            DROP TYPE IF EXISTS order_status;
            DROP TYPE IF EXISTS order_type;
            DROP TYPE IF EXISTS promo_funder;
            DROP TYPE IF EXISTS promo_type;
            DROP TYPE IF EXISTS badge_scope;
            DROP TYPE IF EXISTS availability_mode;
            DROP TYPE IF EXISTS media_kind;
            DROP TYPE IF EXISTS document_kind;
            DROP TYPE IF EXISTS verification_result;
            DROP TYPE IF EXISTS hygiene_tier;
            DROP TYPE IF EXISTS kitchen_status;
            DROP TYPE IF EXISTS app_role;

            CREATE TYPE app_role AS ENUM ('customer', 'cook', 'driver', 'admin', 'support');
            CREATE TYPE kitchen_status AS ENUM ('pending', 'under_review', 'approved', 'suspended', 'rejected');
            CREATE TYPE hygiene_tier AS ENUM ('none', 'document_verified', 'visited', 'top_rated');
            CREATE TYPE verification_result AS ENUM ('passed', 'failed', 'needs_fix');
            CREATE TYPE document_kind AS ENUM ('national_id', 'kitchen_inspection', 'packaging_sample');
            CREATE TYPE media_kind AS ENUM ('photo', 'video');
            CREATE TYPE availability_mode AS ENUM ('ready_now', 'preorder', 'both');
            CREATE TYPE badge_scope AS ENUM ('kitchen', 'dish');
            CREATE TYPE promo_type AS ENUM ('percent', 'fixed');
            CREATE TYPE promo_funder AS ENUM ('kitchen', 'platform');
            CREATE TYPE order_type AS ENUM ('ready_now', 'scheduled');
            CREATE TYPE order_status AS ENUM (
                'placed', 'accepted', 'rejected', 'preparing', 'ready_for_pickup',
                'picked_up', 'delivered', 'cancelled', 'failed'
            );
            CREATE TYPE payment_method AS ENUM ('cod');
            CREATE TYPE delivery_status AS ENUM (
                'unassigned', 'assigned', 'at_kitchen', 'picked_up', 'delivered', 'failed'
            );
            CREATE TYPE failure_liability AS ENUM ('customer', 'kitchen', 'driver', 'platform');
            CREATE TYPE topup_status AS ENUM ('pending', 'confirmed', 'rejected');
            CREATE TYPE wallet_tx_kind AS ENUM (
                'topup', 'commission', 'commission_refund', 'signup_bonus', 'promo_credit', 'adjustment'
            );
            CREATE TYPE wallet_tx_direction AS ENUM ('credit', 'debit');
            CREATE TYPE dispute_status AS ENUM ('open', 'investigating', 'resolved', 'rejected');

            CREATE DOMAIN syp_money AS numeric(18, 2)
                CONSTRAINT syp_money_whole_nonnegative CHECK (VALUE = ROUND(VALUE, 0) AND VALUE >= 0);

            CREATE DOMAIN syp_balance AS numeric(18, 2)
                CONSTRAINT syp_balance_whole CHECK (VALUE = ROUND(VALUE, 0));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP DOMAIN IF EXISTS syp_balance;
            DROP DOMAIN IF EXISTS syp_money;

            DROP TYPE IF EXISTS dispute_status;
            DROP TYPE IF EXISTS wallet_tx_direction;
            DROP TYPE IF EXISTS wallet_tx_kind;
            DROP TYPE IF EXISTS topup_status;
            DROP TYPE IF EXISTS failure_liability;
            DROP TYPE IF EXISTS delivery_mode;
            DROP TYPE IF EXISTS delivery_status;
            DROP TYPE IF EXISTS payment_method;
            DROP TYPE IF EXISTS order_status;
            DROP TYPE IF EXISTS order_type;
            DROP TYPE IF EXISTS promo_funder;
            DROP TYPE IF EXISTS promo_type;
            DROP TYPE IF EXISTS badge_scope;
            DROP TYPE IF EXISTS availability_mode;
            DROP TYPE IF EXISTS media_kind;
            DROP TYPE IF EXISTS document_kind;
            DROP TYPE IF EXISTS verification_result;
            DROP TYPE IF EXISTS hygiene_tier;
            DROP TYPE IF EXISTS kitchen_status;
            DROP TYPE IF EXISTS app_role;

            DROP EXTENSION IF EXISTS btree_gist;
            DROP EXTENSION IF EXISTS pgcrypto;
            DROP EXTENSION IF EXISTS postgis;
        SQL);
    }
};
