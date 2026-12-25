// @ts-check
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`Documentation en ${locale} : les tableaux restent dans leur bloc sur mobile`, async ({ page }) => {
        await setLocale(page, locale);
        await page.goto('/documentation#cotisations', { waitUntil: 'domcontentloaded' });
        await stabilize(page);
        for (const width of [320, 360, 390]) {
            await page.setViewportSize({ width, height: 844 });
            expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            const tables = page.locator('.payroll-rules .card table');
            expect(await tables.count()).toBeGreaterThan(0);
            // Même sans débordement de la page, une table peut déborder de sa carte.
            const overflow = await tables.evaluateAll(nodes => nodes.flatMap(node => {
                const box = node.parentElement;
                const style = getComputedStyle(box);
                const available = box.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                return node.getBoundingClientRect().width > available + 1
                    ? [node.closest('.card').querySelector('.card-header').textContent.trim()]
                    : [];
            }));
            expect(overflow, `${width} px`).toEqual([]);
        }
        for (const id of ['cotisations', 'amo']) {
            const table = page.locator(`#${id} table`);
            await expect(table.locator('th[scope="col"]')).toHaveCount(3);
            await expect(table.locator('th[scope="row"]')).toHaveCount(await table.locator('tbody tr').count());
            await expect(table.locator('td bdi[dir="ltr"]').first()).toBeVisible();
        }
    });
}
