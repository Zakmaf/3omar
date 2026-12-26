// @ts-check
const zlib = require('node:zlib');
const { test, expect } = require('@playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const { setLocale, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow } = require('../helpers/layout');

/**
 * Contrastes, zones défilantes au clavier, niveaux de titre et largeur des pages
 * que les autres contrats ne parcourent pas, blocs dépliés (#458).
 */
const lien = (/** @type {Record<string, unknown>} */ saisie) => zlib
    .deflateRawSync(JSON.stringify({ v: 1, i: { mode: 'gross_to_net', type_frais_pro: 'commun', exercice: 2027, ...saisie } }))
    .toString('base64url');

const PAGES = [
    '/documentation',
    '/api-documentation',
    '/',
    '/confidentialite',
    '/cout-employeur-maroc',
    `/calculateur/comparer?a=${lien({ salaire_base: 12000 })}&b=${lien({ salaire_base: 13000 })}`,
];

for (const theme of /** @type {const} */ (['light', 'dark'])) {
    test.describe(`Pages publiques sur mobile, thème ${theme}`, () => {
        test.use({ colorScheme: theme, viewport: { width: 390, height: 844 } });

        for (const page of PAGES) {
            const nom = page.split('?')[0];
            test(nom, async ({ page: onglet }) => {
                await setLocale(onglet, 'fr');
                expect((await onglet.goto(page, { waitUntil: 'domcontentloaded' }))?.status()).toBe(200);
                await expect(onglet.locator('html')).toHaveAttribute('data-bs-theme', theme);
                await onglet.evaluate(() => document.querySelectorAll('details').forEach((bloc) => { bloc.open = true; }));
                await stabilize(onglet);

                expect((await measureHorizontalOverflow(onglet)).overflow, 'débordement horizontal').toBeLessThanOrEqual(1);

                // Les lignes teintées des tableaux sombres ont leur contrat, theme-sombre (#456).
                const { violations } = await new AxeBuilder({ page: onglet })
                    .withRules(['color-contrast', 'scrollable-region-focusable', 'heading-order'])
                    .exclude('.table-light')
                    .analyze();
                expect(violations.flatMap((regle) => regle.nodes.map((noeud) => `${regle.id} ${noeud.target} ${noeud.any[0]?.message ?? ''}`))).toEqual([]);
            });
        }
    });
}

test('la page API nomme la valeur null dans les listes de valeurs', async ({ page }) => {
    await page.goto('/api-documentation', { waitUntil: 'domcontentloaded' });
    await page.locator('#brut-vers-net details').first().locator('summary').click();
    await expect(page.locator('.api-champs tr', { hasText: 'rc_mode' }).first()).toContainText('(paie, paie_sans_deduction, hors_paie, null)');
});
