// @ts-check
const path = require('node:path');
const { test, expect } = require('@playwright/test');
const { setLocale, stabilize } = require('../helpers/simulation');

const LIBELLES = {
    fr: ['Afficher la navigation', 'Navigation principale', 'Langue'],
    en: ['Toggle navigation', 'Main navigation', 'Language'],
    ar: ['إظهار القائمة', 'التنقل الرئيسي', 'اللغة'],
    es: ['Mostrar la navegación', 'Navegación principal', 'Idioma'],
};
const LIENS = {
    fr: 'FR Français',
    en: 'EN English',
    ar: 'AR العربية',
    es: 'ES Español',
};

test.use({ viewport: { width: 390, height: 844 } });

for (const [locale, [bouton, navigation, langue]] of Object.entries(LIBELLES)) {
    test(`l’en-tête nomme le repère et le groupe des langues en ${locale}`, async ({ page }) => {
        await setLocale(page, locale);
        await stabilize(page);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');

        const entete = page.locator('nav.navbar');
        const menu = entete.getByRole('button', { name: bouton, exact: true });
        const switcher = entete.locator('.language-switcher');
        await expect(menu).toHaveAttribute('aria-expanded', 'false');
        await expect(switcher).toBeHidden();
        await menu.press('Enter');
        await expect(menu).toHaveAttribute('aria-expanded', 'true');
        await expect(switcher).toBeVisible();

        await expect(switcher.getByRole('link')).toHaveText(Object.values(LIENS));
        for (const [code, nom] of Object.entries(LIENS)) {
            const lien = switcher.getByRole('link', { name: nom, exact: true });
            await expect(lien).toHaveAttribute('lang', code);
            await expect(lien).toHaveAttribute('hreflang', code);
            await expect(lien).toHaveAttribute('href', new RegExp(`/lang/${code}(?:\\?|$)`));
            if (code === locale) {
                await expect(lien).toHaveAttribute('aria-current', 'true');
            } else {
                await expect(lien).not.toHaveAttribute('aria-current', /.+/);
            }
        }

        await entete.screenshot({ path: path.join(__dirname, '..', '.output', 'preuves-navigation', `${locale}-mobile.png`) });
        await expect.soft(page.getByRole('navigation', { name: navigation, exact: true })).toHaveCount(1, { timeout: 1500 });
        await expect.soft(entete.getByRole('group', { name: langue, exact: true }).getByRole('link')).toHaveCount(4, { timeout: 1500 });
        await expect.soft(entete.getByRole('list', { name: 'Navigation principale', exact: true })).toHaveCount(0, { timeout: 1500 });
    });
}
