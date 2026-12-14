
import { test, expect } from '@playwright/test';

const email = process.env.E2E_EMAIL;
const password = process.env.E2E_PASSWORD;

let authState;

test.describe('Dashboard and navigation', () => {

    test.beforeAll(async ({ browser }) => {

        if (!email || !password) {
            throw new Error(
                'Set E2E_EMAIL and E2E_PASSWORD before running tests.'
            );
        }

        const context = await browser.newContext();

        try {
            const page = await context.newPage();

            await page.goto('/login');

            await page.locator('input[type="email"]')
                .fill(email);

            await page.locator('input[type="password"]')
                .fill(password);

            const loginResponse = page.waitForResponse(
                response =>
                    new URL(response.url()).pathname === '/login'
                    && response.request().method() === 'POST'
            );

            await page.getByRole('button', {
                name: 'Sign in',
                exact: true,
            }).click();

            const response = await loginResponse;

            expect(
                response.ok(),
                `Login failed with HTTP ${response.status()}`
            ).toBeTruthy();

            await expect(page).toHaveURL(/\/dashboard/);

            await expect(
                page.getByRole('button', {
                    name: 'Overview',
                    exact: true,
                })
            ).toBeEnabled();

            authState = await context.storageState();

        } finally {
            await context.close();
        }
    });


    test.beforeEach(async ({ context, page }) => {

        await context.addCookies(authState.cookies);

        await page.addInitScript((origins) => {

            const origin = origins.find(
                item => item.origin === window.location.origin
            );

            if (origin) {
                for (const item of origin.localStorage) {
                    localStorage.setItem(item.name, item.value);
                }
            }

        }, authState.origins);

        await page.goto('/dashboard');

        await expect(
            page.getByRole('button', {
                name: 'Overview',
                exact: true,
            })
        ).toBeEnabled();

    });


    test('authenticated user can access dashboard', async ({ page }) => {

        await expect(page).toHaveURL(/\/dashboard/);

        await expect(
            page.getByRole('button', {
                name: 'Overview',
                exact: true,
            })
        ).toBeVisible();

    });


    const pages = [
        {
            button: 'Documents',
            heading: 'Documents',
        },
        {
            button: 'AI Search',
            heading: 'What would you like to discover?',
        },
        {
            button: 'AI Conversations',
            heading: 'AI Conversations',
        },
        {
            button: 'Search History',
            heading: 'Search History',
        },
        {
            button: 'Analytics',
            heading: 'Analytics',
        },
        {
            button: 'Members',
            heading: 'Team Members',
        },
        {
            button: 'Workspace Tools',
            heading: 'Workspace Tools',
        },
        {
            button: 'Settings',
            heading: 'Settings',
        },
    ];


    for (const item of pages) {

        test(`user can open ${item.button}`, async ({ page }) => {

            await page.getByRole('button', {
                name: item.button,
                exact: true,
            }).click();

            await expect(
                page.getByRole('heading', {
                    name: item.heading,
                    exact: true,
                }).last()
            ).toBeVisible();

        });

    }


    test('active page persists after refresh', async ({ page }) => {

        await page.getByRole('button', {
            name: 'Documents',
            exact: true,
        }).click();

        await expect(page).toHaveURL(/tab=documents/);

        await page.reload();

        await expect(
            page.getByRole('heading', {
                name: 'Documents',
                exact: true,
            }).last()
        ).toBeVisible();

    });

});
