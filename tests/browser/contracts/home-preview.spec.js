// @ts-check
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { setLocale, stabilize } = require('../helpers/simulation');

for (const locale of ['fr', 'ar', 'en', 'es']) {
    test(`Accueil en ${locale} : lire le net puis reproduire le bulletin fictif au clavier`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await setLocale(page, locale);
        await stabilize(page);
        const preview = page.locator('.preview');
        await expect(page.locator('.home-pitch a')).toHaveAttribute('href', /\/calculateur$/);
        await expect(preview.locator('.preview-net')).toBeInViewport({ ratio: 1 });
        await expect(preview.locator('dd bdi[dir="ltr"]')).toHaveCount(5);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

        const why = page.locator('.home-story summary');
        const explanation = page.locator('.home-story p');
        await expect(explanation).toBeHidden();
        await why.press('Enter');
        await expect(explanation).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
        await why.press('Enter');

        const amounts = await preview.locator('.preview-gross bdi, .preview-net bdi, .preview-employer bdi')
            .evaluateAll(nodes => nodes.map(node => node.textContent.trim().replace(/ MAD$/, '')));
        await expect(explanation).toContainText(amounts[1]);
        const example = preview.getByRole('link');
        await expect(example).toHaveAttribute('href', /\/calculateur\?profil=cadre$/);
        await example.press('Enter');
        await expect(page.locator('.profile-card[aria-current="true"]')).toHaveCount(1);
        await page.locator('#payrollForm .quick-submit-panel button[type="submit"]').press('Enter');
        await expect(page.locator('[data-result-section="synthese"] .result-kpi-value .num')).toHaveText(amounts);
        await expect(page.locator('.result-page header .num')).toHaveText(amounts.slice(0, 2));
        const comparison = await page.locator('[data-result-block="share"] a').getAttribute('href');
        await expect(page.locator('[data-compare-pay]')).toHaveAttribute('href', comparison ?? '');
    });
}

for (const locale of ['fr', 'ar', 'en', 'es']) {
    test(`Accueil en ${locale} : l'exercice se lit sous le bouton principal`, async ({ page }) => {
        await setLocale(page, locale);
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto('/');
            await stabilize(page);
            const button = await page.locator('.home-pitch .home-primary').boundingBox();
            const access = await page.locator('[data-home-access]').boundingBox();
            expect(access?.y, `${width} px`).toBeGreaterThanOrEqual((button?.y ?? Infinity) + (button?.height ?? 0));
        }
    });
}

test('Accueil : textes et actions accessibles en clair et en sombre', async ({ page }) => {
    await page.goto('/');
    await stabilize(page);
    for (const scheme of ['light', 'dark']) {
        if (scheme === 'dark') await page.locator('#themeToggle').click();
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', scheme);
        const report = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
            .analyze();
        const issues = report.violations.filter(v => ['critical', 'serious'].includes(v.impact));
        expect(issues.map(v => [v.id, v.nodes.map(n => n.target)]), scheme).toEqual([]);
    }
});
