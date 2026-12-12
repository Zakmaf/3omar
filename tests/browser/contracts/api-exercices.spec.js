// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

// La documentation renvoie aux champs de chaque exercice sans présumer du statut du texte (#351).
test.use({ viewport: { width: 390, height: 844 } });

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`API : statut et portée des exercices en mobile (${locale})`, async ({ page }) => {
        await setLocale(page, locale);
        await page.goto('/api-documentation#parametres', { waitUntil: 'domcontentloaded' });
        await stabilize(page);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);

        const carte = page.locator('#parametres');
        const description = carte.locator('p').first();
        const reponse = await page.request.get('/api/v1/parametres');
        expect(reponse.ok()).toBe(true);
        const { exercices } = await reponse.json();
        expect(Object.keys(exercices).length).toBeGreaterThan(0);
        for (const champ of ['statut', 'portee']) {
            await expect(description).toContainText(new RegExp(`\\b${champ}\\b`));
            for (const profil of Object.values(exercices)) {
                expect(profil).toHaveProperty(champ);
            }
        }
        // En arabe, le texte reste RTL mais la barre oblique précède toujours le chemin.
        await expect(description).toHaveCSS('direction', locale === 'ar' ? 'rtl' : 'ltr');
        const chemins = page.locator('.card-header code');
        await expect(chemins).toHaveCount(4);
        const code = page.locator('.card-header code, pre, textarea');
        expect(await code.evaluateAll(elements => elements.every(el => getComputedStyle(el).direction === 'ltr'))).toBe(true);
        const commande = carte.locator('#curl-parametres');
        await expect(commande).toHaveText(/^curl .*\/api\/v1\/parametres$/);
        for (const bloc of [description, commande]) {
            expect(await bloc.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        }
        await carte.screenshot({ path: path.join(__dirname, '..', '.output', 'preuves-exercice', `api-parametres-${locale}.png`) });
    });
}
