// @ts-check
const { test, expect } = require('@playwright/test');
const { AxeBuilder } = require('@axe-core/playwright');
const { openResultPage, setLocale, stabilize } = require('../helpers/simulation');

/**
 * Lecture des tableaux en thème sombre et impression depuis ce thème (#456).
 */
const LIGNES_TEINTEES = '.table-light, .table-danger, .table-warning';

test.describe('Thème sombre', () => {
    test.use({ colorScheme: 'dark', viewport: { width: 1280, height: 900 } });

    for (const { page: nom, ouvrir } of [
        {
            page: 'résultat',
            ouvrir: (/** @type {import('@playwright/test').Page} */ page) => openResultPage(page, { locale: 'fr', fields: { nb_enfants: 2 } }),
        },
        {
            page: 'documentation',
            ouvrir: async (/** @type {import('@playwright/test').Page} */ page) => {
                await setLocale(page, 'fr');
                await page.goto('/documentation', { waitUntil: 'domcontentloaded' });
                await stabilize(page);
            },
        },
    ]) {
        test(`${nom} : les lignes teintées des tableaux restent lisibles`, async ({ page }) => {
            await ouvrir(page);
            await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
            expect(await page.locator(LIGNES_TEINTEES).count()).toBeGreaterThan(2);

            const { violations, passes } = await new AxeBuilder({ page })
                .include(LIGNES_TEINTEES)
                .withRules(['color-contrast'])
                .analyze();
            const fautes = violations.flatMap((regle) => regle.nodes.map((noeud) => `${noeud.target} : ${noeud.any[0]?.message}`));

            expect(fautes, 'contraste AA des lignes teintées').toEqual([]);
            expect(passes.flatMap((regle) => regle.nodes).length, 'éléments réellement mesurés').toBeGreaterThan(5);
        });
    }

    test('imprimer passe en thème clair, puis rend le thème sombre', async ({ page }) => {
        await openResultPage(page, { locale: 'fr' });
        // Enregistré après l'écouteur du site : il voit la page telle qu'elle s'imprime.
        await page.evaluate(() => window.addEventListener('beforeprint', () => {
            const net = document.querySelector('.row-net td, .row-net th');
            document.body.dataset.impression = JSON.stringify({
                theme: document.documentElement.getAttribute('data-bs-theme'),
                encre: net && getComputedStyle(net).color,
            });
        }));

        await page.pdf({ format: 'A4' });

        const impression = JSON.parse(await page.evaluate(() => document.body.dataset.impression ?? '{}'));
        expect(impression.theme).toBe('light');
        const luminosite = Math.max(...(impression.encre.match(/\d+/g) ?? ['255']).slice(0, 3).map(Number));
        expect(luminosite, `encre du net à payer : ${impression.encre}`).toBeLessThan(110);
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
        expect(await page.evaluate(() => localStorage.getItem('theme')), 'préférence non modifiée').toBeNull();
    });
});
