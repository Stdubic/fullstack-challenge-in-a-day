import { test, expect } from '@playwright/test';

test.describe('Order Matching', () => {
  // Skip complex multi-user tests in basic E2E - these are tested in backend unit tests
  test.skip('should match orders when buy and sell prices align', async ({ page, context }) => {
    // This test requires proper multi-browser context setup with Pusher configured
    // Order matching is thoroughly tested in backend tests (OrderTest.php, OrderMatchingServiceTest.php)
  });

  test('should update balances after trade', async ({ page }) => {
    // Login
    await page.goto('/');
    await page.getByLabel(/email/i).fill('test@example.com');
    await page.getByLabel(/password/i).fill('password');
    await page.getByRole('button', { name: /login/i }).click();
    
    // Wait for app to load
    await expect(page.getByRole('button', { name: /logout/i })).toBeVisible({ timeout: 10000 });

    // Get initial balance text
    const balanceElement = page.locator('p:has-text("$")').first();
    const initialBalanceText = await balanceElement.textContent();
    const initialBalance = parseFloat(initialBalanceText.replace(/[$,]/g, ''));

    // Place a buy order
    await page.getByLabel(/symbol/i).selectOption('BTC');
    await page.getByLabel(/side/i).selectOption('buy');
    await page.getByLabel(/price/i).fill('50000');
    await page.getByLabel(/amount/i).fill('0.01');
    await page.getByRole('button', { name: /place order/i }).click();
    
    // Wait for order to be processed
    await expect(page.getByText(/order placed/i)).toBeVisible({ timeout: 5000 });
    await page.waitForTimeout(1000);

    // Get new balance
    const newBalanceText = await balanceElement.textContent();
    const newBalance = parseFloat(newBalanceText.replace(/[$,]/g, ''));
    
    // Balance should decrease after placing buy order (funds locked)
    expect(newBalance).toBeLessThan(initialBalance);
  });
});

