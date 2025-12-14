# 🎭 E2E Tests with Playwright

## Overview

End-to-end tests using Playwright (modern alternative to Selenium) that test the complete user journey in a real browser environment.

## Test Files

### 1. `auth.spec.js` - Authentication Tests
- Login form display
- Successful login
- Invalid credentials handling
- Logout functionality
- Form validation

### 2. `trading.spec.js` - Trading Flow Tests
- Order form display
- Buy order creation
- Sell order creation
- Insufficient balance handling
- Order cancellation
- Balance updates
- Market statistics display
- Total cost calculation

### 3. `ui-components.spec.js` - UI Component Tests
- Order form fields
- Wallet overview
- Price chart display
- Trade history
- Symbol switching
- Loading states
- Toast notifications
- Responsive design

### 4. `order-matching.spec.js` - Order Matching Tests
- Multi-user order matching
- Balance updates after trades
- Trade notifications

## Running Tests

### Basic Commands

```bash
# Run all E2E tests
npm run test:e2e

# Run with UI mode (interactive)
npm run test:e2e:ui

# Run in headed mode (see browser)
npm run test:e2e:headed

# Debug mode (step through tests)
npm run test:e2e:debug
```

### Advanced Commands

```bash
# Run specific test file
npx playwright test tests/e2e/auth.spec.js

# Run specific test
npx playwright test -g "should login successfully"

# Run in specific browser
npx playwright test --project=chromium
npx playwright test --project=firefox
npx playwright test --project=webkit

# Run with trace (for debugging)
npx playwright test --trace on

# Generate test report
npx playwright show-report
```

## Configuration

Tests are configured in `playwright.config.js`:
- **Base URL**: `http://127.0.0.1:8000`
- **Browsers**: Chromium, Firefox, WebKit
- **Auto-start server**: Laravel dev server starts automatically
- **Screenshots**: On failure
- **Traces**: On retry

## Test Data

Tests use seeded users:
- `test@example.com` / `password`
- `trader1@example.com` / `password`
- `trader2@example.com` / `password`

Make sure to run `php artisan migrate:fresh --seed` before running E2E tests.

## Writing New Tests

```javascript
import { test, expect } from '@playwright/test';

test('my new test', async ({ page }) => {
  await page.goto('/');
  
  // Your test code here
  await expect(page.getByText('Hello')).toBeVisible();
});
```

## Best Practices

1. **Use data-testid attributes** for stable selectors
2. **Wait for elements** before interacting
3. **Use page.getByRole()** for accessible queries
4. **Clean up** after tests (if needed)
5. **Use fixtures** for common setup

## CI/CD

E2E tests run automatically in GitHub Actions on push/PR. See `.github/workflows/e2e-tests.yml`.

## Debugging

1. Use `npm run test:e2e:debug` for step-through debugging
2. Use `npm run test:e2e:ui` for interactive mode
3. Check `playwright-report/` for detailed reports
4. Screenshots are saved on failure

## Comparison: Playwright vs Selenium

### Playwright Advantages:
- ✅ Faster execution
- ✅ Better API and developer experience
- ✅ Auto-waiting for elements
- ✅ Built-in network interception
- ✅ Better debugging tools
- ✅ Multi-browser support out of the box
- ✅ Modern async/await API

### Why Playwright over Selenium:
- Playwright is the modern standard for E2E testing
- Better maintained and actively developed
- More reliable and faster
- Better integration with modern frameworks

---

**Total E2E Tests: 20+ tests covering full user journeys!** 🎉

