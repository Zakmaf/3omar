// @ts-check
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { openResultPage } = require('../helpers/simulation');
const { measureHorizontalOverflow, findFragmentedAmounts } = require('../helpers/layout');

// Même témoin synthétique que ProjectionIrTest, sans les compléments du profil du harnais.
const temoin = {
    exercice: 2027, salaire_base: 20000, nb_annees_anciennete: 0, prime_bilan: 0, prime_rendement: 0,
    nb_enfants: 0, conjoint_charge: 0, cimr_taux: 0, cimr_taux_employeur: 0, rc_mode: 'paie',
    retraite_complementaire_mensuel: 0, rc_part_employeur: 0, mutuelle_salarie: 0, retenues_imposees_ir: 0,
    'heures_sup[0][nb_heures]': 0, 'indemnites[0][montant]': 0, 'indemnites[1][montant]': 0,
};

for (const [locale, ir, net] of [
    ['fr', '3 270,80', '17 590,03'],
    ['ar', '3,270.80', '17,590.03'],
    ['en', '3,270.80', '17,590.03'],
    ['es', '3.270,80', '17.590,03'],
]) {
    test(`Projection IR en ${locale}, du résumé au net indicatif au clavier`, async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await page.emulateMedia({ colorScheme: 'light' });
        await openResultPage(page, { locale, fields: temoin });
        const resume = page.locator('[data-projection-resume]');
        const bloc = page.locator('#projection-ir');
        await expect(resume).toBeVisible();
        await expect(resume).toContainText('2028');
        await expect(resume).toContainText('2030');
        await expect(bloc).not.toContainText('projection.');
        await expect(bloc).toHaveCSS('direction', locale === 'ar' ? 'rtl' : 'ltr');
        await expect(bloc.locator('tbody th')).toHaveText(['2027', '2028', '2029', '2030', '2031']);
        await expect(bloc.locator('td > bdi[dir="ltr"]')).toHaveCount(15);
        await expect(bloc.locator('[data-ir-mensuel]').first()).toHaveText(ir);
        await expect(bloc.getByRole('table')).toBeVisible();
        const barres = await bloc.locator('.projection-barre').evaluateAll(elements =>
            elements.map(el => parseFloat(getComputedStyle(el, '::before').width)));
        expect(barres).toHaveLength(5);
        expect(barres[0]).toBeGreaterThan(barres[1]);
        expect(barres[3]).toBeGreaterThan(0);
        expect(barres[3]).toEqual(barres[4]);

        await resume.getByRole('link').press('Enter');
        await expect(bloc).toBeFocused();
        await page.keyboard.press('Tab');
        const choix = bloc.getByRole('radio');
        await expect(choix.nth(1)).toBeFocused();
        await expect(choix.nth(1)).toBeChecked();
        await expect(bloc.locator('.projection-net:visible')).toContainText('2028');
        const url = page.url();
        await page.keyboard.press('ArrowDown');
        await expect(choix.nth(2)).toBeChecked();
        await expect(choix.nth(2)).toBeFocused();
        await expect(choix.nth(2)).toHaveCSS('outline-style', 'solid');
        await expect(bloc.locator('.projection-net:visible strong bdi')).toHaveText(net);
        await expect(choix.nth(2)).toHaveAccessibleDescription(/2029/);
        await expect(page).toHaveURL(url);
        await page.keyboard.press('Tab');
        await expect(bloc.locator('[data-table-scroll]')).toBeFocused();

        for (const width of [1280, 320, 390]) {
            await page.setViewportSize({ width, height: 844 });
            expect((await measureHorizontalOverflow(page)).overflow, String(width)).toBeLessThanOrEqual(1);
            expect(await findFragmentedAmounts(page)).toEqual([]);
            const largeur = await bloc.locator('[data-table-scroll]').evaluate(el => el.scrollWidth - el.clientWidth);
            expect(largeur, `tableau à ${width} px`).toBeLessThanOrEqual(1);
        }

        for (const sombre of [false, true]) {
            await page.emulateMedia({ colorScheme: sombre ? 'dark' : 'light' });
            await expect(page.locator('html')).toHaveAttribute('data-bs-theme', sombre ? 'dark' : 'light');
            const { violations } = await new AxeBuilder({ page })
                .include('[data-projection-resume], #projection-ir')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
                .analyze();
            const graves = violations.filter(v => ['critical', 'serious'].includes(v.impact));
            expect(graves.map(v => [v.id, v.nodes.map(n => n.target)])).toEqual([]);
        }
    });
}

test('Le résumé distingue un IR nul d’un IR mensuel stable et positif', async ({ page }) => {
    const resume = page.locator('[data-projection-resume]');
    await openResultPage(page, { fields: { ...temoin, salaire_base: 8000 } });
    await expect(resume).toContainText('resterait nul');
    await openResultPage(page, { fields: { ...temoin, salaire_base: 9000 } });
    await expect(resume).toContainText(/resterait à [1-9]\d*,\d{2} MAD par mois/);
});
