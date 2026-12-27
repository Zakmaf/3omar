// @ts-check
/**
 * Impression du résultat (#211, #49) : vrai PDF A4 produit par Chromium. Un cas
 * courant tient sur une page dans chaque langue, un cas chargé sur deux au plus.
 * Le PDF et les captures sont dans tests/browser/.output/preuves-impression.
 */
const fs = require('fs');
const path = require('path');
const { test, expect } = require('@playwright/test');
const { openResultPage, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow, findFragmentedAmounts } = require('../helpers/layout');

const SORTIE = path.join(__dirname, '..', '.output', 'preuves-impression');

/** Toutes les rubriques, avertissements compris. Valeurs fictives. */
const CHARGE = {
    salaire_base: 14000, autres_primes: 250, avantages_cnss: 200, retenues_exonerees_ir: 80, rc_mode: 'paie', prevoyance_salarie: 0.3,
    rc_part_employeur: 4000, amo_mode: 'sans_prelevement', mutuelle_patronale_inconnu: 1, cimr_taux: 12, nb_enfants: 6, aides_sociales_deja_versees: 2000,
    'heures_sup[1][type]': 'repos_nocturne', 'heures_sup[1][nb_heures]': 4,
    'indemnites[0][montant]': 700, 'indemnites[2][type]': 'voiture_fonction', 'indemnites[2][montant]': 1100,
    'indemnites[3][type]': 'outillage', 'indemnites[3][montant]': 200, 'indemnites[4][type]': 'aide_sociale', 'indemnites[4][montant]': 2000,
    'indemnites[5][type]': 'representation', 'indemnites[5][montant]': 1800,
};

/** Nombre de pages : objets /Type /Page du PDF. @param {Buffer} pdf */
const pages = (pdf) => (pdf.toString('latin1').match(/\/Type\s*\/Page(?!s)/g) || []).length;

/** @param {import('@playwright/test').Page} page @param {string} nom */
async function imprimer(page, nom) {
    await page.emulateMedia({ media: 'print' });
    await stabilize(page);
    fs.mkdirSync(SORTIE, { recursive: true });
    const pdf = await page.pdf({ path: path.join(SORTIE, `${nom}.pdf`), preferCSSPageSize: true });
    await page.emulateMedia({ media: 'screen' });
    return pdf;
}

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`${locale} : un cas courant tient sur une page A4, un cas chargé sur deux au plus`, async ({ page }) => {
        await openResultPage(page, { locale });
        expect(pages(await imprimer(page, `${locale}-courant`)), 'cas courant').toBe(1);

        await openResultPage(page, { locale, fields: CHARGE });
        const nombrePages = pages(await imprimer(page, `${locale}-charge`));
        expect([1, 2], `Le PDF du cas chargé (${locale}) doit contenir 1 ou 2 pages (décompte obtenu = ${nombrePages})`).toContain(nombrePages);
    });
}

for (const theme of ['light', 'dark']) {
    test(`thème ${theme} : seul le gabarit sort, en noir sur blanc et sans débordement`, async ({ page }) => {
        await page.addInitScript((t) => localStorage.setItem('theme', t), theme);
        await openResultPage(page, { fields: CHARGE });
        await expect(page.locator('[data-impression]'), 'invisible à l’écran').toBeHidden();

        await page.setViewportSize({ width: 703, height: 1000 });
        await page.emulateMedia({ media: 'print' });
        await stabilize(page);
        await expect(page.locator('[data-impression]')).toBeVisible();
        for (const ecran of ['.result-page', 'nav.navbar', 'footer', 'canvas', '.skip-link']) {
            await expect(page.locator(ecran).first(), ecran).toBeHidden();
        }
        await expect(page.locator('[data-impression] a')).toHaveCount(0);

        const couleurs = await page.evaluate(() => ({
            fond: getComputedStyle(document.body).backgroundColor,
            textes: [...new Set(Array.from(document.querySelectorAll('[data-impression] *')).map((el) => getComputedStyle(el).color))],
        }));
        expect(couleurs).toEqual({ fond: 'rgb(255, 255, 255)', textes: ['rgb(0, 0, 0)'] });
        expect((await measureHorizontalOverflow(page)).overflow).toBeLessThanOrEqual(1);
        expect(await findFragmentedAmounts(page)).toEqual([]);
    });
}
