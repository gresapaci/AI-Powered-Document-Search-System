import { test, expect } from '@playwright/test';

test.describe('Authentication', () => {

    test('login page is displayed correctly', async ({ page }) => {
        await page.goto('/login');

        await expect(
            page.getByRole('heading', {
                name: 'Welcome back',
            })
        ).toBeVisible();

        await expect(
            page.locator('input[type="email"]')
        ).toBeVisible();

        await expect(
            page.locator('input[type="password"]')
        ).toBeVisible();

        await expect(
            page.getByRole('button', {
                name: 'Sign in',
                exact: true,
            })
        ).toBeVisible();
    });


    test('register page is displayed correctly', async ({ page }) => {
        await page.goto('/register');

        await expect(
            page.getByRole('heading', {
                name: 'Create your account',
            })
        ).toBeVisible();

        await expect(
            page.getByRole('button', {
                name: 'Create account',
                exact: true,
            })
        ).toBeVisible();
    });


    test('guest cannot access dashboard', async ({ page }) => {
        await page.goto('/dashboard');

        await expect(page).toHaveURL(/\/login$/);
    });


    test('login and register navigation works', async ({ page }) => {
        await page.goto('/login');

        await page.getByRole('link', {
            name: 'Create account',
        }).click();

        await expect(page).toHaveURL(/\/register$/);

        await page.getByRole('link', {
            name: 'Sign in',
        }).click();

        await expect(page).toHaveURL(/\/login$/);
    });


    test('invalid credentials are rejected', async ({ page }) => {
        await page.goto('/login');

        await page.locator('input[type="email"]')
            .fill('invalid-e2e@example.invalid');

        await page.locator('input[type="password"]')
            .fill('InvalidPassword123!');

        await page.getByRole('button', {
            name: 'Sign in',
            exact: true,
        }).click();

        await expect(
            page.locator('.auth-card .error').first()
        ).toBeVisible();

        await expect(page).toHaveURL(/\/login$/);
    });

});