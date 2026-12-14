import { test, expect } from '@playwright/test';

test.describe('Responsive UI', () => {

    const viewports = [
        { width: 1920, height: 1080 },
        { width: 1366, height: 768 },
        { width: 1024, height: 768 },
        { width: 768, height: 1024 },
        { width: 390, height: 844 },
        { width: 360, height: 800 },
    ];

    for (const viewport of viewports) {

        test(`login fits ${viewport.width}px viewport`,
            async ({ page }) => {

                await page.setViewportSize(viewport);

                await page.goto('/login');

                await expect(
                    page.getByRole('heading', {
                        name: 'Welcome back',
                    })
                ).toBeVisible();

                const hasOverflow = await page.evaluate(() => {
                    return document.documentElement.scrollWidth
                        > window.innerWidth + 1;
                });

                expect(hasOverflow).toBe(false);

            }
        );

    }

});


test.describe('Theme rendering', () => {

    for (const theme of ['light', 'dark']) {

        test(`login renders in ${theme} mode`, async ({ page }) => {

            await page.addInitScript((selectedTheme) => {

                localStorage.setItem(
                    'documind-theme',
                    selectedTheme
                );

            }, theme);

            await page.goto('/login');

            await expect(
                page.locator('html')
            ).toHaveAttribute('data-theme', theme);

            await expect(
                page.getByRole('heading', {
                    name: 'Welcome back',
                })
            ).toBeVisible();

        });

    }

});