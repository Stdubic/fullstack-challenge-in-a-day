# Architecture Overview

This document describes the high-level architecture and design decisions of the Trading Platform.

---

## Table of Contents

- [System Overview](#system-overview)
- [Technology Stack](#technology-stack)
- [Application Layers](#application-layers)
- [Database Design](#database-design)
- [Order Matching Engine](#order-matching-engine)
- [Real-Time Communication](#real-time-communication)
- [Caching Strategy](#caching-strategy)
- [Security Architecture](#security-architecture)
- [Concurrency Handling](#concurrency-handling)

---

## System Overview

```
┌─────────────────────────────────────────────────────────────────────────┐
│                              Frontend                                    │
│                     Vue.js 3 + Composition API                          │
│                          + Tailwind CSS                                 │
└──────────────────────────────┬──────────────────────────────────────────┘
                               │ HTTP/WebSocket
                               ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                           API Gateway                                    │
│                     Laravel + Sanctum Auth                              │
│                       + Rate Limiting                                   │
└──────────────────────────────┬──────────────────────────────────────────┘
                               │
        ┌──────────────────────┼──────────────────────┐
        ▼                      ▼                      ▼
┌───────────────┐    ┌─────────────────┐    ┌─────────────────┐
│  Controllers  │    │    Services     │    │     Events      │
│  - Order      │───▶│  - Matching     │───▶│  - OrderMatched │
│  - Profile    │    │    Engine       │    └────────┬────────┘
│  - Trade      │    └─────────────────┘             │
│  - Market     │                                    │ Pusher
└───────────────┘                                    ▼
        │                                   ┌─────────────────┐
        │                                   │   WebSocket     │
        ▼                                   │   (Pusher)      │
┌─────────────────────────────────────┐     └─────────────────┘
│            Database                 │
│      MySQL 8.0 / PostgreSQL         │
│  (users, assets, orders, trades)    │
└─────────────────────────────────────┘
        ▲
        │
┌───────┴───────┐
│    Redis      │
│  - Caching    │
│  - Sessions   │
│  - Queues     │
└───────────────┘
```

---

## Technology Stack

### Backend

| Component | Technology | Purpose |
|-----------|------------|---------|
| Framework | Laravel 12 | API development, ORM, validation |
| PHP | 8.2+ | Language runtime |
| Authentication | Laravel Sanctum | Session-based API auth |
| Database | MySQL 8.0 | Persistent storage |
| Cache | Redis 7 | Caching, sessions, queues |
| Broadcasting | Pusher | Real-time WebSocket events |
| Queue | Laravel Queue | Background job processing |
| API Docs | L5-Swagger | OpenAPI documentation |

### Frontend

| Component | Technology | Purpose |
|-----------|------------|---------|
| Framework | Vue.js 3 | UI components |
| API Style | Composition API | Component logic |
| Styling | Tailwind CSS v4 | Utility-first CSS |
| Build Tool | Vite | Asset bundling |
| Charts | Chart.js | Price visualization |
| WebSocket | Laravel Echo | Real-time updates |

### Testing

| Type | Technology | Coverage |
|------|------------|----------|
| Backend Unit | Pest | Services, models |
| Backend Feature | Pest | API endpoints |
| Frontend Unit | Vitest | Components |
| E2E | Playwright | User flows |

---

## Application Layers

### 1. HTTP Layer (Controllers)

Controllers handle HTTP requests and delegate to services:

```
app/Http/Controllers/Api/
├── OrderController.php      # Order CRUD + matching
├── ProfileController.php    # User profile & assets
├── TradeController.php      # Trade history
├── MarketController.php     # Market statistics
└── PriceHistoryController.php # Chart data
```

**Responsibilities:**
- Request validation (via Form Requests)
- Authentication checks
- Response formatting
- Cache management

### 2. Form Requests (Validation)

```
app/Http/Requests/
├── StoreOrderRequest.php    # Create order validation
├── CancelOrderRequest.php   # Cancel order authorization
├── GetTradesRequest.php     # Trade query validation
└── GetMarketStatsRequest.php # Market stats validation
```

**Example validation rules:**
```php
public function rules(): array
{
    return [
        'symbol' => 'required|string|in:BTC,ETH',
        'side' => 'required|string|in:buy,sell',
        'price' => 'required|numeric|min:0.00000001',
        'amount' => 'required|numeric|min:0.00000001',
    ];
}
```

### 3. Service Layer

Business logic is encapsulated in services:

```
app/Services/
└── OrderMatchingService.php  # Order matching engine
```

**Single Responsibility:**
- `OrderMatchingService`: Handles order matching, trade execution, commission calculation

### 4. Model Layer

Eloquent models represent database entities:

```
app/Models/
├── User.php    # User with balance
├── Asset.php   # Crypto holdings
├── Order.php   # Buy/sell orders
└── Trade.php   # Executed trades
```

### 5. Event Layer

Events for real-time broadcasting:

```
app/Events/
└── OrderMatched.php  # Broadcast when trade executes
```

---

## Database Design

### Entity Relationship Diagram

```
┌───────────────┐       ┌───────────────┐       ┌───────────────┐
│    users      │       │    orders     │       │    trades     │
├───────────────┤       ├───────────────┤       ├───────────────┤
│ id            │◄──────│ user_id       │       │ id            │
│ name          │       │ id            │◄──────│ buy_order_id  │
│ email         │       │ symbol        │◄──────│ sell_order_id │
│ password      │       │ side          │       │ buyer_id      │──►
│ balance       │       │ price         │       │ seller_id     │──►
│ created_at    │       │ amount        │       │ symbol        │
│ updated_at    │       │ locked_value  │       │ price         │
└───────┬───────┘       │ status        │       │ amount        │
        │               │ created_at    │       │ total_value   │
        │               │ updated_at    │       │ commission    │
        │               └───────────────┘       │ created_at    │
        │                                       │ updated_at    │
        │                                       └───────────────┘
        │
        │
        ▼
┌───────────────┐
│    assets     │
├───────────────┤
│ id            │
│ user_id       │
│ symbol        │
│ amount        │
│ locked_amount │
│ created_at    │
│ updated_at    │
└───────────────┘
```

### Table Specifications

#### `users`

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT | Primary key |
| name | VARCHAR(255) | User's name |
| email | VARCHAR(255) | Unique email |
| password | VARCHAR(255) | Hashed password |
| balance | DECIMAL(18,8) | USD balance |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

#### `assets`

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT | Primary key |
| user_id | BIGINT FK | Owner reference |
| symbol | VARCHAR(10) | Asset symbol (BTC, ETH) |
| amount | DECIMAL(18,8) | Available amount |
| locked_amount | DECIMAL(18,8) | Locked in orders |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

**Indexes:** `UNIQUE(user_id, symbol)`

#### `orders`

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT | Primary key |
| user_id | BIGINT FK | Owner reference |
| symbol | VARCHAR(10) | Trading pair |
| side | ENUM('buy','sell') | Order direction |
| price | DECIMAL(18,8) | Limit price |
| amount | DECIMAL(18,8) | Order quantity |
| locked_value | DECIMAL(18,8) | Locked USD (buy orders) |
| status | TINYINT | 1=open, 2=filled, 3=cancelled |
| created_at | TIMESTAMP | Creation time |
| updated_at | TIMESTAMP | Last update |

**Indexes:** `INDEX(symbol, side, status, price)` for efficient matching

#### `trades`

| Column | Type | Description |
|--------|------|-------------|
| id | BIGINT | Primary key |
| buy_order_id | BIGINT FK | Buy order reference |
| sell_order_id | BIGINT FK | Sell order reference |
| buyer_id | BIGINT FK | Buyer user |
| seller_id | BIGINT FK | Seller user |
| symbol | VARCHAR(10) | Asset symbol |
| price | DECIMAL(18,8) | Execution price |
| amount | DECIMAL(18,8) | Trade quantity |
| total_value | DECIMAL(18,8) | USD value |
| commission | DECIMAL(18,8) | Fee charged |
| created_at | TIMESTAMP | Execution time |
| updated_at | TIMESTAMP | Last update |

---

## Order Matching Engine

### Flow Diagram

```
                    ┌─────────────────┐
                    │  New Order      │
                    │  Submitted      │
                    └────────┬────────┘
                             │
                             ▼
                    ┌─────────────────┐
                    │  Validate       │
                    │  Balance/Assets │
                    └────────┬────────┘
                             │
                    ┌────────┴────────┐
                    │    Side?        │
                    └────────┬────────┘
                             │
            ┌────────────────┼────────────────┐
            ▼                                 ▼
    ┌───────────────┐               ┌───────────────┐
    │   BUY ORDER   │               │  SELL ORDER   │
    │ Lock USD      │               │ Lock Asset    │
    └───────┬───────┘               └───────┬───────┘
            │                               │
            ▼                               ▼
    ┌───────────────┐               ┌───────────────┐
    │ Find SELL     │               │ Find BUY      │
    │ price <= buy  │               │ price >= sell │
    │ amount = buy  │               │ amount = sell │
    └───────┬───────┘               └───────┬───────┘
            │                               │
            └───────────────┬───────────────┘
                            │
                   ┌────────┴────────┐
                   │  Match Found?   │
                   └────────┬────────┘
                            │
            ┌───────────────┼───────────────┐
            ▼               │               ▼
    ┌───────────────┐       │       ┌───────────────┐
    │   No Match    │       │       │    Match!     │
    │ Order Stays   │       │       │ Execute Trade │
    │   OPEN        │       │       └───────┬───────┘
    └───────────────┘       │               │
                            │               ▼
                            │       ┌───────────────┐
                            │       │ Update Status │
                            │       │ Transfer $$   │
                            │       │ Transfer Coin │
                            │       │ Create Trade  │
                            │       │ Broadcast     │
                            │       └───────────────┘
```

### Matching Algorithm

```php
// Find matching order for a BUY
Order::where('symbol', $order->symbol)
    ->where('side', 'sell')
    ->where('status', Order::STATUS_OPEN)
    ->where('price', '<=', $order->price)    // Price matches
    ->where('amount', $order->amount)         // Full match only
    ->orderBy('price', 'asc')                // Best price first
    ->orderBy('created_at', 'asc')           // FIFO for same price
    ->first();
```

### Commission Calculation

```php
const COMMISSION_RATE = 0.015; // 1.5%

$totalValue = $amount * $price;
$commission = $totalValue * COMMISSION_RATE;

// Buyer: pays total + commission
$buyer->decrement('balance', $totalValue + $commission);

// Seller: receives total - commission
$seller->increment('balance', $totalValue - $commission);
```

---

## Real-Time Communication

### Event Flow

```
┌─────────────┐    ┌──────────────┐    ┌─────────────┐    ┌─────────────┐
│   Trade     │    │ OrderMatched │    │   Pusher    │    │  Frontend   │
│  Executed   │───▶│    Event     │───▶│   Server    │───▶│   Client    │
└─────────────┘    └──────────────┘    └─────────────┘    └─────────────┘
```

### Channel Structure

| Channel | Type | Purpose |
|---------|------|---------|
| `private-user.{id}` | Private | Personal trade notifications |

### Event Payload

```php
class OrderMatched implements ShouldBroadcast
{
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel("user.{$this->trade->buyer_id}"),
            new PrivateChannel("user.{$this->trade->seller_id}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.matched';
    }
}
```

---

## Caching Strategy

### Cache Keys

| Key Pattern | TTL | Purpose |
|-------------|-----|---------|
| `orderbook:{symbol}:{side}` | 2s | Orderbook data |
| `market:stats:{symbol}:{hours}` | 5s | Market statistics |
| `market:ticker:{symbol}` | 2s | Ticker data |

### Cache Invalidation

Cache is cleared on:
- Order creation
- Order cancellation
- Trade execution

```php
// Clear cache after order creation
Cache::forget("orderbook:{$order->symbol}:all");
Cache::forget("orderbook:{$order->symbol}:buy");
Cache::forget("orderbook:{$order->symbol}:sell");
```

---

## Security Architecture

### Authentication Flow

```
┌────────┐    ┌──────────────┐    ┌───────────┐
│ Client │───▶│ GET /csrf    │───▶│  Cookie   │
│        │    │   -cookie    │    │  Session  │
└────────┘    └──────────────┘    └───────────┘
     │                                  │
     │         ┌──────────────┐         │
     └────────▶│ POST /login  │◀────────┘
               │ + CSRF Token │
               └──────────────┘
                      │
                      ▼
               ┌──────────────┐
               │  Sanctum     │
               │  Session     │
               │  Cookie      │
               └──────────────┘
```

### Security Layers

1. **CSRF Protection**: All state-changing requests require CSRF token
2. **Rate Limiting**: Throttled endpoints prevent abuse
3. **Input Validation**: Form Requests validate all input
4. **SQL Injection**: Eloquent ORM with parameterized queries
5. **Row Locking**: Prevents race conditions
6. **Authorization**: Ownership checks on all resources

---

## Concurrency Handling

### Race Condition Prevention

```php
DB::transaction(function () use ($order) {
    // Lock orders for update
    $order = Order::lockForUpdate()->find($order->id);
    $counterOrder = Order::lockForUpdate()->find($counterOrder->id);
    
    // Lock user balances
    $buyer = User::lockForUpdate()->find($buyerId);
    $seller = User::lockForUpdate()->find($sellerId);
    
    // Execute trade...
}, 5); // Retry up to 5 times on deadlock
```

### Database Isolation

- **Transaction Level**: Serializable for matching operations
- **Row Locking**: `lockForUpdate()` on all balance operations
- **Retry Logic**: Automatic retry on deadlock (5 attempts)

### Test Coverage

```php
test('concurrent order creation does not cause balance inconsistencies', function () {
    // Simulates multiple simultaneous orders
});

test('concurrent cancellations do not cause double refunds', function () {
    // Prevents refund race conditions
});
```

---

## Scaling Considerations

### Current Architecture Limits

| Component | Limit | Solution |
|-----------|-------|----------|
| Single DB | ~1000 TPS | Read replicas, sharding |
| Single Queue | ~500 jobs/s | Multiple queue workers |
| Single App | ~500 req/s | Horizontal scaling (Docker) |

### Future Scaling Path

1. **Database**: Add read replicas for orderbook queries
2. **Queue**: Redis Cluster for distributed queues
3. **Cache**: Redis Cluster for distributed cache
4. **App**: Kubernetes for container orchestration
5. **Matching**: Dedicated matching engine microservice

---

## Directory Structure

```
app/
├── Events/
│   └── OrderMatched.php          # Trade broadcast event
├── Http/
│   ├── Controllers/
│   │   └── Api/
│   │       ├── OrderController.php
│   │       ├── ProfileController.php
│   │       ├── TradeController.php
│   │       ├── MarketController.php
│   │       └── PriceHistoryController.php
│   └── Requests/
│       ├── StoreOrderRequest.php
│       ├── CancelOrderRequest.php
│       ├── GetTradesRequest.php
│       └── GetMarketStatsRequest.php
├── Jobs/
│   └── MatchOrderJob.php         # Async order matching
├── Models/
│   ├── User.php
│   ├── Asset.php
│   ├── Order.php
│   └── Trade.php
├── Providers/
│   └── AppServiceProvider.php
└── Services/
    └── OrderMatchingService.php  # Matching engine

database/
├── factories/                    # Test factories
├── migrations/                   # DB schema
└── seeders/                      # Test data

resources/js/
├── App.vue                       # Main component
├── app.js                        # Entry point
├── bootstrap.js                  # Echo setup
└── components/
    ├── OrderForm.vue
    ├── Orderbook.vue
    ├── Wallet.vue
    └── ...

tests/
├── Feature/                      # API tests
├── Unit/                         # Service tests
├── frontend/                     # Component tests
└── e2e/                          # Playwright tests
```

