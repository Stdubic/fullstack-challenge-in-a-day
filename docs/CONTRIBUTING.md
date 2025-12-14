# Contributing Guide

Thank you for your interest in contributing to the Trading Platform! This guide will help you get started.

---

## Table of Contents

- [Development Setup](#development-setup)
- [Code Style](#code-style)
- [Testing](#testing)
- [Pull Request Process](#pull-request-process)
- [Project Structure](#project-structure)

---

## Development Setup

### Prerequisites

- PHP 8.2+
- Composer
- Node.js 18+
- npm
- MySQL 8.0 or PostgreSQL
- Redis (optional, for caching)

### Quick Start

```bash
# Clone the repository
git clone https://github.com/Stdubic/assessment-vs.git
cd assessment-vs

# Install dependencies
composer install
npm install

# Environment setup
cp .env.example .env
php artisan key:generate

# Database setup
php artisan migrate

# Seed test data
php artisan db:seed

# Start development servers
composer run dev
```

The `composer run dev` command starts:
- Laravel development server (http://localhost:8000)
- Vite dev server (hot reload)
- Queue worker
- Log viewer (Pail)

### Alternative: Docker Setup

```bash
# Start all services
docker-compose up -d

# Install dependencies
docker-compose exec app composer install
docker-compose exec app npm install && npm run build

# Run migrations
docker-compose exec app php artisan migrate --seed

# Access at http://localhost:8080
```

---

## Code Style

### PHP (Backend)

We follow PSR-12 coding standards. Use Laravel Pint for formatting:

```bash
# Check code style
./vendor/bin/pint --test

# Fix code style
./vendor/bin/pint
```

**Key conventions:**
- Use type declarations for parameters and return types
- Use readonly properties where applicable
- Use constructor property promotion
- Follow Laravel naming conventions

```php
// Good
public function __construct(
    private readonly OrderMatchingService $matchingService
) {}

public function store(StoreOrderRequest $request): JsonResponse
{
    // ...
}

// Bad
public function store($request)
{
    // ...
}
```

### JavaScript/Vue (Frontend)

We use Vue 3 Composition API with `<script setup>`:

```vue
<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({
  symbol: String
});

const orders = ref([]);
const isLoading = ref(false);

const totalOrders = computed(() => orders.value.length);

onMounted(async () => {
  await fetchOrders();
});
</script>
```

**Key conventions:**
- Use Composition API, not Options API
- Prefer `<script setup>` syntax
- Use `ref()` for primitive values, `reactive()` for objects
- Extract reusable logic into composables

### CSS (Tailwind)

Use Tailwind utility classes. Avoid custom CSS when possible:

```vue
<!-- Good -->
<button class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
  Submit
</button>

<!-- Avoid -->
<button class="custom-button">Submit</button>
```

---

## Testing

### Running Tests

```bash
# Backend tests (Pest)
php artisan test

# Frontend tests (Vitest)
npm test

# E2E tests (Playwright)
npm run test:e2e
```

### Backend Testing

Tests are located in `tests/Feature/` and `tests/Unit/`:

```php
// tests/Feature/OrderTest.php
use App\Models\User;
use App\Models\Order;

it('creates a buy order successfully', function () {
    $user = User::factory()->create(['balance' => 10000]);
    
    $this->actingAs($user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'buy',
            'price' => 50000,
            'amount' => 0.1,
        ])
        ->assertCreated()
        ->assertJsonPath('order.symbol', 'BTC');
    
    expect($user->fresh()->balance)->toBe(5000.0);
});
```

**Test coverage areas:**
- Order creation (buy/sell)
- Order matching
- Order cancellation
- Commission calculation
- Balance/asset validation
- Concurrency safety
- API authentication

### Frontend Testing

Tests are in `tests/frontend/`:

```javascript
// tests/frontend/OrderForm.test.js
import { mount } from '@vue/test-utils';
import OrderForm from '@/components/OrderForm.vue';

describe('OrderForm', () => {
  it('validates required fields', async () => {
    const wrapper = mount(OrderForm);
    
    await wrapper.find('form').trigger('submit');
    
    expect(wrapper.text()).toContain('Price is required');
  });
});
```

### E2E Testing

E2E tests are in `tests/e2e/`:

```javascript
// tests/e2e/trading.spec.js
import { test, expect } from '@playwright/test';

test('user can place buy order', async ({ page }) => {
  await page.goto('/login');
  await page.fill('[name="email"]', 'test@example.com');
  await page.fill('[name="password"]', 'password');
  await page.click('button[type="submit"]');
  
  await page.fill('[name="price"]', '50000');
  await page.fill('[name="amount"]', '0.1');
  await page.click('button:has-text("Buy BTC")');
  
  await expect(page.locator('.toast-success')).toBeVisible();
});
```

### Writing Good Tests

1. **Test one thing per test**: Each test should verify one behavior
2. **Use descriptive names**: `it('rejects order when balance is insufficient')`
3. **Arrange-Act-Assert**: Structure tests clearly
4. **Use factories**: Create test data with factories
5. **Test edge cases**: Empty inputs, boundaries, errors

```php
// Good test structure
it('rejects sell order when asset amount is insufficient', function () {
    // Arrange
    $user = User::factory()->create();
    $user->assets()->create([
        'symbol' => 'BTC',
        'amount' => 0.05, // Less than order amount
        'locked_amount' => 0,
    ]);
    
    // Act
    $response = $this->actingAs($user)
        ->postJson('/api/orders', [
            'symbol' => 'BTC',
            'side' => 'sell',
            'price' => 50000,
            'amount' => 0.1, // More than available
        ]);
    
    // Assert
    $response->assertStatus(400)
        ->assertJsonPath('error', 'Insufficient asset amount');
});
```

---

## Pull Request Process

### 1. Create a Feature Branch

```bash
git checkout -b feature/your-feature-name
```

Branch naming:
- `feature/` - New features
- `fix/` - Bug fixes
- `refactor/` - Code refactoring
- `docs/` - Documentation updates
- `test/` - Test additions

### 2. Make Your Changes

- Write clean, documented code
- Add tests for new functionality
- Update documentation if needed

### 3. Run Checks

Before committing:

```bash
# Format code
./vendor/bin/pint

# Run all tests
php artisan test
npm test
npm run test:e2e

# Check for linting errors
npm run lint
```

### 4. Commit Your Changes

Write clear commit messages:

```
feat: add market statistics endpoint

- Added GET /api/market/stats endpoint
- Includes 24h volume, high/low, price change
- Added caching with 5-second TTL
```

Commit message format:
- `feat:` - New feature
- `fix:` - Bug fix
- `docs:` - Documentation
- `refactor:` - Code refactoring
- `test:` - Test updates
- `chore:` - Maintenance tasks

### 5. Push and Create PR

```bash
git push origin feature/your-feature-name
```

Create a Pull Request with:
- Clear title describing the change
- Description of what and why
- Link to related issues
- Screenshots (for UI changes)

### 6. Code Review

- Address review feedback
- Keep the PR focused (one feature/fix per PR)
- Squash commits before merge if requested

---

## Project Structure

### Backend

```
app/
├── Events/           # Broadcasting events
├── Http/
│   ├── Controllers/  # API controllers
│   └── Requests/     # Form request validation
├── Jobs/             # Queue jobs
├── Models/           # Eloquent models
├── Providers/        # Service providers
└── Services/         # Business logic

database/
├── factories/        # Model factories for testing
├── migrations/       # Database schema
└── seeders/          # Test data seeders

routes/
├── api.php           # API routes
├── channels.php      # Broadcasting channels
├── console.php       # Artisan commands
└── web.php           # Web routes

tests/
├── Feature/          # API/integration tests
├── Unit/             # Unit tests
├── Pest.php          # Pest configuration
└── TestCase.php      # Base test class
```

### Frontend

```
resources/js/
├── App.vue           # Root component
├── app.js            # Application entry
├── bootstrap.js      # Echo/Pusher setup
└── components/
    ├── OrderForm.vue    # Order placement
    ├── Orderbook.vue    # Order list
    ├── Wallet.vue       # Balance display
    └── ...

tests/frontend/
├── App.test.js
├── OrderForm.test.js
├── Orderbook.test.js
└── ...
```

### Adding a New Feature

1. **API Endpoint**:
   - Create Form Request in `app/Http/Requests/`
   - Add controller method in `app/Http/Controllers/Api/`
   - Add route in `routes/api.php`
   - Add OpenAPI annotations for documentation

2. **Business Logic**:
   - Add service class in `app/Services/`
   - Inject service into controller

3. **Database Changes**:
   - Create migration: `php artisan make:migration`
   - Update model with fillable/casts

4. **Testing**:
   - Add feature tests in `tests/Feature/`
   - Add unit tests for services in `tests/Unit/`

5. **Frontend**:
   - Add/update Vue components
   - Add component tests
   - Update E2E tests if user-facing

---

## Common Tasks

### Adding a New API Endpoint

```bash
# Create Form Request
php artisan make:request MyNewRequest

# Add to controller
# Add route to routes/api.php
# Add OpenAPI annotations
# Write tests
```

### Adding a New Model

```bash
# Create model with migration and factory
php artisan make:model NewModel -mf

# Define fillable, casts, relationships
# Update migration
# Add factory definition
# Write tests
```

### Adding a New Vue Component

```bash
# Create component in resources/js/components/
# Add to parent component
# Write tests in tests/frontend/
```

### Updating API Documentation

```bash
# Update OpenAPI annotations in controllers
# Regenerate docs
php artisan l5-swagger:generate
```

---

## Getting Help

- Check existing issues for similar problems
- Create a new issue with clear description
- Join discussions in pull requests
- Ask questions in code review

Thank you for contributing! 🎉

