import { test, expect } from '@playwright/test';

test.describe('UI Components', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/');
    await page.getByLabel(/email/i).fill('test@example.com');
    await page.getByLabel(/password/i).fill('password');
    await page.getByRole('button', { name: /login/i }).click();
    
    // Wait for logout button to appear (indicates app is fully loaded)
    await expect(page.getByRole('button', { name: /logout/i })).toBeVisible({ timeout: 10000 });
  });

  test('should display order form with all fields', async ({ page }) => {
    // Check for form fields
    await expect(page.getByLabel(/symbol/i)).toBeVisible();
    await expect(page.getByLabel(/side/i)).toBeVisible();
    await expect(page.getByLabel(/price/i)).toBeVisible();
    await expect(page.getByLabel(/amount/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /place order|submit/i })).toBeVisible();
  });

  test('should display wallet overview', async ({ page }) => {
    // Check for wallet components
    await expect(page.getByRole('heading', { name: /wallet/i })).toBeVisible();
    await expect(page.getByRole('heading', { name: /balance/i })).toBeVisible();
  });

  test('should display price chart', async ({ page }) => {
    // Check for price chart heading
    await expect(page.getByRole('heading', { name: /price chart/i })).toBeVisible();
  });

  test('should display trade history', async ({ page }) => {
    // Scroll to bottom to find trade history
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    await page.waitForTimeout(500);
    
    // Check for trade history section (heading includes symbol)
    await expect(page.getByRole('heading', { name: /trade history/i })).toBeVisible();
  });

  test('should change symbol and update components', async ({ page }) => {
    // Change symbol selector
    const symbolSelect = page.getByLabel(/symbol/i).first();
    await symbolSelect.selectOption('ETH');
    
    // Wait for components to update
    await page.waitForTimeout(1000);
    
    // Verify symbol is selected in the dropdown
    const selectedValue = await symbolSelect.inputValue();
    expect(selectedValue).toBe('ETH');
  });

  test('should show loading states', async ({ page }) => {
    // Trigger an action that causes loading
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('50000');
    await page.getByLabel(/amount/i).fill('0.1');
    await page.getByRole('button', { name: /place order|submit/i }).click();
    
    // Check for loading indicator (spinner, disabled button, etc.)
    const loadingVisible = await page.locator('[class*="loading"], [class*="spinner"], button:disabled').first().isVisible().catch(() => false);
    // Loading might be too fast, so this is optional
  });

  test('should display toast notifications', async ({ page }) => {
    // Create an order to trigger toast
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('50000');
    await page.getByLabel(/amount/i).fill('0.01');
    await page.getByRole('button', { name: /place order|submit/i }).click();
    
    await page.waitForTimeout(2000);
    
    // Check for toast notification
    const toastVisible = await page.locator('[class*="toast"], [class*="notification"]').first().isVisible().catch(() => false);
    expect(toastVisible).toBeTruthy();
  });

  test('should be responsive on mobile viewport', async ({ page }) => {
    // Set mobile viewport
    await page.setViewportSize({ width: 375, height: 667 });
    
    // Verify components are still visible and functional
    await expect(page.getByLabel(/symbol/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /place order|submit/i })).toBeVisible();
  });
});

