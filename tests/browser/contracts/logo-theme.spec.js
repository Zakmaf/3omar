// @ts-check
/**
 * Logo de l'en-tête selon le thème (#98) : logotype sur fond clair, icône et nom
 * sur fond foncé, sans cartouche blanc. Un seul des deux est visible et nommé.
 */
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

for (const locale of ['fr', 'ar']) {
    for (const width of [390, 1440]) {
        test(`${locale} ${width} px : le logo suit le thème et garde sa place`, async ({ page }) => {
            await page.setViewportSize({ width, height: 800 });
            await setLocale(page, locale);
            await page.goto('/', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            const marque = page.locator('.navbar-brand');
            const hauteurs = [];

            for (const theme of ['light', 'dark']) {
                await page.evaluate((t) => document.documentElement.setAttribute('data-bs-theme', t), theme);
                await expect(marque.locator('.brand-light')).toBeVisible({ visible: theme === 'light' });
                await expect(marque.locator('.brand-dark')).toBeVisible({ visible: theme === 'dark' });
                await expect(marque).toHaveAccessibleName('3omar');
                hauteurs.push((await page.locator('nav.navbar').boundingBox())?.height);
                await page.locator('nav.navbar').screenshot({ path: `tests/browser/.output/preuves-logo/${locale}-${width}-${theme}.png` });
            }

            expect(Math.abs((hauteurs[0] ?? 0) - (hauteurs[1] ?? 0)), 'hauteur de l’en-tête stable').toBeLessThanOrEqual(1);
            await expect(marque.locator('.brand-dark img')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
        });
    }
}
