// @ts-check
const path = require('node:path');
const { test, expect } = require('@playwright/test');
const { setLocale, openResultPage, stabilize } = require('../helpers/simulation');

/**
 * Ordre affiché des groupes de chiffres (#440). Séparés par une espace
 * ordinaire dans un texte arabe, « 14 254,50 » se lit « 254,50 14 ».
 * La position de chaque groupe est mesurée dans le navigateur.
 */
const PAGES = [
    '/',
    '/calculateur',
    '/documentation',
    '/fiabilite',
    '/calcul-salaire-net-maroc',
    '/cnss-amo-maroc',
    '/cout-employeur-maroc',
    '/prime-anciennete-maroc',
];

/** @param {import('@playwright/test').Page} page */
async function lireMontants(page) {
    return page.evaluate(() => {
        for (const volet of document.querySelectorAll('details')) volet.open = true;

        const motif = /(?<![\d,.])-?\d{1,3}(?:[ \u00A0\u202F]\d{3})+(?!\d)/g;
        const textes = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        const inverses = [];
        let mesures = 0;

        for (let noeud = textes.nextNode(); noeud; noeud = textes.nextNode()) {
            const texte = noeud.nodeValue || '';
            if (noeud.parentElement?.closest('script, style, option, textarea')) continue;

            for (const montant of texte.matchAll(motif)) {
                let debut = montant.index;
                // Un signe moins forme son propre groupe, attendu à gauche du nombre.
                const parties = montant[0].split(/[ \u00A0\u202F]|(?<=-)/);
                const groupes = parties.map((groupe) => {
                    const zone = document.createRange();
                    zone.setStart(noeud, debut);
                    zone.setEnd(noeud, debut + groupe.length);
                    debut += groupe.length + (groupe === '-' ? 0 : 1);
                    return zone.getBoundingClientRect();
                });
                if (groupes.some((g) => g.width === 0)) continue;

                mesures += 1;
                const inverse = groupes.some((g, i) => i > 0
                    && Math.abs(g.top - groupes[i - 1].top) < 4
                    && g.left < groupes[i - 1].left);
                if (inverse) inverses.push(texte.trim().replace(/\s+/g, ' ').slice(0, 80));
            }
        }

        return { mesures, inverses };
    });
}

/** @param {import('@playwright/test').Page} page @param {string} nom */
async function verifier(page, nom) {
    const { mesures, inverses } = await lireMontants(page);
    expect.soft(mesures, `${nom} : des montants sont mesurés`).toBeGreaterThan(0);
    expect.soft(inverses, `${nom} : groupes de chiffres dans l'ordre`).toEqual([]);
}

for (const locale of ['fr', 'ar']) {
    test(`${locale} : un net négatif garde son signe à gauche dans l'avertissement`, async ({ page }) => {
        await openResultPage(page, { locale, fields: { retenues_imposees_ir: 30000 } });
        await expect(page.locator('[data-result-block="checks"]')).toContainText(/-\d{1,3}[\s\u00A0]\d{3},\d{2}/);
        await verifier(page, 'résultat négatif');
    });

    test(`${locale} : les pages publiques gardent l'ordre des chiffres d'un montant`, async ({ page }) => {
        await setLocale(page, locale);
        for (const chemin of PAGES) {
            await page.goto(chemin, { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await verifier(page, chemin);
        }
    });

    test(`${locale} : le résultat et la comparaison gardent l'ordre des chiffres d'un montant`, async ({ page }) => {
        // Sous le SMIG, le moteur ajoute un avertissement qui contient deux montants.
        await openResultPage(page, { locale, fields: { salaire_base: 3000 } });
        await expect(page.locator('[data-result-block="warnings"]')).toContainText(/3[\s\u00A0]000,00/);
        await verifier(page, 'résultat');
        const a = new URL(await page.locator('#shareUrl').inputValue()).searchParams.get('s') || '';

        await openResultPage(page, { locale, fields: { salaire_base: 15000 } });
        const b = new URL(await page.locator('#shareUrl').inputValue()).searchParams.get('s') || '';

        await page.goto(`/calculateur/comparer?a=${encodeURIComponent(a)}&b=${encodeURIComponent(b)}`, { waitUntil: 'domcontentloaded' });
        await stabilize(page);
        await expect(page.locator('.cmp-delta-card')).toHaveCount(2);
        // Capture relue dans l'artefact CI preuves-navigation.
        await page.locator('main').screenshot({ path: path.join(__dirname, '..', '.output', 'preuves-navigation', `montants-comparaison-${locale}.png`) });
        await verifier(page, 'comparaison');

        // Le signe d'un écart reste à gauche du nombre, comme sur le résultat.
        const signes = await page.locator('.cmp-table td').evaluateAll((cellules) => cellules.flatMap((cellule) => {
            const textes = document.createTreeWalker(cellule, NodeFilter.SHOW_TEXT);
            for (let noeud = textes.nextNode(); noeud; noeud = textes.nextNode()) {
                const signe = /^\s*([+-]) .*\d/.exec(noeud.nodeValue || '');
                if (!signe) continue;
                const gauche = (debut) => {
                    const zone = document.createRange();
                    zone.setStart(noeud, debut);
                    zone.setEnd(noeud, debut + 1);
                    return zone.getBoundingClientRect().left;
                };
                return [gauche(signe[0].indexOf(signe[1])) < gauche(signe[0].search(/\d/))];
            }
            return [];
        }));
        expect.soft(signes.length, 'des écarts signés sont affichés').toBeGreaterThan(0);
        expect.soft(signes.every(Boolean), 'signe à gauche du nombre').toBe(true);
    });
}
