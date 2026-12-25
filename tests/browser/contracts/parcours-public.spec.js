// @ts-check
/**
 * Parcours de saisie par public (#212, #48, #129) : rubriques montrées, saisie
 * jamais perdue, charges employeur inconnues par défaut, coût en tête pour
 * l'employeur et aide « Je recopie mon bulletin ».
 */
const { test, expect } = require('@playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const { setLocale, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow } = require('../helpers/layout');

const SORTIE = 'tests/browser/.output/preuves-parcours';

/** @param {import('@playwright/test').Page} page @param {string} [url] @param {string} [locale] */
async function ouvrir(page, url = '/calculateur', locale = 'fr') {
    await setLocale(page, locale);
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    await stabilize(page);
}

/** @param {import('@playwright/test').Page} page */
const visibles = (page) => page.locator('details[data-step-section]:visible').evaluateAll((els) => els.map((el) => el.id.replace('step-', '')));

test('chaque public voit ses rubriques, dans le même ordre que l’assistant', async ({ page }) => {
    await ouvrir(page);
    expect(await visibles(page)).toEqual(['remuneration', 'charges-famille', 'primes', 'heures-sup', 'indemnites', 'cimr', 'mutuelle']);
    await expect(page.locator('#autresRubriques')).toHaveText('Afficher les autres rubriques (2)');

    await page.getByLabel('Employeur', { exact: true }).check();
    expect(await visibles(page)).toEqual(['remuneration', 'charges-famille', 'primes', 'indemnites', 'cimr', 'employeur']);
    await expect(page.locator('#step-employeur')).toHaveAttribute('open', '');
    await expect(page.locator('[data-wizard-nav]:visible')).toHaveCount(6);

    await page.getByLabel('RH ou paie', { exact: true }).check();
    expect(await visibles(page)).toHaveLength(9);
    await expect(page.locator('#autresRubriques')).toBeHidden();
});

test('changer de public ne masque ni n’efface une saisie', async ({ page }) => {
    await ouvrir(page, '/calculateur?public=paie');
    await page.locator('#step-retenues > summary').click();
    await page.locator('#retenues_imposees_ir').fill('250');
    await page.getByLabel('Salarié', { exact: true }).check();
    await expect(page.locator('#retenues_imposees_ir')).toBeVisible();
    await expect(page.locator('#retenues_imposees_ir')).toHaveValue('250');
    expect(await visibles(page)).not.toContain('employeur');
});

test('un lien de rubrique et le bouton révèlent les rubriques rangées', async ({ page }) => {
    await ouvrir(page, '/calculateur#step-employeur');
    await expect(page.locator('#step-employeur')).toHaveAttribute('open', '');

    await ouvrir(page, '/calculateur?profil=');
    await page.locator('#autresRubriques').click();
    await expect(page.locator('#step-employeur > summary')).toBeFocused();
    expect(await visibles(page)).toHaveLength(9);
});

test('salarié : quatre réponses donnent un net, et le coût reste annoncé comme incomplet', async ({ page }) => {
    await ouvrir(page);
    await page.locator('#salaire_base').fill('10000');
    await page.locator('.quick-submit-panel button[type="submit"]').click();
    await page.waitForURL('**/calculateur/calculer');
    await expect(page.locator('.result-kpi').first()).toHaveClass(/result-kpi-gross/);
    await expect(page.locator('.result-kpi-employer [data-employer-missing] li')).toHaveCount(5);

    // Modifier ne montre toujours aucun champ employeur.
    await page.locator('[data-modifier-simulation]').click();
    await stabilize(page);
    expect(await visibles(page)).not.toContain('employeur');
    await expect(page.locator('#mutuelle_patronale_toggle')).toBeChecked();
});

test('employeur : le coût total vient en premier et le public suit les retours', async ({ page }) => {
    await ouvrir(page, '/calculateur?public=employeur');
    await page.locator('#salaire_base').fill('10000');
    await page.locator('#mutuelle_patronale_toggle').uncheck();
    await page.locator('#mutuelle_patronale').fill('300');
    await page.locator('.quick-submit-panel button[type="submit"]').click();
    await page.waitForURL('**/calculateur/calculer');
    await expect(page.locator('.result-kpi').first()).toHaveClass(/result-kpi-employer/);
    await expect(page.locator('[data-employer-missing] li')).toHaveCount(4);

    await page.locator('[data-modifier-simulation]').click();
    await expect(page.getByLabel('Employeur', { exact: true })).toBeChecked();
    await expect(page.locator('#mutuelle_patronale')).toHaveValue('300');
});

test('retour du navigateur : le public et les charges saisies restent, et repartent à l’identique', async ({ page }) => {
    await ouvrir(page);
    await page.getByLabel('Employeur', { exact: true }).check();
    await page.locator('#salaire_base').fill('11000');
    await page.locator('#mutuelle_patronale_toggle').uncheck();
    await page.locator('#mutuelle_patronale').fill('444');
    await page.locator('.quick-submit-panel button[type="submit"]').click();
    await page.waitForURL('**/calculateur/calculer');
    const montants = await page.locator('.result-kpi-value .num').allInnerTexts();
    await expect(page.locator('[data-employer-missing] li')).toHaveCount(4);

    await page.goBack();
    await expect(page.getByLabel('Employeur', { exact: true })).toBeChecked();
    await expect(page.locator('#mutuelle_patronale')).toBeVisible();
    await expect(page.locator('#mutuelle_patronale')).toHaveValue('444');
    await page.locator('.quick-submit-panel button[type="submit"]').click();
    await page.waitForURL('**/calculateur/calculer');
    expect(await page.locator('.result-kpi-value .num').allInnerTexts()).toEqual(montants);
    await expect(page.locator('[data-employer-missing] li')).toHaveCount(4);
});

test('une saisie vidée ne retient pas une rubrique rangée', async ({ page }) => {
    await ouvrir(page, '/calculateur?public=paie');
    await page.locator('#step-retenues > summary').click();
    await page.locator('#retenues_imposees_ir').fill('250');
    await page.locator('#retenues_imposees_ir').fill('');
    await page.getByLabel('Salarié', { exact: true }).check();
    await expect(page.locator('#step-retenues')).toBeHidden();
});

test('une erreur garde le public et montre le champ refusé', async ({ page }) => {
    await ouvrir(page, '/calculateur?public=employeur');
    await page.locator('#autresRubriques').click();
    await page.locator('#step-retenues > summary').click();
    await page.locator('#retenues_imposees_ir').fill('20000000');
    await page.locator('#payrollForm').evaluate((form) => form.setAttribute('novalidate', ''));
    await page.locator('.quick-submit-panel button[type="submit"]').click();
    await expect(page.locator('#formErrors')).toBeVisible();
    await expect(page.getByLabel('Employeur', { exact: true })).toBeChecked();
    await expect(page.locator('#retenues_imposees_ir')).toBeVisible();
});

for (const locale of ['fr', 'ar']) {
    for (const width of [390, 1440]) {
        test(`${locale} ${width} px : aide au bulletin, contraste et largeur`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await ouvrir(page, '/calculateur', locale);
            await page.screenshot({ path: `${SORTIE}/${locale}-${width}.png` });

            await page.locator('#aideBulletin > summary').click();
            await expect(page.locator('#aideBulletin dt')).toHaveCount(9);
            expect((await measureHorizontalOverflow(page)).overflow).toBeLessThanOrEqual(1);
            const { violations } = await new AxeBuilder({ page }).include('#aideBulletin').include('.calculator-public').include('.simulator-flow').analyze();
            expect(violations.map((v) => `${v.id} ${v.nodes.map((n) => n.target)}`)).toEqual([]);
            await page.locator('#aideBulletin').screenshot({ path: `${SORTIE}/${locale}-${width}-bulletin.png` });

            await page.locator('#aideBulletin [data-aller-rubrique]').last().click();
            await expect(page.locator('#step-retenues')).toHaveAttribute('open', '');
            await expect(page.locator('#step-retenues > summary')).toBeFocused();
        });
    }
}
