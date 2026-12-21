// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const { LOCALE_DIRECTION, openResultPage, setLocale, stabilize } = require('../helpers/simulation');

/**
 * Ajout et suppression des lignes répétables (#57, arbitrage du 21 décembre 2026).
 *
 * Chaque rubrique a un seul bouton d'ajout, nommé d'après elle et placé sous
 * la liste : dans l'état vide, il suit le message, et une nouvelle ligne
 * apparaît juste au-dessus. L'ajout place le focus sur le type de la nouvelle
 * ligne. La suppression rend le focus au bouton d'ajout, y compris pour une
 * ligne restituée par le serveur.
 *
 * Captures relues dans tests/browser/.output/preuves-assistant/ajout-lignes/
 * (artefact CI preuves-assistant).
 */
const DOSSIER = path.join(__dirname, '..', '.output', 'preuves-assistant', 'ajout-lignes');
const RUBRIQUES = [
    {
        nom: 'heures supplémentaires',
        rubrique: '#step-heures-sup',
        ligne: '.hs-row',
        ajout: 'addHS',
        vide: '#hsPlaceholder',
        libelle: { fr: 'Ajouter des heures supplémentaires', en: 'Add overtime hours', ar: 'إضافة ساعات إضافية', es: 'Añadir horas extra' },
    },
    {
        nom: 'indemnités',
        rubrique: '#step-indemnites',
        ligne: '.ind-row',
        ajout: 'addIndemnite',
        vide: '#indemnitePlaceholder',
        libelle: { fr: 'Ajouter une indemnité', en: 'Add an allowance', ar: 'إضافة تعويض', es: 'Añadir una indemnización' },
    },
];

/**
 * Captures d'une rubrique à 1 280 et 390 px, puis retour à l'écran large.
 * @param {import('@playwright/test').Page} page
 * @param {string} selecteur
 * @param {string} nom
 */
async function capturer(page, selecteur, nom) {
    for (const largeur of [1280, 390]) {
        await page.setViewportSize({ width: largeur, height: largeur === 1280 ? 900 : 844 });
        await page.locator(selecteur).screenshot({ path: path.join(DOSSIER, `${nom}-${largeur}.png`) });
    }
    await page.setViewportSize({ width: 1280, height: 900 });
}

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`${locale} : un seul bouton d'ajout sous la liste guide le focus`, async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await setLocale(page, locale);
        await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
        await expect(page.locator('html')).toHaveAttribute('dir', LOCALE_DIRECTION[locale]);
        await stabilize(page);

        // Captures de l'état vide avant toute assertion.
        for (const r of RUBRIQUES) {
            await page.locator(`${r.rubrique} summary`).click();
            await capturer(page, r.rubrique, `${locale}-${r.ajout}-vide`);
        }

        for (const r of RUBRIQUES) {
            const rubrique = page.locator(r.rubrique);
            const bouton = rubrique.getByRole('button', { name: r.libelle[locale], exact: true });
            await expect(bouton, `${r.nom} : bouton d'ajout nommé d'après la rubrique`).toHaveCount(1);
            await expect(bouton).toHaveId(r.ajout);
            await expect(rubrique.locator('button:not(.remove-row)'), `${r.nom} : aucun autre bouton`).toHaveCount(1);

            const vide = rubrique.locator(r.vide);
            await expect(vide).toBeVisible();
            expect(await vide.evaluate((message) => message.nextElementSibling?.id), `${r.nom} : bouton juste sous le message`).toBe(r.ajout);

            // Ajout à la souris puis au clavier : la ligne apparaît au-dessus du bouton et reçoit le focus.
            const lignes = rubrique.locator(r.ligne);
            await bouton.click();
            await expect(lignes).toHaveCount(1);
            await expect(lignes.first().locator('select')).toBeFocused();
            await expect(vide).toBeHidden();
            await bouton.focus();
            await page.keyboard.press('Enter');
            await expect(lignes).toHaveCount(2);
            await expect(lignes.nth(1).locator('select')).toBeFocused();
            const derniere = await lignes.nth(1).boundingBox();
            const cible = await bouton.boundingBox();
            if (!derniere || !cible) throw new Error(`${r.nom} : boîtes introuvables`);
            expect(derniere.y + derniere.height, `${r.nom} : nouvelle ligne au-dessus du bouton`).toBeLessThanOrEqual(cible.y + 1);
            await capturer(page, r.rubrique, `${locale}-${r.ajout}-lignes`);

            // Suppression : le focus revient au bouton, puis l'état vide réapparaît.
            await lignes.nth(1).locator('.remove-row').click();
            await expect(lignes).toHaveCount(1);
            await expect(bouton).toBeFocused();
            await lignes.first().locator('.remove-row').click();
            await expect(lignes).toHaveCount(0);
            await expect(vide).toBeVisible();
            await expect(bouton).toBeFocused();
        }
    });
}

test('fr : supprimer une ligne restituée rend le focus au bouton d’ajout', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    // Le jeu synthétique contient deux indemnités et une ligne d'heures.
    await openResultPage(page, { locale: 'fr' });
    const partage = new URL(await page.locator('#shareUrl').inputValue());
    await page.goto(`/calculateur${partage.search}`, { waitUntil: 'domcontentloaded' });
    await stabilize(page);

    for (const r of RUBRIQUES) {
        const rubrique = page.locator(r.rubrique);
        await expect(rubrique).toHaveAttribute('open', '');
        const lignes = rubrique.locator(r.ligne);
        const restituees = await lignes.count();
        expect(restituees, `${r.nom} restituées`).toBeGreaterThan(0);
        await lignes.first().locator('.remove-row').click();
        await expect(lignes).toHaveCount(restituees - 1);
        await expect(rubrique.getByRole('button', { name: r.libelle.fr, exact: true })).toBeFocused();
    }
});
