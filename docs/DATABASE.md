# Database Schema Documentation

Complete database schema reference for the Trading Platform.

---

## Table of Contents

- [Overview](#overview)
- [Tables](#tables)
  - [users](#users)
  - [assets](#assets)
  - [orders](#orders)
  - [trades](#trades)
- [Relationships](#relationships)
- [Indexes](#indexes)
- [Migrations](#migrations)

---

## Overview

The database is designed for a cryptocurrency trading platform with:
- **High precision decimals**: 8 decimal places for financial data
- **Atomic transactions**: All balance operations are transactional
- **Concurrency safety**: Row locking for race condition prevention
- **Audit trail**: Timestamps on all tables

### Entity Relationship Diagram

```
┌─────────────────────────────────────────────────────────────────────────┐
│                              USERS                                       │
│  ┌────────────────────────────────────────────────────────────────────┐ │
│  │ id | name | email | password | balance | created_at | updated_at  │ │
│  └────────────────────────────────────────────────────────────────────┘ │
│         │                                                                │
│         │ 1:N                                                            │
│         ▼                                                                │
│  ┌────────────────────────────────────────────────────────────────────┐ │
│  │                            ASSETS                                  │ │
│  │ id | user_id | symbol | amount | locked_amount | created | updated │ │
│  └────────────────────────────────────────────────────────────────────┘ │
│         │                                                                │
│         │ 1:N                                                            │
│         ▼                                                                │
│  ┌────────────────────────────────────────────────────────────────────┐ │
│  │                            ORDERS                                  │ │
│  │ id | user_id | symbol | side | price | amount | locked_value |     │ │
│  │    | status | created_at | updated_at                              │ │
│  └────────────────────────────────────────────────────────────────────┘ │
│         │                                                                │
│         │ 1:N (buy_order, sell_order)                                    │
│         ▼                                                                │
│  ┌────────────────────────────────────────────────────────────────────┐ │
│  │                            TRADES                                  │ │
│  │ id | buy_order_id | sell_order_id | buyer_id | seller_id |         │ │
│  │    | symbol | price | amount | total_value | commission |          │ │
│  │    | created_at | updated_at                                       │ │
│  └────────────────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────────────┘
```

---

## Tables

### users

Stores user account information and USD balance.

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | Primary key |
| `name` | VARCHAR(255) | NO | - | User's display name |
| `email` | VARCHAR(255) | NO | - | Unique email address |
| `email_verified_at` | TIMESTAMP | YES | NULL | Email verification time |
| `password` | VARCHAR(255) | NO | - | Bcrypt hashed password |
| `balance` | DECIMAL(18,8) | NO | 0.00000000 | USD balance |
| `remember_token` | VARCHAR(100) | YES | NULL | Session remember token |
| `created_at` | TIMESTAMP | YES | NULL | Account creation time |
| `updated_at` | TIMESTAMP | YES | NULL | Last update time |

**Constraints:**
- `PRIMARY KEY (id)`
- `UNIQUE (email)`

**Example:**
```sql
INSERT INTO users (name, email, password, balance) VALUES 
('John Trader', 'john@example.com', '$2y$10$...', 10000.00000000);
```

---

### assets

Stores user cryptocurrency holdings.

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | Primary key |
| `user_id` | BIGINT UNSIGNED | NO | - | Foreign key to users |
| `symbol` | VARCHAR(10) | NO | - | Asset symbol (BTC, ETH) |
| `amount` | DECIMAL(18,8) | NO | 0.00000000 | Available amount |
| `locked_amount` | DECIMAL(18,8) | NO | 0.00000000 | Locked in open orders |
| `created_at` | TIMESTAMP | YES | NULL | Creation time |
| `updated_at` | TIMESTAMP | YES | NULL | Last update time |

**Constraints:**
- `PRIMARY KEY (id)`
- `FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `UNIQUE (user_id, symbol)`

**Business Rules:**
- `amount >= 0` - Cannot have negative balance
- `locked_amount >= 0` - Cannot lock negative amount
- When selling: `amount` is moved to `locked_amount`
- When order is cancelled: `locked_amount` is returned to `amount`
- When trade executes: `locked_amount` is transferred to buyer

**Example:**
```sql
INSERT INTO assets (user_id, symbol, amount, locked_amount) VALUES 
(1, 'BTC', 0.50000000, 0.10000000);  -- 0.5 BTC, 0.1 locked in sell order
```

---

### orders

Stores limit orders (buy/sell).

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | Primary key |
| `user_id` | BIGINT UNSIGNED | NO | - | Foreign key to users |
| `symbol` | VARCHAR(10) | NO | - | Trading pair (BTC, ETH) |
| `side` | ENUM('buy','sell') | NO | - | Order direction |
| `price` | DECIMAL(18,8) | NO | - | Limit price in USD |
| `amount` | DECIMAL(18,8) | NO | - | Order quantity |
| `locked_value` | DECIMAL(18,8) | NO | 0.00000000 | Locked USD (buy orders) |
| `status` | TINYINT UNSIGNED | NO | 1 | Order status |
| `created_at` | TIMESTAMP | YES | NULL | Order creation time |
| `updated_at` | TIMESTAMP | YES | NULL | Last update time |

**Status Values:**

| Value | Constant | Description |
|-------|----------|-------------|
| 1 | `STATUS_OPEN` | Active, can be matched |
| 2 | `STATUS_FILLED` | Fully executed |
| 3 | `STATUS_CANCELLED` | Cancelled by user |

**Constraints:**
- `PRIMARY KEY (id)`
- `FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `INDEX (symbol, side, status, price)` - For efficient matching queries

**Business Rules:**

For **BUY** orders:
- `locked_value = price * amount` (USD locked from user balance)
- When cancelled: `locked_value` returned to `users.balance`
- When matched: actual cost (at seller's price + commission) deducted

For **SELL** orders:
- `locked_value = 0` (no USD locked)
- Assets moved from `assets.amount` to `assets.locked_amount`
- When cancelled: `assets.locked_amount` returned to `assets.amount`
- When matched: `assets.locked_amount` transferred to buyer

**Example:**
```sql
-- Buy order: 0.1 BTC at $50,000
INSERT INTO orders (user_id, symbol, side, price, amount, locked_value, status) VALUES 
(1, 'BTC', 'buy', 50000.00000000, 0.10000000, 5000.00000000, 1);

-- Sell order: 0.1 BTC at $52,000
INSERT INTO orders (user_id, symbol, side, price, amount, locked_value, status) VALUES 
(2, 'BTC', 'sell', 52000.00000000, 0.10000000, 0.00000000, 1);
```

---

### trades

Stores executed trades (matches).

| Column | Type | Nullable | Default | Description |
|--------|------|----------|---------|-------------|
| `id` | BIGINT UNSIGNED | NO | AUTO_INCREMENT | Primary key |
| `buy_order_id` | BIGINT UNSIGNED | NO | - | Foreign key to buy order |
| `sell_order_id` | BIGINT UNSIGNED | NO | - | Foreign key to sell order |
| `buyer_id` | BIGINT UNSIGNED | NO | - | Foreign key to buyer |
| `seller_id` | BIGINT UNSIGNED | NO | - | Foreign key to seller |
| `symbol` | VARCHAR(10) | NO | - | Traded asset |
| `price` | DECIMAL(18,8) | NO | - | Execution price |
| `amount` | DECIMAL(18,8) | NO | - | Trade quantity |
| `total_value` | DECIMAL(18,8) | NO | - | price × amount |
| `commission` | DECIMAL(18,8) | NO | - | 1.5% fee |
| `created_at` | TIMESTAMP | YES | NULL | Execution time |
| `updated_at` | TIMESTAMP | YES | NULL | Last update time |

**Constraints:**
- `PRIMARY KEY (id)`
- `FOREIGN KEY (buy_order_id) REFERENCES orders(id)`
- `FOREIGN KEY (sell_order_id) REFERENCES orders(id)`
- `FOREIGN KEY (buyer_id) REFERENCES users(id)`
- `FOREIGN KEY (seller_id) REFERENCES users(id)`
- `INDEX (symbol, created_at)` - For market statistics
- `INDEX (buyer_id)` - For user trade history
- `INDEX (seller_id)` - For user trade history

**Commission Calculation:**
```
commission = total_value × 0.015  (1.5%)
```

**Financial Distribution:**
- Buyer pays: `total_value + commission`
- Seller receives: `total_value - commission`
- Platform keeps: `commission × 2` (from both sides)

**Example:**
```sql
-- Trade: 0.01 BTC at $95,000
INSERT INTO trades (
    buy_order_id, sell_order_id, buyer_id, seller_id,
    symbol, price, amount, total_value, commission
) VALUES (
    10, 8, 1, 2,
    'BTC', 95000.00000000, 0.01000000, 950.00000000, 14.25000000
);
```

---

## Relationships

### User Relationships

```php
// User.php
public function assets(): HasMany
{
    return $this->hasMany(Asset::class);
}

public function orders(): HasMany
{
    return $this->hasMany(Order::class);
}

public function buyTrades(): HasMany
{
    return $this->hasMany(Trade::class, 'buyer_id');
}

public function sellTrades(): HasMany
{
    return $this->hasMany(Trade::class, 'seller_id');
}
```

### Order Relationships

```php
// Order.php
public function user(): BelongsTo
{
    return $this->belongsTo(User::class);
}
```

### Trade Relationships

```php
// Trade.php
public function buyOrder(): BelongsTo
{
    return $this->belongsTo(Order::class, 'buy_order_id');
}

public function sellOrder(): BelongsTo
{
    return $this->belongsTo(Order::class, 'sell_order_id');
}

public function buyer(): BelongsTo
{
    return $this->belongsTo(User::class, 'buyer_id');
}

public function seller(): BelongsTo
{
    return $this->belongsTo(User::class, 'seller_id');
}
```

---

## Indexes

### Performance Indexes

```sql
-- Orderbook query optimization
CREATE INDEX idx_orders_matching ON orders (symbol, side, status, price);

-- Trade history by user
CREATE INDEX idx_trades_buyer ON trades (buyer_id, created_at);
CREATE INDEX idx_trades_seller ON trades (seller_id, created_at);

-- Market statistics
CREATE INDEX idx_trades_market ON trades (symbol, created_at);
```

### Query Examples

**Find matching sell orders for buy:**
```sql
SELECT * FROM orders
WHERE symbol = 'BTC'
  AND side = 'sell'
  AND status = 1
  AND price <= 50000.00
  AND amount = 0.10000000
ORDER BY price ASC, created_at ASC
LIMIT 1;
```

**Get orderbook:**
```sql
SELECT side, price, SUM(amount) as total_amount, COUNT(*) as order_count
FROM orders
WHERE symbol = 'BTC' AND status = 1
GROUP BY side, price
ORDER BY 
  CASE WHEN side = 'sell' THEN price END ASC,
  CASE WHEN side = 'buy' THEN price END DESC;
```

**Market statistics (24h):**
```sql
SELECT 
  symbol,
  MAX(price) as high,
  MIN(price) as low,
  SUM(amount) as volume,
  SUM(total_value) as volume_usd,
  (SELECT price FROM trades t2 
   WHERE t2.symbol = trades.symbol 
   ORDER BY created_at DESC LIMIT 1) as last_price
FROM trades
WHERE symbol = 'BTC'
  AND created_at >= NOW() - INTERVAL 24 HOUR
GROUP BY symbol;
```

---

## Migrations

### Migration Files

```
database/migrations/
├── 0001_01_01_000000_create_users_table.php
├── 0001_01_01_000001_create_cache_table.php
├── 0001_01_01_000002_create_jobs_table.php
├── 2025_12_11_055415_create_personal_access_tokens_table.php
├── 2025_12_11_055504_add_balance_to_users_table.php
├── 2025_12_11_055505_create_assets_table.php
├── 2025_12_11_055505_create_orders_table.php
└── 2025_12_11_055505_create_trades_table.php
```

### Key Migration: Orders Table

```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('symbol', 10);
    $table->enum('side', ['buy', 'sell']);
    $table->decimal('price', 18, 8);
    $table->decimal('amount', 18, 8);
    $table->decimal('locked_value', 18, 8)->default(0);
    $table->unsignedTinyInteger('status')->default(1);
    $table->timestamps();
    
    // Composite index for efficient matching
    $table->index(['symbol', 'side', 'status', 'price']);
});
```

### Running Migrations

```bash
# Run all migrations
php artisan migrate

# Fresh migration (drops all tables)
php artisan migrate:fresh

# With seeding
php artisan migrate:fresh --seed

# Rollback last migration
php artisan migrate:rollback

# Check migration status
php artisan migrate:status
```

---

## Data Integrity

### Transaction Example

```php
DB::transaction(function () use ($order) {
    // Lock rows to prevent race conditions
    $buyOrder = Order::lockForUpdate()->find($buyOrderId);
    $sellOrder = Order::lockForUpdate()->find($sellOrderId);
    $buyer = User::lockForUpdate()->find($buyerId);
    $seller = User::lockForUpdate()->find($sellerId);
    
    // Execute trade...
}, 5); // Retry up to 5 times on deadlock
```

### Decimal Precision

All financial values use `DECIMAL(18,8)`:
- **18 total digits**: Supports values up to 9,999,999,999.99999999
- **8 decimal places**: Matches cryptocurrency precision (satoshis)

Example maximum values:
- Balance: $9,999,999,999.99999999
- BTC amount: 9,999,999,999.99999999 BTC
- Price: $9,999,999,999.99999999 per unit

