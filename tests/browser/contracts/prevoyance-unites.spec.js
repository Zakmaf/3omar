// @ts-check
/**
 * Santé, prévoyance et côté employeur (#210) : unité au clavier, bornes qui
 * suivent l'unité, résumés d'étape, bulletin et reprise du lien partagé.
 * Données synthétiques. Captures dans tests/browser/.output/preuves-prevoyance.
 */
const path = require('path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

const CAPTURES = path.join(__dirname, '..', '.output', 'preuves-prevoyance');

for (const { id, langue, largeur } of [
    { id: 'fr-1440', langue: 'fr', largeur: 1440 },
    { id: 'ar-390', langue: 'ar', largeur: 390 },
]) {
    test(`${id} : prévoyance en % puis en MAD, charges employeur à part`, async ({ page }) => {
        await page.setViewportSize({ width: largeur, height: 900 });
        await setLocale(page, langue);
        await page.goto('/calculateur');
        await stabilize(page);
        await page.locator('#salaire_base').fill('10000');

        const employeur = page.locator('#step-employeur');
        await expect(employeur, 'rangée pour un salarié (#212)').toBeHidden();

        const salarie = page.locator('#step-mutuelle');
        await salarie.locator('summary').press('Enter');
        await expect(page.locator('#mutuelle_salarie_unite')).toHaveValue('pct');

        const valeur = page.locator('#prevoyance_salarie');
        const unite = page.locator('#prevoyance_salarie_unite');
        await expect(unite).toHaveValue('pct');
        await expect(valeur).toHaveAttribute('max', '100');
        await valeur.fill('0.3');
        await unite.selectOption('mad');
        await expect(valeur, 'la valeur saisie n’est jamais convertie').toHaveValue('0.3');
        await expect(valeur).toHaveAttribute('max', '10000000');
        await valeur.fill('30');
        await salarie.screenshot({ path: path.join(CAPTURES, `${id}-salarie.png`) });

        await page.locator('#autresRubriques').click();
        await employeur.locator('summary').press('Enter');
        for (const champ of ['mutuelle_patronale', 'cimrTauxEmployeur', 'rc_part_employeur', 'assurance_at_taux', 'assurance_rc_pro']) {
            await expect(employeur.locator(`#${champ}`), 'inconnue par défaut').toBeHidden();
            await page.locator(`#${champ === 'cimrTauxEmployeur' ? 'cimr_taux_employeur' : champ}_toggle`).uncheck();
            await expect(employeur.locator(`#${champ}`)).toBeVisible();
        }
        await page.locator('#assurance_at_taux').fill('0.347');
        await page.locator('#mutuelle_patronale_toggle').check();
        await expect(page.locator('#mutuelle_patronale')).toBeHidden();
        await employeur.screenshot({ path: path.join(CAPTURES, `${id}-employeur.png`) });

        const debord = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(debord, 'aucun débordement horizontal').toBeLessThanOrEqual(0);

        await page.locator('#payrollForm .quick-submit-panel button[type="submit"]').click();
        await page.waitForURL('**/calculateur/calculer');
        await expect(page.locator('[data-prevoyance]')).toContainText('30,00');
        await expect(page.locator('[data-prevoyance]')).toContainText('59-IV');

        const lien = new URL(await page.locator('#shareUrl').inputValue(), 'http://localhost');
        await page.goto(lien.pathname + lien.search);
        await expect(unite).toHaveValue('mad');
        await expect(valeur).toHaveValue('30');
        await expect(page.locator('#mutuelle_patronale_toggle')).toBeChecked();
    });
}
