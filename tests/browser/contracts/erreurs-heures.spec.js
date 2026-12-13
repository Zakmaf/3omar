// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

const dossier = path.join(__dirname, '..', '.output', 'preuves-assistant', 'erreurs-heures');
for (const { locale, dir, borne } of [
    { locale: 'fr', dir: 'ltr', borne: /ligne 2.*744/i },
    { locale: 'ar', dir: 'rtl', borne: /السطر 2.*744/ },
]) {
    test.describe(`Heures supplémentaires, ${locale} mobile`, () => {
        test.use({ viewport: { width: 390, height: 844 } });
        test('le refus serveur identifie la ligne et permet de corriger au clavier', async ({ page }) => {
            await setLocale(page, locale);
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            await page.locator('#salaire_base').fill('10000');
            const rubrique = page.locator('#step-heures-sup');
            await rubrique.locator('summary').click();
            await rubrique.locator('#addHS').click();
            await rubrique.locator('#addHS').click();
            const temoin = rubrique.locator('#heures_sup_0_nb_heures');
            const invalide = rubrique.locator('#heures_sup_1_nb_heures');
            await temoin.fill('2');
            await invalide.fill('745');
            await expect(invalide).not.toHaveAttribute('max', /.+/);
            expect(await page.locator('#payrollForm').evaluate((form) => /** @type {HTMLFormElement} */ (form).checkValidity())).toBe(true);

            const refus = page.waitForResponse((reponse) => reponse.request().method() === 'POST'
                && new URL(reponse.url()).pathname === '/calculateur/calculer');
            const retour = page.waitForResponse((reponse) => reponse.request().isNavigationRequest()
                && reponse.request().method() === 'GET' && reponse.request().redirectedFrom()?.method() === 'POST');
            await page.locator('#payrollForm button[type="submit"]').last().click();
            expect((await refus).status()).toBe(302);
            expect((await retour).status()).toBe(200);
            await page.waitForURL('**/calculateur');
            await expect(page.locator('html')).toHaveAttribute('dir', dir);
            await stabilize(page);

            const resume = page.locator('#formErrors');
            await expect(resume).toBeFocused();
            await expect(resume.locator('li')).toHaveCount(1);
            await expect(resume.locator('li')).toHaveText(borne);
            await expect(rubrique).toHaveAttribute('open', '');
            await expect(invalide).toHaveValue('745');
            await expect(temoin).toHaveValue('2');
            await expect(temoin).not.toHaveAttribute('aria-invalid', 'true');
            await expect(temoin).toHaveAccessibleDescription('');

            await resume.screenshot({ path: path.join(dossier, `${locale}-resume.png`) });
            await rubrique.screenshot({ path: path.join(dossier, `${locale}-lignes.png`) });
            await expect.soft(invalide, 'champ marqué invalide').toHaveAttribute('aria-invalid', 'true', { timeout: 1500 });
            await expect.soft(invalide, 'message traduit associé au champ').toHaveAccessibleDescription(borne, { timeout: 1500 });
            const lien = resume.getByRole('link', { name: borne });
            await expect(lien, 'lien vers la deuxième ligne').toHaveAttribute('href', '#heures_sup_1_nb_heures', { timeout: 1500 });

            await rubrique.locator('summary').click();
            await expect(rubrique).not.toHaveAttribute('open');
            await resume.focus();
            await page.keyboard.press('Tab');
            await expect(lien).toBeFocused();
            await page.keyboard.press('Enter');
            await expect(rubrique).toHaveAttribute('open', '');
            await expect(invalide).toBeFocused();
            await expect(invalide).toHaveValue('745');
            await expect(temoin).toHaveValue('2');
        });
    });
}
