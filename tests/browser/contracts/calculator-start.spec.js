// @ts-check
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { setLocale, stabilize } = require('../helpers/simulation');

test.use({ viewport: { width: 390, height: 844 } });

for (const locale of ['fr', 'en', 'ar', 'es']) {
    test(`Saisie en ${locale} : montant visible sans défiler et envoi au clavier`, async ({ page }) => {
        await setLocale(page, locale);
        await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
        await stabilize(page);
        const gross = page.locator('#salaire_base');
        const net = page.locator('#net_cible');
        await expect(gross).toBeInViewport({ ratio: 1 });
        await page.locator('label[for="modeNetToGross"]').click();
        await expect(net).toBeInViewport({ ratio: 1 });
        await expect(gross).toBeHidden();
        const reverse = locale === 'ar' || locale === 'es';
        if (!reverse) await page.locator('label[for="modeGrossToNet"]').click();
        const amount = reverse ? net : gross;
        expect(await page.evaluate(() => [window.scrollY, document.documentElement.scrollWidth])).toEqual([0, 390]);
        // Un bouton flottant peut recouvrir un champ pourtant présent dans la fenêtre.
        expect(await amount.evaluate(input => {
            const box = input.getBoundingClientRect();
            return document.elementFromPoint(box.x + box.width / 2, box.bottom - 2) === input;
        })).toBe(true);
        await amount.fill(reverse ? '9000' : '10000');
        await page.keyboard.press('Tab');
        await expect(page.locator('[data-trajectoire-lien]')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.locator('#categorieFraisPro > summary')).toBeFocused();
        // La situation familiale fait partie de l'essentiel : elle précède l'envoi (#212).
        await page.keyboard.press('Tab');
        await expect(page.locator('#step-charges-famille > summary')).toBeFocused();
        for (const champ of ['#nb_enfants', '#conjointCharge', '.quick-submit-panel button[type="submit"]']) {
            await page.keyboard.press('Tab');
            await expect(page.locator(champ)).toBeFocused();
        }
        await page.keyboard.press('Enter');
        const summary = page.locator('[data-result-section="synthese"]');
        await expect(summary.locator('.result-kpi-value .num')).toHaveCount(3);
        const compare = page.locator('[data-compare-pay]');
        await expect(compare).toHaveAttribute('href', /\/calculateur\?s=.+&a=.+/);
        if (reverse) {
            await expect(summary.locator('[data-result-block="net-to-gross"] dd .num').first()).toHaveText('9 000,00');
        } else {
            await expect(summary.locator('.result-kpi-value .num').first()).toHaveText('10 000,00');
        }
    });
}

test('Le clavier ouvre les six exemples et le formulaire annonce le profil choisi', async ({ page }) => {
    await page.goto('/calculateur');
    const profiles = page.locator('.profile-card');
    await expect(profiles).toHaveCount(6);
    await expect(profiles.first()).toBeHidden();
    const toggle = page.locator('.calculator-help summary').first();
    await toggle.press('Enter');
    await expect(profiles.last()).toBeVisible();
    await page.locator('.profile-card[href$="?profil=cadre"]').press('Enter');
    await expect(page.getByRole('status')).toContainText(/cadre/i);
    await toggle.press('Enter');
    await expect(page.locator('.profile-card[aria-current="true"]')).toHaveAttribute('href', /\?profil=cadre$/);
});

test('Contraste et noms des étapes du calculateur mobile en clair et en sombre', async ({ page }) => {
    for (const scheme of /** @type {const} */ (['light', 'dark'])) {
        await page.emulateMedia({ colorScheme: scheme });
        await page.goto('/calculateur');
        await stabilize(page);
        await expect(page.locator('html')).toHaveAttribute('data-bs-theme', scheme);
        if (scheme === 'dark') {
            for (const toggle of await page.locator('.calculator-help summary').all()) await toggle.press('Enter');
        }
        const report = await new AxeBuilder({ page })
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
            .analyze();
        const issues = report.violations.filter(v => ['critical', 'serious'].includes(v.impact));
        expect(issues.map(v => [v.id, v.nodes.map(n => n.target)]), scheme).toEqual([]);
    }
});
