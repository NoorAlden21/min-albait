# من البيت — v7 foundations

Backend only. The Flutter apps and the React admin live in other repositories. This document is the memory of schema v7 plus the integrity fixes that landed in the first migrations. Do not reopen product scope from here. If a later change contradicts a rule below, update this file in the same change.

## Stack

- Laravel 13, PHP 8.3, Eloquent
- PostgreSQL 16 with PostGIS, pgcrypto, and btree_gist
- Redis for cache, queue, and sessions
- OSRM is a later client. It is not in this repository yet
- Money is `numeric(18,2)` and whole Syrian pounds. Never float

Boot locally:

```bash
docker compose up -d
php artisan migrate
php artisan db:seed
php artisan test
```

`tests/Feature/SchemaInvariantsTest.php` covers the wallet trigger, self-ordering, money checks, fee-tier overlap, and phone reuse. The compose file publishes Postgres on **5433** so it does not collide with a native PostgreSQL install on 5432. Tests use the `minalbait_test` database.

`config/database.php` sets `PDO::ATTR_EMULATE_PREPARES` on the pgsql connection. Native enum columns reject PDO text parameters unless prepares are emulated.

## Identity

- One phone, many roles (`customer`, `cook`, `driver`, `admin`, `support`)
- A database trigger grants `customer` on every `users` insert. Raw SQL is covered. Do not also insert that role from Eloquent
- `users.phone` is unique only where `deleted_at` is null, so a closed account can register again
- `kitchens.owner_id` stays fully unique. A rejected cook reapplies by updating the same kitchen
- A customer cannot order from their own kitchen. A driver cannot deliver their own order or their own kitchen. Both rules are triggers
- There is no password column. OTP and Sanctum are the next slice, not part of v7

## Money

Customer pays cash on delivery:

```text
kitchen_payable = subtotal - discount
total           = kitchen_payable + delivery_fee
```

The driver fronts `kitchen_payable` to the cook at pickup, collects `total` from the customer, and keeps `delivery_fee`.

Commission:

```text
commission_base   = subtotal - discount    when discount_funded_by = kitchen
commission_base   = subtotal               when discount_funded_by = platform
commission_base   = subtotal               when there is no discount
commission_amount = ROUND(commission_base * commission_bps / 10000, 0)
```

Divide by numeric `10000`, never a float literal. `orders.discount_funded_by` is a snapshot. Settlement must not read the live `promotions` row.

`promo_credit.amount` equals `orders.discount`, and only when the snapshotted funder is `platform`.

Worked example: subtotal 10,000, discount 2,000, delivery fee 1,500, commission 1,800 bps.

| | Kitchen-funded | Platform-funded |
|---|---:|---:|
| Cook receives in cash | 8,000 | 8,000 |
| Customer pays | 9,500 | 9,500 |
| Driver keeps | 1,500 | 1,500 |
| Commission debit | 1,440 | 1,800 |
| Promo credit | none | 2,000 |
| Cook net (cash + wallet) | 6,560 | 8,200 |

8,200 matches a full-price sale (10,000 − 1,800). The platform subsidy sits in `kitchen_wallets`. There is no withdrawal path. The credit only reduces later top-ups, so the cook is short that cash until future commission burns it down.

Wallet rules:

- Ledger amounts are positive. `direction` is `credit` or `debit`
- The `wallet_transactions` insert trigger locks the wallet, sets `balance_after`, and updates `kitchen_wallets.balance`. PHP inserts the row and does not also change `balance`
- The ledger is append-only. Update and delete are rejected
- `balance` may go below zero and below `min_wallet_balance` after the post-delivery debit. Do not add a floor
- Partial unique `(order_id, kind)` covers only `commission`, `promo_credit`, and `commission_refund`, so a second manual adjustment on the same order still works
- A `kitchen_wallets` row is created by trigger when a kitchen is inserted (`ON CONFLICT DO NOTHING`). The Eloquent `wallet()` relation only reads it

## Accepting an order

Inside one database transaction, after `SELECT … FOR UPDATE` on the order and then on that kitchen's wallet:

1. The order status is still `placed`
2. The kitchen status is `approved` and `is_open_now` is true
3. Count of orders in `accepted`, `preparing`, `ready_for_pickup`, `picked_up` is below `max_active_orders`
4. For `scheduled` orders, `accepts_preorders` is true and today's scheduled count is below `max_preorders_per_day` when that cap is set
5. `balance - reserved commissions - this commission_amount >= min_wallet_balance`
6. Reserved commissions are the sum of `commission_amount` on the active statuses above
7. Set status to `accepted` last, then append `order_status_history`

The wallet lock is the per-kitchen mutex. It is what makes concurrent accepts safe under Read Committed. `placed` orders do not count toward the cap. A scheduled order also requires `is_open_now` at accept time: a cook who has toggled closed cannot accept tomorrow's preorder.

Every terminal money move locks the order first. If the status is already terminal, return. Then insert the ledger rows: commission debit, then platform promo credit. Do both in the same transaction as the status change. The partial unique index is the backstop.

That terminal path runs for `delivered`, and for `failed` when `kitchen_paid_at` is not null. Also write `failure_liability`, `driver_compensation` (`kitchen_paid_amount` + `failed_delivery_driver_bonus`), and an `audit_logs` row with action `delivery.reimbursed`. Increment `users.no_show_count` when the customer is at fault.

`failure_liability` does not move cash back from the cook. The cook was already paid. The platform reimburses the driver outside the wallet.

Cancel or reject before accept releases the promo (`promotion_redemptions.reversed_at`) and must not debit commission.

## Placing an order

In the placement transaction:

- Persist `orders.client_request_id` (unique) so a flaky retry does not create a second order
- Create the `deliveries` row as `unassigned` with `driver_earning = delivery_fee`
- Copy the resolved drop-off into `delivery_address_snapshot`: street, district, the coordinates actually priced (pin or district center), and whether distance came from OSRM or straight-line × `osrm_fallback_multiplier`
- Lock the promotion row, enforce `max_uses` and `max_uses_per_user` (ignore redemptions with `reversed_at` set), insert the redemption, increment `used_count`
- Quote the fee by comparing meters to `min_km * 1000` and `max_km * 1000`. Do not round to kilometers first. If no active tier matches, the quote fails. It does not become a free delivery
- `order_number` comes from `order_number_seq`, which starts at 1000 (`MB-1042`)

Dispatch filters drivers by `is_online`, `city_id`, and `max_order_cash >= orders.kitchen_payable`. `max_order_cash` is not null and defaults to 0, which matches no positive payable.

Signup bonus is a `signup_bonus` credit when a kitchen is approved. Creating the zero wallet does not grant it.

`no_show_count >= no_show_block_threshold` blocks ordering while payment is COD only.

Resolving a dispute does not touch the wallet. `refund_amount` is an operations record.

## What the migrations enforce

- Generated `kitchens.location` geography point (`ST_MakePoint(longitude, latitude)`) plus GIST indexes
- Fee-tier `EXCLUDE` on half-open `numrange(min_km, max_km, '[)')` per city, active rows only
- Promo shape: platform (no kitchen, no dish), kitchen, or dish. A dish promo's dish must belong to that kitchen
- `scheduled_for` is set only for `scheduled` orders
- `line_total = unit_price * quantity`
- Whole-pound domains `syp_money` (zero or more) and `syp_balance` (may be negative)
- `picked_up` / `delivered` require `kitchen_paid_at`. `failed` requires `failure_liability`, and other statuses forbid it
- One default address per user
- Confirmed top-ups are unique on `(method, reference)` when reference is present
- Foreign keys are indexed. Financial parents restrict deletes. `orders.address_id` is `ON DELETE SET NULL` because the snapshot remains
- Mutable tables have `updated_at`. Append-only tables do not: `wallet_transactions`, `order_status_history`, `audit_logs`, `kitchen_documents`, `kitchen_verifications`, `user_roles`

## Settings shipped as placeholders

| Key | Value | Meaning |
|---|---|---|
| `default_commission_bps` | `1800` | Schema example, 18.00% |
| `default_signup_bonus` | `0` | No bonus until ops sets one |
| `osrm_fallback_multiplier` | `1.4` | Placeholder until ops confirms |
| `default_preorder_cutoff_minutes` | `1260` | Schema example, 21:00 Asia/Damascus |
| `no_show_block_threshold` | `3` | Placeholder until ops confirms |
| `failed_delivery_driver_bonus` | `0` | No bonus until ops sets one |

`1800` and `1260` are the examples written on the v7 schema. The other four are explicit placeholders, not settled prices.

## Models

PHP backed enums live in `app/Enums` and match the PostgreSQL enum labels. Decimal casts stay strings. `User`, `Kitchen`, `Dish`, and `Order` assign `public_id` in a creating hook. `Order` also assigns `order_number` from the sequence so the in-memory model is complete. Database defaults remain for raw inserts.

`Kitchen::wallet()` and `User::kitchen()` are `hasOne`. `Driver` and `KitchenWallet` use non-incrementing primary keys (`user_id`, `kitchen_id`).

## Not in this slice

- OTP login and Sanctum
- OSRM client and the placement / accept / settlement services
- Opening hours. `is_open_now` is a manual toggle
- A PHP order-status state machine. The database does not reject an illegal jump such as `placed` → `delivered`
- City and district content. Damascus is the launch city; load it when the district list is real
