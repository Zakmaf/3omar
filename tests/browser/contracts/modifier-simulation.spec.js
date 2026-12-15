// @ts-check
const path = require('node:path');
const { test, expect } = require('@playwright/test');
const { openResultPage } = require('../helpers/simulation');

const cas = [
    { locale: 'fr', dir: 'ltr', mode: 'gross_to_net', modifier: 'Modifier ma simulation', nouvelle: 'Nouvelle simulation', montant: '#salaire_base', valeur: '10000' },
    { locale: 'ar', dir: 'rtl', mode: 'net_to_gross', modifier: 'تعديل المحاكاة', nouvelle: 'محاكاة جديدة', montant: '#net_cible', valeur: '7850' },
];

for (const courant of cas) {
    test(`${courant.locale} : modifier le résultat courant sans confondre avec une nouvelle simulation`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        const options = { locale: courant.locale, fields: { mode: courant.mode, net_cible: 7850, exercice: 2026 } };
        await openResultPage(page, options);
        await expect(page.locator('#result-summary-title')).toBeVisible();
        await expect(page.locator('html')).toHaveAttribute('dir', courant.dir);

        const actions = page.locator('[data-result-block="links"]');
        const modifier = actions.getByRole('link', { name: courant.modifier, exact: true });
        await expect(modifier).toBeVisible();
        await actions.screenshot({ path: path.join(__dirname, '..', '.output', 'preuves-navigation', `modifier-simulation-${courant.locale}-390.png`) });
        const partage = new URL(await page.locator('#shareUrl').inputValue());
        const destination = new URL(await modifier.getAttribute('href') || '', page.url());
        expect(destination.pathname).toBe('/calculateur');
        expect(destination.searchParams.has('s'), 'le lien Modifier doit conserver la saisie du résultat').toBe(true);
        expect(destination.search).toBe(partage.search);
        await modifier.click();

        await expect(page.locator('input[name="mode"]:checked')).toHaveValue(courant.mode);
        await expect(page.locator('input[name="exercice"]')).toHaveValue('2026');
        await expect(page.locator(courant.montant)).toHaveValue(courant.valeur);
        await expect(page.locator('#mutuelle_salarie')).toHaveValue('200');
        await expect(page.locator('select[name="indemnites[0][type]"]')).toHaveValue('transport');

        await openResultPage(page, options);
        const nouvelle = actions.getByRole('link', { name: courant.nouvelle, exact: true });
        await expect(nouvelle).toBeVisible();
        const fresh = new URL(await nouvelle.getAttribute('href') || '', page.url());
        expect(fresh.pathname).toBe('/calculateur');
        expect(fresh.search).toBe('');
        await nouvelle.click();
        await expect(page.locator('input[name="mode"]:checked')).toHaveValue('gross_to_net');
        await expect(page.locator('#mutuelle_salarie')).toHaveValue('0');
    });
}
