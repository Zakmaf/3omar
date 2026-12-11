// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { setLocale, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow } = require('../helpers/layout');

/**
 * Trajectoire publique des baremes IR (#349) sur la page Fiabilite, en mobile
 * 390x844, francais et arabe RTL.
 *
 * Contrat :
 * - section #trajectoire-ir nommee par son titre, une ligne par exercice
 *   declare dote d'un bareme ; 2027 calculable (bulletin complet), 2028 a
 *   2031 en bareme seul ;
 * - reforme des indemnites au 2030-01-01 affichee comme non modelisee ;
 * - zone defilante du tableau atteinte au clavier (Tab), focus visible, et
 *   defilement horizontal aux fleches si le tableau deborde (ArrowLeft en
 *   RTL), sans debordement de la page elle-meme ;
 * - audit axe de la page entiere sans violation critique ou serieuse ;
 * - aucune erreur de console ;
 * - captures deterministes de la section dans
 *   tests/browser/.output/preuves-exercice/ (artefact preuves-exercice) :
 *   trajectoire-fr-mobile-390x844.png et trajectoire-ar-rtl-mobile-390x844.png.
 *
 * Aucune valeur de bareme n'est recopiee ici : les annees attendues sont lues
 * sur /api/v1/parametres (config/payroll.php).
 */

const CAPTURE_DIR = path.join(__dirname, '..', '.output', 'preuves-exercice');

const CELLS = [
    { id: 'fr-mobile-390x844', viewport: { width: 390, height: 844 }, locale: 'fr', dir: 'ltr' },
    { id: 'ar-rtl-mobile-390x844', viewport: { width: 390, height: 844 }, locale: 'ar', dir: 'rtl' },
];

const BLOCKING_IMPACTS = ['critical', 'serious'];

function normaliser(texte) {
    return String(texte || '').replace(/\s+/g, ' ').trim();
}

for (const cell of CELLS) {
    test.describe(`Trajectoire IR - ${cell.id}`, () => {
        test.use({ viewport: cell.viewport });

        test('Fiabilite : trajectoire lisible, accessible au clavier, sans debordement', async ({ page }) => {
            const erreursConsole = [];
            page.on('console', (message) => {
                if (message.type() === 'error') erreursConsole.push(message.text());
            });
            page.on('pageerror', (erreur) => erreursConsole.push(String(erreur)));

            await setLocale(page, cell.locale);

            const reponse = await page.request.get('/api/v1/parametres');
            expect(reponse.ok(), '/api/v1/parametres repond').toBe(true);
            const parametres = await reponse.json();
            const annees = Object.keys(parametres.exercices).filter((a) => Number(a) >= 2027).sort();
            expect(annees, 'exercices 2027 a 2031 declares').toEqual(['2027', '2028', '2029', '2030', '2031']);

            await page.goto('/fiabilite#trajectoire-ir', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await expect(page.locator('html')).toHaveAttribute('dir', cell.dir);

            const section = page.locator('section#trajectoire-ir[aria-labelledby="trajectoire-ir-titre"]');
            await expect(section, 'une section trajectoire').toHaveCount(1);
            await expect(section).toBeVisible();
            const titre = page.locator('#trajectoire-ir-titre');
            const nom = normaliser(await titre.textContent());
            expect(nom, 'titre non vide').not.toBe('');

            // Lignes : 2027 complet, 2028 a 2031 bareme seul, statut adopte.
            for (const annee of annees) {
                const ligne = section.locator(`tr[data-trajectoire-annee="${annee}"]`);
                await expect(ligne, `ligne ${annee}`).toHaveCount(1);
                await expect(ligne).toHaveAttribute('data-trajectoire-portee', annee === '2027' ? 'complet' : 'bareme_seul');
                await expect(ligne.locator(`time[datetime="${annee}-01-01"]`), `date d'effet ${annee}`).toHaveCount(1);
                expect(await ligne.locator('.trajectoire-ir-tranches li').count(), `tranches ${annee}`).toBeGreaterThan(1);
            }
            await expect(section.locator('[data-trajectoire-reforme="indemnites"]'), 'reforme 2030 annoncee, non appliquee').toHaveCount(1);

            // Zone defilante : nommee, atteinte au clavier, focus visible.
            const region = section.locator('[role="region"][data-table-scroll]');
            await expect(region).toHaveCount(1);
            await expect(region).toHaveAttribute('tabindex', '0');
            await expect(region).toHaveAttribute('aria-labelledby', 'trajectoire-ir-titre');
            await expect(region, 'nom accessible lu sur le titre').toHaveAccessibleName(nom);

            await page.evaluate(() => {
                /** @type {HTMLElement} */ (document.activeElement)?.blur?.();
                window.scrollTo(0, 0);
            });
            let atteinte = false;
            for (let i = 0; i < 200 && !atteinte; i++) {
                await page.keyboard.press('Tab');
                atteinte = await region.evaluate((el) => el === document.activeElement);
            }
            expect(atteinte, 'zone atteinte au clavier par Tab').toBe(true);
            await expect(region).toBeFocused();

            const focus = await region.evaluate((el) => {
                const style = getComputedStyle(el);
                return { style: style.outlineStyle, width: parseFloat(style.outlineWidth) || 0 };
            });
            expect(focus.style, 'indicateur de focus visible').not.toBe('none');
            expect(focus.width, 'contour de focus non nul').toBeGreaterThan(0);

            const geometrie = await region.evaluate((el) => ({
                debordement: el.scrollWidth - el.clientWidth,
                depart: el.scrollLeft,
                rtl: getComputedStyle(el).direction === 'rtl',
            }));
            expect(geometrie.rtl, 'sens de la zone conforme a la langue').toBe(cell.dir === 'rtl');
            // A 390 px, le tableau (min-width 40rem) deborde de sa zone : le defilement clavier est exige.
            expect(geometrie.debordement, 'tableau plus large que la zone en mobile').toBeGreaterThan(1);
            const avance = geometrie.rtl ? 'ArrowLeft' : 'ArrowRight';
            for (let i = 0; i < 5; i++) {
                await page.keyboard.press(avance);
            }
            await expect.poll(
                () => region.evaluate((el, depart) => Math.abs(el.scrollLeft - depart), geometrie.depart),
                { message: `defilement horizontal au clavier (${avance})` },
            ).toBeGreaterThan(0);
            await region.evaluate((el, depart) => { el.scrollLeft = depart; }, geometrie.depart);

            // La page elle-meme ne deborde pas : seul le tableau defile, dans sa zone.
            const overflow = await measureHorizontalOverflow(page);
            expect(
                overflow.overflow,
                `debordement horizontal de ${overflow.overflow}px (scrollWidth ${overflow.scrollWidth} > clientWidth ${overflow.clientWidth}).`,
            ).toBeLessThanOrEqual(1);

            // La matrice au-dessus de la trajectoire defile aussi sur mobile.
            const matrice = page.locator('[role="region"][aria-labelledby="trust-matrix-title"]');
            await expect(matrice).toHaveAttribute('tabindex', '0');
            await expect(matrice).toHaveAccessibleName(normaliser(await page.locator('#trust-matrix-title').textContent()));

            // Comme pour la page de gain, auditer la vraie URL dans le même
            // contexte, sans mêler le préchargement CSSOM d'axe aux erreurs
            // de la page fonctionnelle. Aucune règle axe ni CSP modifiée.
            const audit = await page.context().newPage();
            try {
                await audit.goto(page.url(), { waitUntil: 'domcontentloaded' });
                expect(audit.url()).toBe(page.url());
                await expect(audit.locator('#trajectoire-ir')).toBeVisible();
                await stabilize(audit);
                const results = await new AxeBuilder({ page: audit })
                    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
                    .analyze();
                const blocking = results.violations
                    .filter((v) => BLOCKING_IMPACTS.includes(v.impact))
                    .map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.slice(0, 5).map((n) => n.target.join(' ')) }));
                expect(blocking, `violations bloquantes\n${JSON.stringify(blocking, null, 2)}`).toEqual([]);
            } finally {
                await audit.close();
            }

            await page.evaluate(() => /** @type {HTMLElement} */ (document.activeElement)?.blur?.());
            await section.scrollIntoViewIfNeeded();
            await section.screenshot({ path: path.join(CAPTURE_DIR, `trajectoire-${cell.id}.png`) });

            expect(erreursConsole, 'aucune erreur de console').toEqual([]);
        });
    });
}
