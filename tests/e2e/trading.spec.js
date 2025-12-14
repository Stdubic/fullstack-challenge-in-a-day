import { test, expect } from '@playwright/test';

test.describe('Trading Flow', () => {
  test.beforeEach(async ({ page }) => {
    // Login before each test
    await page.goto('/');
    await page.getByLabel(/email/i).fill('test@example.com');
    await page.getByLabel(/password/i).fill('password');
    await page.getByRole('button', { name: /login/i }).click();
    
    // Wait for logout button to appear (indicates successful login and app loaded)
    await expect(page.getByRole('button', { name: /logout/i })).toBeVisible({ timeout: 10000 });
  });

  test('should display trading platform after login', async ({ page }) => {
    // Check for main components
    await expect(page.getByRole('heading', { name: /trading platform/i })).toBeVisible();
    
    // Check for order form
    await expect(page.getByRole('heading', { name: /limit order/i })).toBeVisible();
    
    // Check for wallet overview
    await expect(page.getByRole('heading', { name: /balance/i }).first()).toBeVisible();
  });

  test('should display user balance', async ({ page }) => {
    // Balance should be visible (format: $10,000.00 or similar)
    const balanceText = await page.getByText(/\$[\d,]+\.?\d*/).first().textContent();
    expect(balanceText).toMatch(/\$/);
  });

  test('should create a buy order', async ({ page }) => {
    // Fill order form
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('50000');
    await page.getByLabel(/amount/i).fill('0.1');
    
    // Submit order
    await page.getByRole('button', { name: /place order/i }).click();

    // Wait for success toast
    await expect(page.getByText(/success/i)).toBeVisible({ timeout: 5000 });
  });

  test('should create a sell order', async ({ page }) => {
    // User needs to have assets first - this test assumes user has BTC
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('sell');
    await page.getByLabel(/price/i).fill('60000');
    await page.getByLabel(/amount/i).fill('0.01');
    
    await page.getByRole('button', { name: /place order/i }).click();

    // Wait for success toast
    await expect(page.getByText(/success/i)).toBeVisible({ timeout: 5000 });
  });

  test('should show error for insufficient balance', async ({ page }) => {
    // Try to buy with very high price (user has $10,000 balance)
    // Trying to buy 1 BTC at $100,000 = $100,000 which exceeds balance
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('100000');
    await page.getByLabel(/amount/i).fill('1');
    
    await page.getByRole('button', { name: /place order/i }).click();

    // Wait for error toast
    await expect(page.getByText(/insufficient/i)).toBeVisible({ timeout: 5000 });
  });

  test('should display orderbook', async ({ page }) => {
    // Check for orderbook heading
    await expect(page.getByRole('heading', { name: /orderbook/i })).toBeVisible();
    
    // Check for buy/sell sections
    await expect(page.getByRole('heading', { name: /buy orders/i })).toBeVisible();
    await expect(page.getByRole('heading', { name: /sell orders/i })).toBeVisible();
  });

  test('should display market statistics', async ({ page }) => {
    // Check for market stats heading
    await expect(page.getByRole('heading', { name: /market statistics/i })).toBeVisible();
    
    // Check for stats content
    await expect(page.getByText(/24h volume/i)).toBeVisible();
  });

  test('should calculate total cost correctly', async ({ page }) => {
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('50000');
    await page.getByLabel(/amount/i).fill('0.1');
    
    // Wait for total calculation
    await page.waitForTimeout(500);
    
    // Check for total display (should show Total: 5000.00 USD)
    await expect(page.getByText('Total: 5000.00 USD')).toBeVisible();
  });

  test('should cancel an order', async ({ page }) => {
    // First create an order
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('45000');
    await page.getByLabel(/amount/i).fill('0.01');
    await page.getByRole('button', { name: /place order/i }).click();
    
    // Wait for success toast
    await expect(page.getByText(/order placed/i)).toBeVisible({ timeout: 5000 });
    
    // Wait for order list to update
    await page.waitForTimeout(1500);

    // Find and click cancel button on the order
    const cancelButton = page.getByRole('button', { name: /cancel/i }).first();
    await expect(cancelButton).toBeVisible({ timeout: 5000 });
    await cancelButton.click();

    // Check for cancelled message
    await expect(page.getByText(/order cancelled/i)).toBeVisible({ timeout: 5000 });
  });
});

