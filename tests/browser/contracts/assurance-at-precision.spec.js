// @ts-check
const { test, expect } = require('@playwright/test');
const { setLocale } = require('../helpers/simulation');

test('assurance AT : accepte et restitue un taux à trois décimales', async ({ page }) => {
    await setLocale(page, 'fr');
    await page.goto('/calculateur?public=employeur');
    await page.locator('#salaire_base').fill('10000');
    await expect(page.locator('#step-employeur')).toHaveAttribute('open', '');
    await page.locator('#assurance_at_taux_toggle').uncheck();

    const taux = page.locator('#assurance_at_taux');
    await taux.fill('0.35');
    expect(await taux.evaluate((el) => /** @type {HTMLInputElement} */ (el).validity.valid), 'contrôle au centième').toBe(true);
    await taux.fill('100.001');
    expect(await taux.evaluate((el) => /** @type {HTMLInputElement} */ (el).validity.rangeOverflow), 'plafond inchangé').toBe(true);
    await taux.fill('0.347');
    await expect(taux).toHaveValue('0.347');
    expect(await taux.evaluate((el) => /** @type {HTMLInputElement} */ (el).validity.stepMismatch), 'pas de rejet natif pour 0,347 %').toBe(false);

    const reponseCalcul = page.waitForResponse((reponse) => reponse.request().method() === 'POST'
        && new URL(reponse.url()).pathname === '/calculateur/calculer');
    await page.locator('.action-bar button[type="submit"]').click();
    const reponse = await reponseCalcul;
    expect(reponse.status()).toBe(200);
    expect(new URLSearchParams(reponse.request().postData() || '').get('assurance_at_taux')).toBe('0.347');

    const ligne = page.locator('[data-result-block="employer-table"] tr.row-patron', { hasText: /Assurance accident/ });
    await expect(ligne).toHaveCount(1);
    await expect(ligne.locator('td').nth(2)).toHaveText('0,347%');
    await expect(ligne.locator('td').last()).toHaveText(/34,70/);

    const lien = new URL(await page.locator('#shareUrl').inputValue());
    expect(lien.searchParams.has('s')).toBe(true);
    await page.goto(lien.pathname + lien.search);
    await expect(taux).toHaveValue('0.347');
});
