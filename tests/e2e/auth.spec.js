import { test, expect } from '@playwright/test';

test.describe('Authentication', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/');
  });

  test('should show login form when not authenticated', async ({ page }) => {
    await expect(page.getByRole('heading', { name: /login/i })).toBeVisible();
    await expect(page.getByLabel(/email/i)).toBeVisible();
    await expect(page.getByLabel(/password/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /login/i })).toBeVisible();
  });

  test('should login successfully with valid credentials', async ({ page }) => {
    // Fill login form
    await page.getByLabel(/email/i).fill('test@example.com');
    await page.getByLabel(/password/i).fill('password');
    
    // Submit form 
    await page.getByRole('button', { name: /login/i }).click();

    // Wait for the login form to disappear (indicates successful login and Vue re-render)
    await expect(page.getByRole('heading', { name: /login/i })).not.toBeVisible({ timeout: 10000 });

    // Verify user is logged in (check for user name or logout button)
    await expect(page.getByRole('button', { name: /logout/i })).toBeVisible({ timeout: 5000 });
  });

  test('should show error message with invalid credentials', async ({ page }) => {
    await page.getByLabel(/email/i).fill('invalid@example.com');
    await page.getByLabel(/password/i).fill('wrongpassword');
    await page.getByRole('button', { name: /login/i }).click();

    // Wait for error message (could be toast notification or alert)
    // Adjust selector based on your error display
    await page.waitForTimeout(1000);
    
    // Check for error (could be in toast or alert)
    const errorVisible = await page.getByText(/invalid|error|credentials/i).isVisible().catch(() => false);
    expect(errorVisible).toBeTruthy();
  });

  test('should logout successfully', async ({ page }) => {
    // Login first
    await page.getByLabel(/email/i).fill('test@example.com');
    await page.getByLabel(/password/i).fill('password');
    await page.getByRole('button', { name: /login/i }).click();
    
    // Wait for logout button to appear (indicates login success)
    const logoutButton = page.getByRole('button', { name: /logout/i });
    await expect(logoutButton).toBeVisible({ timeout: 10000 });

    // Click logout
    await logoutButton.click();

    // Wait for login form to reappear
    await expect(page.getByRole('heading', { name: /login/i })).toBeVisible({ timeout: 10000 });
  });

  test('should require email and password', async ({ page }) => {
    // Try to submit empty form
    await page.getByRole('button', { name: /login/i }).click();

    // Check for validation (HTML5 validation or custom)
    const emailInput = page.getByLabel(/email/i);
    const passwordInput = page.getByLabel(/password/i);
    
    // HTML5 validation should prevent submission
    const emailValid = await emailInput.evaluate((el) => el.validity.valid);
    const passwordValid = await passwordInput.evaluate((el) => el.validity.valid);
    
    expect(emailValid || passwordValid).toBeFalsy();
  });
});

