# Trading Platform API Documentation

> Complete API reference for the Trading Platform - a real-time cryptocurrency trading system.

---

## Table of Contents

- [Overview](#overview)
- [Authentication](#authentication)
- [Rate Limiting](#rate-limiting)
- [Error Handling](#error-handling)
- [Endpoints](#endpoints)
  - [Profile](#profile)
  - [Orders](#orders)
  - [Trades](#trades)
  - [Market Data](#market-data)
- [WebSocket Events](#websocket-events)
- [Data Types](#data-types)

---

## Overview

| Property | Value |
|----------|-------|
| **Base URL** | `http://localhost:8000/api` |
| **Content-Type** | `application/json` |
| **Authentication** | Laravel Sanctum (Cookie-based sessions) |
| **Supported Symbols** | `BTC`, `ETH` |

### Decimal Precision

All monetary and quantity values use **8 decimal places** for precision:
- Prices: `decimal(18,8)`
- Amounts: `decimal(18,8)`
- Balances: `decimal(18,8)`

---

## Authentication

The API uses **Laravel Sanctum** with cookie-based session authentication.

### Login

```http
POST /login
Content-Type: application/json

{
  "email": "user@example.com",
  "password": "password"
}
```

**Response:**
```json
{
  "user": {
    "id": 1,
    "name": "Test User",
    "email": "user@example.com"
  }
}
```

### Logout

```http
POST /logout
```

### CSRF Token

For web-based clients, obtain a CSRF token first:

```http
GET /sanctum/csrf-cookie
```

Then include the `X-XSRF-TOKEN` header in subsequent requests.

---

## Rate Limiting

| Endpoint | Limit |
|----------|-------|
| `POST /api/orders` | 10 requests/minute |
| `POST /api/orders/{id}/cancel` | 20 requests/minute |
| All other endpoints | 60 requests/minute |

**Rate limit headers included in responses:**
- `X-RateLimit-Limit`
- `X-RateLimit-Remaining`
- `Retry-After` (when exceeded)

---

## Error Handling

### Error Response Format

```json
{
  "error": "Error message description",
  "errors": {
    "field_name": ["Validation error message"]
  }
}
```

### HTTP Status Codes

| Code | Description |
|------|-------------|
| `200` | Success |
| `201` | Created |
| `400` | Bad Request (e.g., insufficient balance) |
| `401` | Unauthenticated |
| `403` | Forbidden |
| `404` | Not Found |
| `422` | Validation Error |
| `429` | Too Many Requests |
| `500` | Server Error |

---

## Endpoints

### Profile

#### Get User Profile

Retrieve the authenticated user's balance and asset holdings.

```http
GET /api/profile
Authorization: Cookie (Sanctum Session)
```

**Response `200 OK`:**
```json
{
  "user_id": 1,
  "balance": "10000.00000000",
  "assets": [
    {
      "symbol": "BTC",
      "amount": "0.50000000",
      "locked_amount": "0.10000000",
      "available": "0.40000000"
    },
    {
      "symbol": "ETH",
      "amount": "2.00000000",
      "locked_amount": "0.00000000",
      "available": "2.00000000"
    }
  ]
}
```

| Field | Type | Description |
|-------|------|-------------|
| `user_id` | integer | User's unique identifier |
| `balance` | decimal | Available USD balance |
| `assets` | array | List of crypto asset holdings |
| `assets[].symbol` | string | Asset symbol (BTC, ETH) |
| `assets[].amount` | decimal | Total available amount |
| `assets[].locked_amount` | decimal | Amount locked in open orders |
| `assets[].available` | decimal | Available for trading |

---

### Orders

#### Get Orders

Retrieve orderbook (all open orders) or user's personal orders.

```http
GET /api/orders
Authorization: Cookie (Sanctum Session)
```

**Query Parameters:**

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `symbol` | string | No | Filter by symbol (`BTC`, `ETH`) |
| `my_orders` | boolean | No | If `true`, return only user's orders |
| `side` | string | No | Filter by side (`buy`, `sell`) |

**Example - Get BTC Orderbook:**
```http
GET /api/orders?symbol=BTC
```

**Example - Get User's Orders:**
```http
GET /api/orders?my_orders=1
```

**Response `200 OK`:**
```json
[
  {
    "id": 1,
    "user_id": 2,
    "symbol": "BTC",
    "side": "sell",
    "price": "95000.00000000",
    "amount": "0.01000000",
    "status": 1,
    "created_at": "2025-12-13T10:30:00.000000Z"
  },
  {
    "id": 2,
    "user_id": 3,
    "symbol": "BTC",
    "side": "buy",
    "price": "94500.00000000",
    "amount": "0.05000000",
    "status": 1,
    "created_at": "2025-12-13T10:28:00.000000Z"
  }
]
```

---

#### Create Order

Place a new limit order (buy or sell).

```http
POST /api/orders
Authorization: Cookie (Sanctum Session)
Content-Type: application/json

{
  "symbol": "BTC",
  "side": "buy",
  "price": 50000.00,
  "amount": 0.1
}
```

**Request Body:**

| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `symbol` | string | Yes | Asset symbol (`BTC`, `ETH`) |
| `side` | string | Yes | Order side (`buy`, `sell`) |
| `price` | decimal | Yes | Limit price in USD (min: 0.00000001) |
| `amount` | decimal | Yes | Amount to trade (min: 0.00000001) |

**Response `201 Created`:**
```json
{
  "message": "Order created successfully",
  "order": {
    "id": 15,
    "symbol": "BTC",
    "side": "buy",
    "price": "50000.00000000",
    "amount": "0.10000000",
    "status": 1,
    "created_at": "2025-12-13T10:35:00.000000Z"
  }
}
```

**Error `400 Bad Request` - Insufficient Balance:**
```json
{
  "error": "Insufficient balance"
}
```

**Error `400 Bad Request` - Insufficient Assets:**
```json
{
  "error": "Insufficient asset amount"
}
```

**Error `422 Validation Error`:**
```json
{
  "message": "The symbol field is required.",
  "errors": {
    "symbol": ["The symbol field is required."],
    "side": ["The side field must be buy or sell."]
  }
}
```

---

#### Cancel Order

Cancel an open order and release locked funds/assets.

```http
POST /api/orders/{id}/cancel
Authorization: Cookie (Sanctum Session)
```

**Path Parameters:**

| Parameter | Type | Description |
|-----------|------|-------------|
| `id` | integer | Order ID to cancel |

**Response `200 OK`:**
```json
{
  "message": "Order cancelled successfully"
}
```

**Error `404 Not Found`:**
Order doesn't exist, isn't owned by user, or isn't open.

---

### Trades

#### Get Trade History

Retrieve the authenticated user's trade history with pagination.

```http
GET /api/trades
Authorization: Cookie (Sanctum Session)
```

**Query Parameters:**

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `symbol` | string | No | Filter by symbol (`BTC`, `ETH`) |
| `from` | datetime | No | Start date (ISO 8601) |
| `to` | datetime | No | End date (ISO 8601) |
| `limit` | integer | No | Items per page (default: 50, max: 100) |
| `page` | integer | No | Page number |

**Example:**
```http
GET /api/trades?symbol=BTC&limit=20&page=1
```

**Response `200 OK`:**
```json
{
  "trades": [
    {
      "id": 5,
      "symbol": "BTC",
      "price": "95000.00000000",
      "amount": "0.01000000",
      "total_value": "950.00000000",
      "commission": "14.25000000",
      "side": "buy",
      "counterparty": "Trader Two",
      "created_at": "2025-12-13T10:35:00.000000Z"
    }
  ],
  "pagination": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 20,
    "total": 45
  }
}
```

| Field | Type | Description |
|-------|------|-------------|
| `side` | string | Your side of the trade (`buy` or `sell`) |
| `commission` | decimal | Commission paid (1.5% of total value) |
| `counterparty` | string | Name of the other party |

---

#### Get Trade Details

Retrieve details of a specific trade.

```http
GET /api/trades/{id}
Authorization: Cookie (Sanctum Session)
```

**Response `200 OK`:**
```json
{
  "trade": {
    "id": 5,
    "symbol": "BTC",
    "price": "95000.00000000",
    "amount": "0.01000000",
    "total_value": "950.00000000",
    "commission": "14.25000000",
    "side": "buy",
    "counterparty": "Trader Two",
    "created_at": "2025-12-13T10:35:00.000000Z"
  }
}
```

---

### Market Data

#### Get Market Statistics

Retrieve market statistics for a specific time period.

```http
GET /api/market/stats
Authorization: Cookie (Sanctum Session)
```

**Query Parameters:**

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `symbol` | string | No | `BTC` | Asset symbol |
| `hours` | integer | No | `24` | Time period in hours |

**Response `200 OK`:**
```json
{
  "symbol": "BTC",
  "period_hours": 24,
  "last_price": "95000.00000000",
  "high": "96500.00000000",
  "low": "93000.00000000",
  "volume": "15.75000000",
  "volume_usd": "1496250.00000000",
  "price_change": "1500.00000000",
  "price_change_percent": 1.61,
  "trade_count": 128
}
```

| Field | Type | Description |
|-------|------|-------------|
| `last_price` | decimal | Most recent trade price |
| `high` | decimal | Highest trade price in period |
| `low` | decimal | Lowest trade price in period |
| `volume` | decimal | Total volume traded (in asset) |
| `volume_usd` | decimal | Total volume traded (in USD) |
| `price_change` | decimal | Price change from period start |
| `price_change_percent` | decimal | Percentage price change |
| `trade_count` | integer | Number of trades in period |

**Response when no trades exist:**
```json
{
  "symbol": "BTC",
  "period_hours": 24,
  "last_price": null,
  "high": null,
  "low": null,
  "volume": 0,
  "volume_usd": 0,
  "price_change": null,
  "price_change_percent": null,
  "trade_count": 0
}
```

---

#### Get Market Ticker

Get real-time ticker data including best bid/ask.

```http
GET /api/market/ticker
Authorization: Cookie (Sanctum Session)
```

**Query Parameters:**

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `symbol` | string | No | `BTC` | Asset symbol |

**Response `200 OK`:**
```json
{
  "symbol": "BTC",
  "last_price": "95000.00000000",
  "best_bid": "94800.00000000",
  "best_ask": "95200.00000000",
  "spread": "400.00000000",
  "spread_percent": 0.4219,
  "updated_at": "2025-12-13T10:40:00.000000Z"
}
```

| Field | Type | Description |
|-------|------|-------------|
| `last_price` | decimal | Last executed trade price |
| `best_bid` | decimal | Highest buy order price |
| `best_ask` | decimal | Lowest sell order price |
| `spread` | decimal | Difference between ask and bid |
| `spread_percent` | decimal | Spread as percentage of bid |

---

#### Get Price History

Retrieve historical price data for charting.

```http
GET /api/market/price-history
Authorization: Cookie (Sanctum Session)
```

**Query Parameters:**

| Parameter | Type | Required | Default | Description |
|-----------|------|----------|---------|-------------|
| `symbol` | string | No | `BTC` | Asset symbol |
| `interval` | string | No | `1h` | Time interval (`1m`, `5m`, `15m`, `1h`, `4h`, `24h`) |
| `limit` | integer | No | `100` | Number of data points (max: 500) |

**Response `200 OK`:**
```json
{
  "symbol": "BTC",
  "interval": "1h",
  "data": [
    {
      "timestamp": "2025-12-13T09:00:00.000000Z",
      "open": "94500.00000000",
      "high": "95200.00000000",
      "low": "94300.00000000",
      "close": "95000.00000000",
      "volume": "1.25000000"
    }
  ]
}
```

---

## WebSocket Events

Real-time updates are delivered via **Pusher** WebSockets.

### Connection Setup

```javascript
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

window.Echo = new Echo({
  broadcaster: 'pusher',
  key: import.meta.env.VITE_PUSHER_APP_KEY,
  cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER,
  forceTLS: true
});
```

### Private User Channel

Subscribe to receive personal trade notifications:

```javascript
Echo.private(`user.${userId}`)
  .listen('.order.matched', (event) => {
    console.log('Trade executed:', event);
  });
```

### Order Matched Event

**Channel:** `private-user.{userId}`  
**Event:** `.order.matched`

```json
{
  "trade": {
    "id": 5,
    "symbol": "BTC",
    "price": "95000.00000000",
    "amount": "0.01000000",
    "total_value": "950.00000000",
    "commission": "14.25000000"
  },
  "buyer": {
    "id": 1,
    "balance": "9035.75000000"
  },
  "seller": {
    "id": 2,
    "balance": "50935.75000000"
  },
  "buyer_order_id": 10,
  "seller_order_id": 8
}
```

---

## Data Types

### Order Status

| Value | Constant | Description |
|-------|----------|-------------|
| `1` | `STATUS_OPEN` | Order is active and can be matched |
| `2` | `STATUS_FILLED` | Order has been fully executed |
| `3` | `STATUS_CANCELLED` | Order was cancelled by user |

### Order Side

| Value | Description |
|-------|-------------|
| `buy` | Buy order (spending USD to acquire asset) |
| `sell` | Sell order (selling asset for USD) |

### Supported Symbols

| Symbol | Description |
|--------|-------------|
| `BTC` | Bitcoin |
| `ETH` | Ethereum |

---

## Order Matching Logic

### Matching Rules

1. **Buy Order**: Matches with first SELL order where `sell.price <= buy.price`
2. **Sell Order**: Matches with first BUY order where `buy.price >= sell.price`
3. **Full Match Only**: Orders must have equal amounts (no partial fills)
4. **Price Priority**: Best price first
5. **Time Priority**: Earlier orders first (FIFO) when prices equal
6. **Execution Price**: Always at the **maker's (existing order's) price**

### Commission

- **Rate**: 1.5% of total trade value
- **Buyer pays**: `total_value + commission`
- **Seller receives**: `total_value - commission`

### Example Trade

```
Buy Order:  0.01 BTC @ $100,000
Sell Order: 0.01 BTC @ $95,000

Match Price: $95,000 (seller's price)
Trade Value: $950
Commission:  $14.25 (1.5% of $950)

Buyer pays:     $964.25 ($950 + $14.25)
Seller receives: $935.75 ($950 - $14.25)
```

---

## Interactive Documentation

Swagger/OpenAPI documentation is available at:

```
GET /api/documentation
```

This provides an interactive interface to test API endpoints directly.

---

## Code Examples

### cURL Examples

**Login:**
```bash
curl -X POST http://localhost:8000/login \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -c cookies.txt \
  -d '{"email":"test@example.com","password":"password"}'
```

**Get Profile:**
```bash
curl http://localhost:8000/api/profile \
  -H "Accept: application/json" \
  -b cookies.txt
```

**Create Buy Order:**
```bash
curl -X POST http://localhost:8000/api/orders \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -b cookies.txt \
  -d '{
    "symbol": "BTC",
    "side": "buy",
    "price": 50000,
    "amount": 0.1
  }'
```

**Get Orderbook:**
```bash
curl "http://localhost:8000/api/orders?symbol=BTC" \
  -H "Accept: application/json" \
  -b cookies.txt
```

**Cancel Order:**
```bash
curl -X POST http://localhost:8000/api/orders/15/cancel \
  -H "Accept: application/json" \
  -b cookies.txt
```

### JavaScript (Fetch) Example

```javascript
// Login
const login = await fetch('/login', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
  credentials: 'include',
  body: JSON.stringify({
    email: 'test@example.com',
    password: 'password'
  })
});

// Get Profile
const profile = await fetch('/api/profile', {
  headers: { 'Accept': 'application/json' },
  credentials: 'include'
});
const data = await profile.json();

// Create Order
const order = await fetch('/api/orders', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
  credentials: 'include',
  body: JSON.stringify({
    symbol: 'BTC',
    side: 'buy',
    price: 50000,
    amount: 0.1
  })
});
```

---

## Changelog

### v1.0.0 (2025-12-13)
- Initial release
- Core trading functionality (buy/sell orders)
- Order matching with 1.5% commission
- Real-time WebSocket updates via Pusher
- Market statistics and ticker endpoints
- Trade history with pagination
- Rate limiting protection

