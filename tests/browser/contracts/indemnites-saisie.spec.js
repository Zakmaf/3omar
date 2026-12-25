// @ts-check
/**
 * Indemnités et avantages (#158, #57) : doublon, couple incompatible et
 * dépassement annoncés pendant la saisie, cumul des aides affiché au besoin,
 * bulletin et ancre de l'ancienne rubrique. Données synthétiques.
 */
const path = require('path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

const CAPTURES = path.join(__dirname, '..', '.output', 'preuves-indemnites');

for (const { id, langue, largeur } of [
    { id: 'fr-1440', langue: 'fr', largeur: 1440 },
    { id: 'ar-390', langue: 'ar', largeur: 390 },
]) {
    test(`${id} : contrôles pendant la saisie puis bulletin`, async ({ page }) => {
        await page.setViewportSize({ width: largeur, height: 900 });
        await setLocale(page, langue);
        await page.goto('/calculateur#step-avantages-cnss');
        await stabilize(page);

        const rubrique = page.locator('#step-indemnites');
        await expect(rubrique, 'l’ancienne ancre ouvre la rubrique commune').toHaveAttribute('open', '');
        await expect(page.locator('#avantages_cnss')).toBeVisible();
        await expect(page.locator('#aides_sociales_wrap')).toBeHidden();
        await page.locator('#step-remuneration > summary').click();
        await page.locator('#salaire_base').fill('8000');

        const ajouter = page.locator('#addIndemnite');
        const ligne = (rang) => rubrique.locator('.ind-row').nth(rang);
        const alerte = (rang) => ligne(rang).locator('.ind-alerte');

        await ajouter.click();
        await ligne(0).locator('input').fill('500');
        await expect(alerte(0)).toHaveText('');
        await ligne(0).locator('input').fill('650');
        await expect(alerte(0)).toContainText('150');

        await ajouter.click();
        await expect(alerte(1), 'doublon').not.toHaveText('');
        const doublon = await alerte(1).textContent();
        await ligne(1).locator('select').selectOption('transport_hors_urbain');
        await expect(alerte(1), 'incompatible').not.toHaveText(doublon || '');
        await expect(alerte(1)).not.toHaveText('');
        await ligne(1).locator('select').selectOption('voiture_fonction');
        await expect(alerte(1)).toHaveText('');
        await ligne(1).locator('input').fill('900');

        await ajouter.click();
        await ligne(2).locator('select').selectOption('aide_sociale');
        await ligne(2).locator('input').fill('2000');
        await expect(alerte(2)).toHaveText('');
        await page.locator('#aides_sociales_deja_versees').fill('2000');
        await expect(alerte(2), '2 500 par an, 2 000 déjà versés').toContainText(/1.?500/);
        await rubrique.screenshot({ path: path.join(CAPTURES, `${id}-saisie.png`) });

        const debord = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(debord, 'aucun débordement horizontal').toBeLessThanOrEqual(0);

        await page.locator('#payrollForm .quick-submit-panel button[type="submit"]').click();
        await page.waitForURL('**/calculateur/calculer');
        await stabilize(page);
        await expect(page.locator('[data-indemnite]')).toHaveCount(3);
        await expect(page.locator('[data-avantages-nature]')).toContainText('900,00');
        await page.locator('[data-result-block="employee-table"]').screenshot({ path: path.join(CAPTURES, `${id}-bulletin.png`) });

        // Supprimer la ligne d'aide masque de nouveau le cumul.
        const lien = new URL(await page.locator('#shareUrl').inputValue(), 'http://localhost');
        await page.goto(lien.pathname + lien.search);
        await expect(page.locator('#aides_sociales_deja_versees')).toHaveValue('2000');
        await ligne(2).locator('.remove-row').click();
        await expect(page.locator('#aides_sociales_wrap')).toBeHidden();
    });
}
