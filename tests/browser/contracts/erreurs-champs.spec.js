// @ts-check
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

/**
 * Après un refus du serveur, le résumé mène au champ, le champ porte son message
 * et sa rubrique s'ouvre (#442). Les heures supplémentaires ont leur propre
 * contrat (erreurs-heures.spec.js), la liste complète des champs un test PHP
 * (ErreursChampsCalculateurTest).
 */
const CAS = [
    { nom: 'brut', champ: '#salaire_base', aide: '#salaireBaseHelp' },
    { nom: 'net cible', champ: '#net_cible', aide: '#netCibleHelp', netVersBrut: true },
    { nom: 'retenue dans une rubrique repliée', champ: '#retenues_imposees_ir', rubrique: '#step-retenues' },
];

for (const { locale, dir, borne } of [
    { locale: 'fr', dir: 'ltr', borne: /ne peut pas dépasser 10\s000\s000/ },
    { locale: 'ar', dir: 'rtl', borne: /10\s000\s000/ },
]) {
    test.describe(`Erreurs des champs du calculateur, ${locale} mobile`, () => {
        test.use({ viewport: { width: 390, height: 844 } });

        for (const { nom, champ: selecteur, aide, rubrique: idRubrique, netVersBrut } of CAS) {
            test(`${nom} : message associé et accessible depuis le résumé`, async ({ page }) => {
                await setLocale(page, locale);
                await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
                await page.locator('#public_paie').check();
                if (netVersBrut) await page.locator('label[for="modeNetToGross"]').click();
                const champ = page.locator(selecteur);
                const rubrique = page.locator('details[data-step-section]').filter({ has: champ });
                if (idRubrique) await page.locator(`${idRubrique} > summary`).click();
                await champ.fill('10000001');
                await expect(champ).not.toHaveAttribute('aria-invalid', /.+/);

                await page.locator('#payrollForm button[type="submit"]').last().click();
                await page.waitForURL('**/calculateur');
                await expect(page.locator('html')).toHaveAttribute('dir', dir);
                await stabilize(page);

                const resume = page.locator('#formErrors');
                await expect(resume).toBeFocused();
                await expect(resume.locator('li')).toHaveCount(1);
                await expect(champ).toHaveValue('10000001');
                await expect(champ).toHaveAttribute('aria-invalid', 'true');
                await expect(champ).toHaveAccessibleDescription(borne);
                if (aide) await expect(champ).toHaveAccessibleDescription(new RegExp((await page.locator(aide).innerText()).slice(0, 12)));
                await expect(page.locator('[aria-invalid="true"]')).toHaveCount(1);

                // Le message visible tient dans l'écran, sous son champ.
                const message = page.locator(`${selecteur}_erreur`);
                await expect(message).toBeVisible();
                const [zoneChamp, zoneMessage] = [await champ.boundingBox(), await message.boundingBox()];
                expect(zoneMessage?.y).toBeGreaterThanOrEqual((zoneChamp?.y ?? 0) + (zoneChamp?.height ?? 0) - 1);
                expect((zoneMessage?.x ?? 0) + (zoneMessage?.width ?? 0)).toBeLessThanOrEqual(390);

                await rubrique.locator('> summary').click();
                await expect(rubrique).not.toHaveAttribute('open');
                await resume.focus();
                await page.keyboard.press('Tab');
                await expect(resume.getByRole('link', { name: borne })).toBeFocused();
                await page.keyboard.press('Enter');
                await expect(rubrique).toHaveAttribute('open', '');
                await expect(champ).toBeFocused();
            });
        }
    });
}
