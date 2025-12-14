# Trading Platform Documentation

Welcome to the Trading Platform documentation. This directory contains comprehensive guides for developers, operators, and API consumers.

---

## 📚 Documentation Index

### For API Consumers

| Document | Description |
|----------|-------------|
| **[API Reference](./API.md)** | Complete REST API documentation with examples |

### For Developers

| Document | Description |
|----------|-------------|
| **[Architecture](./ARCHITECTURE.md)** | System design, components, and data flow |
| **[Database Schema](./DATABASE.md)** | Table structures, relationships, and queries |
| **[Contributing Guide](./CONTRIBUTING.md)** | Development setup and pull request process |

### For Operations

| Document | Description |
|----------|-------------|
| **[Deployment Guide](./DEPLOYMENT.md)** | Docker and manual deployment instructions |

---

## Quick Links

### Getting Started

```bash
# Clone and install
git clone https://github.com/Stdubic/assessment-vs.git
cd assessment-vs
composer install
npm install

# Configure
cp .env.example .env
php artisan key:generate

# Setup database
php artisan migrate --seed

# Run development server
composer run dev
```

### Run Tests

```bash
# Backend tests
php artisan test

# Frontend tests
npm test

# E2E tests
npm run test:e2e
```

### API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/profile` | Get user balance and assets |
| GET | `/api/orders` | Get orderbook |
| POST | `/api/orders` | Create limit order |
| POST | `/api/orders/{id}/cancel` | Cancel order |
| GET | `/api/trades` | Get trade history |
| GET | `/api/market/stats` | Get market statistics |
| GET | `/api/market/ticker` | Get real-time ticker |

### Interactive API Docs

Access Swagger/OpenAPI documentation at:
```
http://localhost:8000/api/documentation
```

---

## Project Overview

### Features

- ✅ User authentication (Laravel Sanctum)
- ✅ USD balance management
- ✅ Multi-asset support (BTC, ETH)
- ✅ Limit order placement
- ✅ Automatic order matching
- ✅ 1.5% commission on trades
- ✅ Real-time updates (Pusher)
- ✅ Order cancellation
- ✅ Trade history

### Technology Stack

| Layer | Technology |
|-------|------------|
| Backend | Laravel 12, PHP 8.2+ |
| Frontend | Vue.js 3, Tailwind CSS |
| Database | MySQL 8.0 |
| Cache | Redis |
| Real-time | Pusher |
| Testing | Pest, Vitest, Playwright |

---

## Need Help?

1. Check the relevant documentation page
2. Review existing GitHub issues
3. Create a new issue with detailed description

---

*Last updated: December 2025*

