# Full-Stack Trading Platform Challenge

> **⏱️ Time Limit: 1 Day (8 hours recommended)**

Build a cryptocurrency trading platform with order matching, real-time updates, and a modern UI.

---

## 🎯 Challenge Overview

You are tasked with building a **simulated cryptocurrency exchange** that allows users to:
- Place buy and sell orders for BTC and ETH
- Automatically match orders when prices align
- View real-time orderbook and trade history
- Manage their portfolio and balances

---

## 🛠️ Tech Stack

| Layer | Technology |
|-------|------------|
| **Backend** | Laravel 12, PHP 8.2+ |
| **Frontend** | Vue.js 3, Tailwind CSS |
| **Database** | SQLite (development), MySQL (production) |
| **Authentication** | Laravel Sanctum (session-based) |
| **Real-time** | Laravel Broadcasting (optional) |
| **Testing** | Pest (PHP), Vitest (JS), Playwright (E2E) |

---

## 📋 Requirements

### Core Features (Must Have)

#### 1. Authentication
- [x] User login/logout with session-based auth
- [x] Protected API endpoints
- [x] CSRF protection for SPA

#### 2. Order Management
- [x] Create limit orders (buy/sell) for BTC and ETH
- [x] Cancel open orders
- [x] View order history with status (open, filled, cancelled)
- [x] Validate sufficient balance before placing orders

#### 3. Order Matching Engine
- [x] Match buy orders with sell orders when prices align
- [x] Execute at the **seller's price** (price-time priority)
- [x] Apply **1.5% commission** on trades
- [x] Atomic transactions to prevent race conditions
- [x] Update balances after trade execution

#### 4. Portfolio Management
- [x] Display USD balance
- [x] Display crypto holdings (available vs locked)
- [x] Real-time balance updates after trades

#### 5. Market Data
- [x] Live orderbook (buy/sell orders)
- [x] Trade history with timestamps
- [x] Price chart with historical data
- [x] Market statistics (24h volume, high, low, price change)

### Bonus Features (Nice to Have)
- [ ] Real-time updates via WebSockets
- [ ] Rate limiting (10 orders/min, 20 cancels/min)
- [ ] API documentation (Swagger/OpenAPI)
- [ ] Docker deployment configuration

---

## 🚀 Getting Started

### Prerequisites
- PHP 8.2+
- Composer
- Node.js 18+
- npm or yarn

### Installation

```bash
# Clone the repository
git clone https://github.com/YOUR_USERNAME/fullstack-challenge-in-a-day.git
cd fullstack-challenge-in-a-day

# Install PHP dependencies
composer install

# Install Node dependencies
npm install

# Setup environment
cp .env.example .env
php artisan key:generate

# Run migrations and seed data
php artisan migrate:fresh --seed

# Build frontend assets
npm run build

# Start the server
php artisan serve
```

### Running Tests

```bash
# Backend tests (Pest)
php artisan test

# Frontend unit tests (Vitest)
npm run test

# E2E tests (Playwright)
npm run test:e2e
```

### Test Credentials

| Email | Password |
|-------|----------|
| test@example.com | password |
| trader1@example.com | password |
| trader2@example.com | password |

---

## 📊 Evaluation Criteria

| Category | Weight | Description |
|----------|--------|-------------|
| **Functionality** | 40% | All core features working correctly |
| **Code Quality** | 25% | Clean, readable, well-organized code |
| **Testing** | 20% | Comprehensive test coverage |
| **UI/UX** | 10% | Intuitive, responsive interface |
| **Documentation** | 5% | Clear README, code comments |

### Scoring Breakdown

| Score | Level | Description |
|-------|-------|-------------|
| 90-100 | ⭐⭐⭐⭐⭐ | Exceptional - Production ready |
| 75-89 | ⭐⭐⭐⭐ | Strong - Minor improvements needed |
| 60-74 | ⭐⭐⭐ | Good - Core features complete |
| 40-59 | ⭐⭐ | Fair - Partial implementation |
| 0-39 | ⭐ | Needs Work - Major gaps |

---

## 🏗️ Architecture

```
┌─────────────────────────────────────────────────────────────┐
│                         Frontend                             │
│  ┌─────────┐ ┌──────────┐ ┌──────────┐ ┌────────────────┐   │
│  │OrderForm│ │Orderbook │ │PriceChart│ │ WalletOverview │   │
│  └────┬────┘ └────┬─────┘ └────┬─────┘ └───────┬────────┘   │
│       │           │            │               │             │
│       └───────────┴────────────┴───────────────┘             │
│                           │                                   │
│                      Axios API                                │
└───────────────────────────┼───────────────────────────────────┘
                            │
┌───────────────────────────┼───────────────────────────────────┐
│                      Laravel API                              │
│  ┌────────────────┐ ┌─────────────┐ ┌──────────────────────┐  │
│  │ OrderController│ │MarketController│ │ TradeController  │  │
│  └───────┬────────┘ └──────┬──────┘ └──────────┬───────────┘  │
│          │                 │                    │              │
│          └─────────────────┴────────────────────┘              │
│                            │                                   │
│               ┌────────────┴────────────┐                      │
│               │  OrderMatchingService   │                      │
│               └────────────┬────────────┘                      │
│                            │                                   │
│  ┌─────────┐ ┌─────────┐ ┌┴────────┐ ┌─────────┐              │
│  │  User   │ │  Order  │ │  Trade  │ │  Asset  │              │
│  └─────────┘ └─────────┘ └─────────┘ └─────────┘              │
└───────────────────────────────────────────────────────────────┘
```

---

## 📁 Project Structure

```
├── app/
│   ├── Http/Controllers/Api/    # API controllers
│   ├── Models/                  # Eloquent models
│   ├── Services/                # Business logic
│   └── Events/                  # Broadcasting events
├── resources/js/
│   ├── components/              # Vue components
│   └── App.vue                  # Main app component
├── tests/
│   ├── Feature/                 # PHP feature tests
│   ├── Unit/                    # PHP unit tests
│   ├── frontend/                # Vitest component tests
│   └── e2e/                     # Playwright E2E tests
├── database/
│   ├── migrations/              # Database schema
│   ├── seeders/                 # Test data seeders
│   └── factories/               # Model factories
└── docs/                        # Additional documentation
```

---

## 💡 Tips for Success

1. **Start with the backend** - Get the API working first
2. **Focus on core features** - Don't over-engineer
3. **Write tests as you go** - Don't leave testing for last
4. **Keep it simple** - Simple, working code > complex, buggy code
5. **Read the existing code** - Understand the patterns used

---

## 📚 Resources

- [Laravel Documentation](https://laravel.com/docs)
- [Vue.js 3 Documentation](https://vuejs.org/guide)
- [Tailwind CSS](https://tailwindcss.com/docs)
- [Pest PHP Testing](https://pestphp.com)
- [Playwright Testing](https://playwright.dev)

---

## 📄 License

MIT License - Feel free to use this as a learning resource.

---

**Good luck! 🚀**
