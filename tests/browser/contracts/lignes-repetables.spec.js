// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const { LOCALE_DIRECTION, openResultPage, stabilize } = require('../helpers/simulation');

/**
 * Lignes répétables de l'assistant (#57, signalement du 14 décembre 2026).
 *
 * Sur écran large, le type, la saisie et la suppression d'une ligne gardent le
 * même bas : l'aide du plafond d'une indemnité ne décale aucun champ. Sur écran
 * étroit, la saisie reste lisible et la suppression reste dans la carte. L'aide
 * décrit le type et le montant de sa ligne pour les lecteurs d'écran, dans la
 * langue active (#17). Les deux chemins sont vérifiés : lignes restituées par
 * le serveur depuis le lien « Modifier » et lignes ajoutées par le bouton.
 *
 * Captures relues dans tests/browser/.output/preuves-assistant/lignes-repetables/
 * (artefact CI preuves-assistant).
 */
const DOSSIER = path.join(__dirname, '..', '.output', 'preuves-assistant', 'lignes-repetables');
const LARGEURS = [1280, 768, 390, 360, 320];
const CAPTURES = [1280, 390];
// Point de rupture md de Bootstrap : en dessous, les champs d'une ligne s'empilent.
const LARGE = 768;
// Début de l'aide, clé ui.calculator.ceiling_simulated.
const PLAFOND = { fr: /^Plafond simulé/, en: /^Simulated ceiling/, ar: /^السقف المحاكى/, es: /^Tope simulado/ };
// Aide complète des trois indemnités du contrat, dans l'ordre : transport et
// panier restitués, représentation ajoutée. Mêmes formulations que le tableau
// de la documentation, nombres au format de la langue (#17).
const AIDES = {
    fr: ['Plafond simulé : 500 MAD/mois', 'Plafond simulé : 35,84 MAD/jour travaillé', 'Plafond simulé : 10% du salaire de base'],
    en: ['Simulated ceiling: 500 MAD/month', 'Simulated ceiling: 35.84 MAD/working day', 'Simulated ceiling: 10% of base salary'],
    ar: ['السقف المحاكى : 500 درهم/شهر', 'السقف المحاكى : 35,84 درهم/يوم عمل', 'السقف المحاكى : 10% من الأجر الأساسي'],
    es: ['Tope simulado: 500 MAD/mes', 'Tope simulado: 35,84 MAD/día trabajado', 'Tope simulado: 10% del salario base'],
};
const COMPOSANTS = [
    { nom: 'indemnités', rubrique: '#step-indemnites', ligne: '#indemniteContainer .ind-row', ajout: '#addIndemnite', valeur: '12500.50' },
    { nom: 'heures supplémentaires', rubrique: '#step-heures-sup', ligne: '#hsContainer .hs-row', ajout: '#addHS', valeur: '744.5' },
];

/**
 * Boîtes des contrôles de chaque ligne, mesurées dans la page.
 * @param {string} selecteur
 */
function mesurerLignes(selecteur) {
    /** @param {Element | null} el */
    const boite = (el) => {
        if (!el) return null;
        const r = el.getBoundingClientRect();
        return { haut: r.top, bas: r.bottom, gauche: r.left, droite: r.right, largeur: r.width, hauteur: r.height };
    };
    return [...document.querySelectorAll(selecteur)].map((ligne) => {
        const saisie = /** @type {HTMLInputElement} */ (ligne.querySelector('input[type="number"]'));
        const carte = /** @type {HTMLElement} */ (ligne.closest('.card-body'));
        const style = getComputedStyle(carte);
        const r = carte.getBoundingClientRect();
        const aide = ligne.querySelector('.ind-plafond-hint');
        return {
            type: boite(ligne.querySelector('select')),
            saisie: boite(saisie.closest('.input-group') || saisie),
            saisieDeborde: saisie.scrollWidth > saisie.clientWidth,
            bouton: boite(ligne.querySelector('.remove-row')),
            aide: boite(aide),
            texteAide: aide ? (aide.textContent || '').trim() : null,
            // Zone de contenu de la carte, sans sa marge intérieure.
            contenu: { gauche: r.left + parseFloat(style.paddingLeft), droite: r.right - parseFloat(style.paddingRight) },
        };
    });
}

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`${locale} : les lignes répétables restent alignées et lisibles du mobile au bureau`, async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        // Le jeu synthétique contient deux indemnités et une ligne d'heures.
        await openResultPage(page, { locale });
        const partage = new URL(await page.locator('#shareUrl').inputValue());
        await page.goto(`/calculateur${partage.search}`, { waitUntil: 'domcontentloaded' });
        await expect(page.locator('html')).toHaveAttribute('dir', LOCALE_DIRECTION[locale]);
        await stabilize(page);

        for (const composant of COMPOSANTS) {
            const rubrique = page.locator(composant.rubrique);
            await expect(rubrique).toHaveAttribute('open', '');
            const lignes = page.locator(composant.ligne);
            const restituees = await lignes.count();
            expect(restituees, `${composant.nom} restituées par le serveur`).toBeGreaterThan(0);
            await rubrique.locator(composant.ajout).click();
            await expect(lignes).toHaveCount(restituees + 1);
            for (const saisie of await page.locator(`${composant.ligne} input[type="number"]`).all()) {
                await saisie.fill(composant.valeur);
            }
        }
        // Une indemnité au plafond proportionnel, dont l'aide est la plus longue.
        await page.locator('#indemniteContainer .ind-row').last().locator('select').selectOption('representation');
        for (const ligne of await page.locator('#indemniteContainer .ind-row').all()) {
            await expect(ligne.locator('select')).toHaveAccessibleDescription(PLAFOND[locale]);
            await expect(ligne.locator('input[type="number"]')).toHaveAccessibleDescription(PLAFOND[locale]);
        }
        await expect.soft(page.locator('#indemniteContainer .ind-plafond-hint'), 'aide du plafond dans la langue active')
            .toHaveText(AIDES[locale]);

        for (const largeur of LARGEURS) {
            await page.setViewportSize({ width: largeur, height: largeur >= LARGE ? 900 : 844 });
            expect.soft(await page.evaluate(() => document.documentElement.scrollWidth), `page à ${largeur} px`).toBeLessThanOrEqual(largeur);
            for (const composant of COMPOSANTS) {
                if (CAPTURES.includes(largeur)) {
                    await page.locator(composant.rubrique).screenshot({
                        path: path.join(DOSSIER, `${locale}-${composant.ajout.slice(1)}-${largeur}.png`),
                    });
                }
                const mesures = await page.evaluate(mesurerLignes, composant.ligne);
                for (const [index, l] of mesures.entries()) {
                    const nom = `${composant.nom}, ligne ${index + 1} à ${largeur} px`;
                    if (!l.type || !l.saisie || !l.bouton) throw new Error(`${nom} : contrôle introuvable`);
                    const basControles = Math.max(l.type.bas, l.saisie.bas, l.bouton.bas);
                    if (largeur >= LARGE) {
                        expect.soft(Math.abs(l.saisie.bas - l.type.bas), `${nom} : saisie alignée sur le type`).toBeLessThanOrEqual(1);
                        expect.soft(Math.abs(l.bouton.bas - l.type.bas), `${nom} : suppression alignée sur le type`).toBeLessThanOrEqual(1);
                    } else {
                        expect.soft(Math.abs(l.bouton.bas - l.saisie.bas), `${nom} : suppression alignée sur la saisie`).toBeLessThanOrEqual(1);
                    }
                    expect.soft(l.saisieDeborde, `${nom} : ${composant.valeur} visible sans défilement`).toBe(false);
                    const boites = [['type', l.type], ['saisie', l.saisie], ['suppression', l.bouton]];
                    if (l.aide) {
                        expect.soft(l.texteAide, `${nom} : aide du plafond renseignée`).not.toBe('');
                        expect.soft(l.aide.haut, `${nom} : aide sous les champs`).toBeGreaterThanOrEqual(basControles - 1);
                        boites.push(['aide', l.aide]);
                    }
                    for (const [controle, b] of boites) {
                        expect.soft(b.gauche, `${nom} : ${controle} dans la carte`).toBeGreaterThanOrEqual(l.contenu.gauche - 1);
                        expect.soft(b.droite, `${nom} : ${controle} dans la carte`).toBeLessThanOrEqual(l.contenu.droite + 1);
                    }
                    expect.soft(Math.min(l.bouton.largeur, l.bouton.hauteur), `${nom} : cible de suppression`).toBeGreaterThanOrEqual(24);
                }
            }
        }
    });
}
