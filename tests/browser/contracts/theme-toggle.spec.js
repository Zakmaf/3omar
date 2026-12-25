// @ts-check
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

/**
 * Bouton de mode sombre de l'en-tete (issue #325).
 *
 * Le bouton garde son nom accessible traduit, son icone reste decorative et son
 * etat presse (aria-pressed et etat calcule) reflete data-bs-theme de la racine.
 * Chaque scenario fixe sa preference systeme dans un contexte neuf.
 */

const NOM_THEME_FR = 'Basculer le mode sombre';
const NOM_THEME_AR = 'تبديل الوضع الداكن';
const NOM_MENU_AR = 'إظهار القائمة';

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} nom
 * @param {{ pressed?: boolean }} [options]
 */
function boutonTheme(page, nom, options = {}) {
    return page.locator('nav.navbar').getByRole('button', { name: nom, exact: true, ...options });
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} langue
 * @param {string} dir
 */
async function ouvrirFiabilite(page, langue, dir) {
    await setLocale(page, langue);
    await page.goto('/fiabilite', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('html')).toHaveAttribute('dir', dir);
    await stabilize(page);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {'light' | 'dark'} schema
 */
async function verifierPreference(page, schema) {
    const sombre = await page.evaluate(() => window.matchMedia('(prefers-color-scheme: dark)').matches);
    expect(sombre, `preference systeme ${schema}`).toBe(schema === 'dark');
}

/**
 * Synchronise la racine et le bouton, puis lit directement son etat accessible.
 * @param {import('@playwright/test').Page} page
 * @param {string} nom
 * @param {'light' | 'dark'} theme
 * @param {string} etape
 */
async function verifierEtat(page, nom, theme, etape) {
    await expect(page.locator('html'), `${etape} : racine ${theme}`).toHaveAttribute('data-bs-theme', theme);
    const bouton = boutonTheme(page, nom);
    await expect(bouton, `${etape} : bouton visible au nom traduit`).toBeVisible();
    await expect(bouton, `${etape} : bouton #themeToggle`).toHaveId('themeToggle');

    const presse = theme === 'dark';
    const etat = await bouton.evaluate((el) => ({
        ariaPressed: el.getAttribute('aria-pressed'),
        icones: Array.from(el.querySelectorAll('i')).map((i) => i.getAttribute('aria-hidden')),
    }));
    expect.soft(etat.icones, `${etape} : icone decorative masquee`).toEqual(['true']);
    expect.soft(etat.ariaPressed, `${etape} : aria-pressed`).toBe(String(presse));
    expect.soft(await boutonTheme(page, nom, { pressed: presse }).count(), `${etape} : etat presse calcule ${presse}`).toBe(1);
}

/**
 * @param {import('@playwright/test').Page} page
 * @param {string} nom
 * @param {'Enter' | 'Space'} touche
 */
async function activerAuClavier(page, nom, touche) {
    const bouton = boutonTheme(page, nom);
    await bouton.focus();
    await expect(bouton).toBeFocused();
    await page.keyboard.press(touche);
}

/**
 * Emule une preference systeme et attend l'evenement change de matchMedia, plus
 * une image : les ecouteurs de la page enregistres avant ont alors ete appeles.
 * @param {import('@playwright/test').Page} page
 * @param {'light' | 'dark'} schema
 */
async function changerPreference(page, schema) {
    const attente = await page.evaluateHandle(() => {
        const mql = window.matchMedia('(prefers-color-scheme: dark)');
        const recu = new Promise((resolve) => {
            mql.addEventListener('change', () => requestAnimationFrame(() => resolve(mql.matches)), { once: true });
        });
        return { mql, recu };
    });
    await page.emulateMedia({ colorScheme: schema });
    expect(await attente.evaluate((a) => a.recu), `evenement change vers ${schema}`).toBe(schema === 'dark');
    await attente.dispose();
}

test.describe('Bouton de mode sombre - francais bureau 1440x900', () => {
    test.use({ viewport: { width: 1440, height: 900 }, colorScheme: 'light' });

    test('Entree puis Espace basculent l\'etat presse, le choix sombre survit au rechargement', async ({ page }) => {
        await ouvrirFiabilite(page, 'fr', 'ltr');
        await verifierPreference(page, 'light');
        await verifierEtat(page, NOM_THEME_FR, 'light', 'chargement systeme clair');

        await activerAuClavier(page, NOM_THEME_FR, 'Enter');
        await verifierEtat(page, NOM_THEME_FR, 'dark', 'apres Entree');

        await activerAuClavier(page, NOM_THEME_FR, 'Space');
        await verifierEtat(page, NOM_THEME_FR, 'light', 'apres Espace');

        await activerAuClavier(page, NOM_THEME_FR, 'Enter');
        await verifierEtat(page, NOM_THEME_FR, 'dark', 'choix sombre');

        await page.reload({ waitUntil: 'domcontentloaded' });
        await stabilize(page);
        await verifierPreference(page, 'light');
        await verifierEtat(page, NOM_THEME_FR, 'dark', 'rechargement avec choix sombre');
    });
});

test.describe('Bouton de mode sombre - arabe rtl mobile 390x844', () => {
    test.use({ viewport: { width: 390, height: 844 }, colorScheme: 'dark' });

    test('la preference systeme est suivie sans choix, puis le choix explicite l\'emporte', async ({ page }) => {
        await ouvrirFiabilite(page, 'ar', 'rtl');
        await verifierPreference(page, 'dark');

        const menu = page.locator('nav.navbar').getByRole('button', { name: NOM_MENU_AR, exact: true });
        await menu.click();
        await expect(menu).toHaveAttribute('aria-expanded', 'true');
        await expect(page.locator('#nav')).toHaveClass(/(^|\s)show(\s|$)/);
        await verifierEtat(page, NOM_THEME_AR, 'dark', 'chargement systeme sombre');

        await changerPreference(page, 'light');
        await verifierEtat(page, NOM_THEME_AR, 'light', 'systeme clair sans choix');

        await boutonTheme(page, NOM_THEME_AR).click();
        await verifierEtat(page, NOM_THEME_AR, 'dark', 'choix sombre explicite');

        await changerPreference(page, 'dark');
        await changerPreference(page, 'light');
        await verifierEtat(page, NOM_THEME_AR, 'dark', 'systeme clair, choix sombre conserve');
    });
});

test('le thème suit le système et le bouton quand le navigateur refuse le stockage', async ({ browser }) => {
    const contexte = await browser.newContext({ colorScheme: 'dark' });
    const page = await contexte.newPage();
    const erreurs = [];
    page.on('pageerror', erreur => erreurs.push(erreur.message));
    await page.addInitScript(() => {
        Object.defineProperty(window, 'localStorage', { get() { throw new DOMException('refus', 'SecurityError'); } });
    });

    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'dark');
    await page.locator('#themeToggle').click();
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');

    // Le choix du visiteur prime encore sur un changement de préférence système.
    await page.emulateMedia({ colorScheme: 'light' });
    await page.emulateMedia({ colorScheme: 'dark' });
    await expect(page.locator('html')).toHaveAttribute('data-bs-theme', 'light');
    expect(erreurs).toEqual([]);
    await contexte.close();
});
