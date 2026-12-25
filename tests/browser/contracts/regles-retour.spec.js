// @ts-check
/**
 * Du résultat à la règle, puis retour au formulaire (#58) : la règle se trouve
 * vite, dit son effet et sa source, et le retour garde la saisie.
 */
const { test, expect } = require('@playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const { setLocale, openResultPage, stabilize } = require('../helpers/simulation');

for (const locale of ['fr', 'ar']) {
    test(`${locale} 390 px : du résultat à l’assiette CNSS, puis retour sans perte`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await openResultPage(page, { locale, fields: { salaire_base: 12340 } });
        await page.locator('main a[href$="/documentation#cotisations"]').first().click();
        await page.waitForURL('**/documentation#cotisations');
        const regle = page.locator('#cotisations');
        await expect(regle).toBeInViewport();
        await expect(regle.locator('[data-sources]'), 'source').toContainText('1-72-184');
        await expect(regle.locator('[data-effet]'), 'effet sur le résultat').toBeVisible();

        await regle.locator('[data-lien-rubrique]').click();
        await page.waitForURL('**/calculateur?s=*');
        await expect(page.locator('#salaire_base')).toHaveValue('12340');
        await expect(page.locator('#step-remuneration')).toHaveAttribute('open', '');
        await expect(page.locator('#step-remuneration')).toBeInViewport();
    });
}

test('chaque règle a son accès direct, son titre, son effet et sa rubrique', async ({ page }) => {
    await setLocale(page, 'fr');
    await page.goto('/documentation', { waitUntil: 'domcontentloaded' });
    await stabilize(page);
    const acces = page.locator('[data-acces-regles] a');
    await expect(acces).toHaveCount(11);
    await expect(page.locator('.payroll-rules .card[id]')).toHaveCount(11);

    for (const cible of await acces.evaluateAll((liens) => liens.map((a) => a.getAttribute('href') || ''))) {
        const regle = page.locator(cible);
        await expect(regle.locator('h2'), cible).toHaveCount(1);
        await expect(regle.locator('[data-effet]'), cible).toHaveCount(1);
        const rubrique = (await regle.locator('[data-lien-rubrique]').getAttribute('href') || '').split('#')[1];
        expect(rubrique, cible).toMatch(/^step-/);
        await expect(regle.locator('[data-sources] time[datetime]'), `${cible} : date de verification`).toHaveCount(1);
    }
    const { violations } = await new AxeBuilder({ page }).include('.payroll-rules').analyze();
    expect(violations.map((v) => `${v.id} ${v.nodes.map((n) => n.target)}`)).toEqual([]);
});

test('sans simulation en cours, la règle ouvre un formulaire neuf', async ({ page }) => {
    await openResultPage(page);
    // « Nouvelle simulation » : l'ancienne saisie ne doit pas revenir.
    await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
    await page.goto('/documentation', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('#cotisations [data-lien-rubrique]')).toHaveAttribute('href', /\/calculateur#step-remuneration$/);
    await expect(page.locator('.payroll-rules .badge').first(), 'exercice des règles').toContainText('2027');
});

for (const { locale, width } of [{ locale: 'fr', width: 390 }, { locale: 'fr', width: 1440 }, { locale: 'ar', width: 390 }]) {
    test(`${locale} ${width} px : captures des règles`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await openResultPage(page, { locale });
        await page.goto('/documentation', { waitUntil: 'domcontentloaded' });
        await stabilize(page);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
        await page.screenshot({ path: `tests/browser/.output/preuves-regles/${locale}-${width}.png` });
        await page.locator('#cotisations').screenshot({ path: `tests/browser/.output/preuves-regles/${locale}-${width}-cnss.png` });
    });
}
