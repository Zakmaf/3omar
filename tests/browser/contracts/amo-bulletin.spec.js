// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow } = require('../helpers/layout');

const preuves = path.join(__dirname, '..', '.output', 'preuves-cout-employeur');
for (const [locale, width, height] of /** @type {const} */ ([['fr', 1440, 900], ['fr', 720, 450], ['ar', 390, 844]])) {
    test.describe('AMO sur le bulletin ' + locale + ' ' + width, () => {
        test.use({ viewport: { width, height } });

        test('choix au clavier, parts distinctes et reprise du lien', async ({ page }) => {
            await setLocale(page, locale);
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await page.locator('#salaire_base').fill('10000');
            await page.locator('#step-mutuelle > summary').press('Enter');
            const mode = page.locator('#amo_mode');
            const taux = page.locator('#amo_taux_salarie');
            await expect(mode).toHaveValue('standard');
            await expect(taux).toBeDisabled();
            await mode.press('End');
            await expect(mode).toHaveValue('personnalise');
            await taux.fill('1.5');
            const exoneration = page.locator('#amo_exoneration_partielle');
            await expect(exoneration).toBeHidden();
            await expect(exoneration).toBeDisabled();
            await mode.press('ArrowUp');
            await expect(mode).toHaveValue('sans_prelevement');
            await expect(taux).toBeDisabled();
            await expect(exoneration).toBeVisible();
            await expect(exoneration).toHaveValue('0');
            expect((await measureHorizontalOverflow(page)).overflow).toBeLessThanOrEqual(1);
            await page.locator('[data-amo-choice]').screenshot({ path: path.join(preuves, 'amo-' + width + '.png') });

            await page.locator('#payrollForm .quick-submit-panel button[type="submit"]').click();
            await page.waitForURL('**/calculateur/calculer');
            await stabilize(page);
            await expect(page.locator('[data-amo-employee="sans_prelevement"]')).toContainText('0,00%');
            const patronal = page.locator('[data-amo-employer]');
            await expect(patronal).toContainText('411,00');
            await expect(patronal).toContainText('4,11%');
            expect((await measureHorizontalOverflow(page)).overflow).toBeLessThanOrEqual(1);
            await patronal.screenshot({ path: path.join(preuves, 'amo-employeur-' + width + '.png') });
            const url = new URL(await page.locator('#shareUrl').inputValue(), 'http://localhost');
            await page.goto(url.pathname + url.search);
            await expect(mode).toHaveValue('sans_prelevement');
            await expect(taux).toBeDisabled();

            // Exonération partielle déclarée : solidarité seule, reprise par le lien.
            await exoneration.selectOption('1');
            await page.locator('#payrollForm .quick-submit-panel button[type="submit"]').click();
            await page.waitForURL('**/calculateur/calculer');
            await expect(patronal).toContainText('185,00');
            await expect(patronal).toContainText('1,85%');
            const reprise = new URL(await page.locator('#shareUrl').inputValue(), 'http://localhost');
            await page.goto(reprise.pathname + reprise.search);
            await expect(exoneration).toHaveValue('1');
        });
    });
}
