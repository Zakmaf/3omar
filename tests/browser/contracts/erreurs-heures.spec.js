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

/**
 * Lignes d'une rubrique dans le corps envoyé, par clé : chaque champ doit y
 * figurer une seule fois, sinon une ligne écrase l'autre côté serveur.
 * @param {URLSearchParams} corps
 * @param {string} rubrique
 */
function lignesTransmises(corps, rubrique) {
    /** @type {Record<string, Record<string, string[]>>} */
    const lignes = {};
    for (const cle of new Set(corps.keys())) {
        const morceaux = new RegExp(`^${rubrique}\\[([^\\]]+)\\]\\[([^\\]]+)\\]$`).exec(cle);
        if (!morceaux) continue;
        const [, index, champ] = morceaux;
        (lignes[index] ??= {})[champ] = corps.getAll(cle);
    }
    return lignes;
}

test.describe('Lignes répétables ajoutées après un refus serveur', () => {
    test('une ligne ajoutée prend une clé libre et chaque ligne est transmise', async ({ page }) => {
        await setLocale(page, 'fr');
        await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
        await page.locator('#salaire_base').fill('10000');

        // Trois lignes par rubrique, puis suppression de la ligne du milieu :
        // le serveur restitue les clés 0 et 2.
        const heures = page.locator('#step-heures-sup');
        await heures.locator('summary').click();
        for (let n = 0; n < 3; n++) await heures.locator('#addHS').click();
        await heures.locator('#heures_sup_0_nb_heures').fill('2');
        await heures.locator('#heures_sup_1_nb_heures').fill('3');
        await heures.locator('#heures_sup_2_nb_heures').fill('745');
        await heures.locator('.hs-row').nth(1).locator('.remove-row').click();

        const indemnites = page.locator('#step-indemnites');
        await indemnites.locator('summary').click();
        for (let n = 0; n < 3; n++) await indemnites.locator('#addIndemnite').click();
        for (const [cle, type, montant] of [['0', 'transport', '100'], ['1', 'salissure', '50'], ['2', 'outillage', '60']]) {
            await indemnites.locator(`#indemnites_${cle}_type`).selectOption(type);
            await indemnites.locator(`#indemnites_${cle}_montant`).fill(montant);
        }
        await indemnites.locator('.ind-row').nth(1).locator('.remove-row').click();

        const refus = page.waitForResponse((reponse) => reponse.request().method() === 'POST'
            && new URL(reponse.url()).pathname === '/calculateur/calculer');
        await page.locator('#payrollForm button[type="submit"]').last().click();
        expect((await refus).status()).toBe(302);
        await page.waitForURL('**/calculateur');
        await expect(page.locator('#formErrors li')).toHaveCount(1);
        // Le message désigne la deuxième ligne visible, malgré sa clé 2 (#57).
        await expect(page.locator('#formErrors li')).toContainText(/ligne 2\b/);
        await expect(heures.locator('#heures_sup_2_nb_heures_erreur')).toContainText(/ligne 2\b/);

        // Les lignes restituées gardent leurs clés, donc leurs erreurs.
        await expect(heures.locator('.hs-row')).toHaveCount(2);
        await expect(heures.locator('#heures_sup_0_nb_heures')).toHaveValue('2');
        await expect(heures.locator('#heures_sup_2_nb_heures')).toHaveValue('745');
        await expect(heures.locator('#heures_sup_2_nb_heures')).toHaveAttribute('aria-describedby', 'heures_sup_2_nb_heures_erreur');
        await expect(indemnites.locator('.ind-row')).toHaveCount(2);
        await expect(indemnites.locator('#indemnites_0_montant')).toHaveValue('100');
        await expect(indemnites.locator('#indemnites_2_montant')).toHaveValue('60');

        await heures.locator('#addHS').click();
        await indemnites.locator('#addIndemnite').click();
        await expect(heures.locator('.hs-row')).toHaveCount(3);
        await expect(indemnites.locator('.ind-row')).toHaveCount(3);

        // Chaque libellé, aide de plafond et erreur désigne un champ de sa propre ligne.
        const liens = await page.locator('#payrollForm').evaluate((form) => {
            const champs = [...form.querySelectorAll('.hs-row, .ind-row')].flatMap((ligne) =>
                [...ligne.querySelectorAll('[id]')].map((element) => element.id));
            const nomsDoublons = [...form.querySelectorAll('.hs-row [name], .ind-row [name]')]
                .map((champ) => champ.getAttribute('name'))
                .filter((nom, rang, tous) => tous.indexOf(nom) !== rang);
            const etrangers = [...form.querySelectorAll('.hs-row, .ind-row')].flatMap((ligne) => [
                ...[...ligne.querySelectorAll('label')]
                    .filter((libelle) => !libelle.control || !ligne.contains(libelle.control))
                    .map((libelle) => `libellé ${libelle.htmlFor}`),
                ...[...ligne.querySelectorAll('[aria-describedby]')].flatMap((champ) =>
                    (champ.getAttribute('aria-describedby') || '').split(/\s+/)
                        .filter((id) => !ligne.contains(document.getElementById(id)))
                        .map((id) => `description ${id} de ${champ.id}`)),
            ]);
            return {
                idsDoublons: champs.filter((id, rang, tous) => tous.indexOf(id) !== rang),
                nomsDoublons,
                etrangers,
            };
        });
        // Contrôle souple : la suite montre aussi l'effet sur les données envoyées.
        expect.soft(liens, 'liens propres à chaque ligne').toEqual({ idsDoublons: [], nomsDoublons: [], etrangers: [] });

        // Correction de l'erreur et saisie des nouvelles lignes, repérées par position.
        await heures.locator('.hs-row').nth(1).locator('input[type="number"]').fill('4');
        await heures.locator('.hs-row').last().locator('input[type="number"]').fill('5');
        const nouvelleIndemnite = indemnites.locator('.ind-row').last();
        await nouvelleIndemnite.locator('select').selectOption('vestimentaire');
        await nouvelleIndemnite.locator('input[type="number"]').fill('70');

        const envoi = page.waitForRequest((requete) => requete.method() === 'POST'
            && new URL(requete.url()).pathname === '/calculateur/calculer');
        const resultat = page.waitForResponse((reponse) => reponse.request().method() === 'POST'
            && new URL(reponse.url()).pathname === '/calculateur/calculer');
        await page.locator('#payrollForm button[type="submit"]').last().click();
        const corps = new URLSearchParams((await envoi).postData() ?? '');
        expect((await resultat).status()).toBe(200);

        const lignesHeures = lignesTransmises(corps, 'heures_sup');
        expect(lignesHeures['0']).toEqual({ type: ['semaine_diurne'], nb_heures: ['2'] });
        expect(lignesHeures['2']).toEqual({ type: ['semaine_diurne'], nb_heures: ['4'] });
        expect(Object.values(lignesHeures).map((ligne) => ligne.nb_heures).sort()).toEqual([['2'], ['4'], ['5']]);

        const lignesIndemnites = lignesTransmises(corps, 'indemnites');
        expect(lignesIndemnites['0']).toEqual({ type: ['transport'], montant: ['100'] });
        expect(lignesIndemnites['2']).toEqual({ type: ['outillage'], montant: ['60'] });
        expect(Object.values(lignesIndemnites).map((ligne) => `${ligne.type}:${ligne.montant}`).sort())
            .toEqual(['outillage:60', 'transport:100', 'vestimentaire:70']);
    });
});
