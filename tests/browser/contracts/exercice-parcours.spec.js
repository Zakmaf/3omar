// @ts-check
const path = require('path');
const zlib = require('zlib');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { setLocale, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow } = require('../helpers/layout');

/**
 * Parcours de l'exercice fiscal dans l'application reelle (issues #281, #282,
 * puis bascule #349 / #351).
 *
 * Depuis #349, toute nouvelle simulation est calculee en 2027 (statut
 * `adopte`, distinct de `en_vigueur` et de `projet`) : le formulaire ne
 * propose plus aucune liste d'annees, il porte un champ cache fixe et affiche
 * l'annee. 2026 reste une archive, atteinte seulement par un lien deja emis :
 * lien sans exercice (anterieur a #281, epingle sur 2026) ou lien 2026
 * explicite. 2028 a 2031 ne sont pas calculables (bareme seul, trajectoire).
 *
 * Chaque cellule execute quatre parcours reels :
 * - nouvelle simulation : formulaire neuf en 2027, bulletin au taux unique des
 *   frais professionnels 2027 (valeurs lues sur /api/v1/parametres), lien de
 *   partage puis reprise en 2027 ;
 * - archive 2026 : lien herite sans exercice, bandeau d'archive et lien de
 *   retour vers une nouvelle simulation 2027, bulletin 2026 avec son seuil,
 *   comparaison du lien herite avec 2026 explicite (aucun ecart), puis
 *   comparaison 2026 / 2027 (seule l'entree exercice differe) ;
 * - erreurs : une erreur de validation conserve l'annee archivee, une annee
 *   non calculable (2028) est refusee et la prochaine soumission est annoncee
 *   en 2027 ;
 * - page Fiabilite : un bloc de provenance par exercice declare, 2026 en
 *   vigueur, les autres adoptes et dates, note des frais professionnels 2027,
 *   limite retraite (#350) explicite, carte confidentialite (#300).
 *
 * La trajectoire publique des baremes est couverte par trajectoire-ir.spec.js.
 * Les cas limites restent couverts par PHPUnit (Exercice2027DefautWebTest,
 * ExerciceParcoursTest, FraisPro2027AffichageTest). Les libelles traduits ne
 * sont pas recopies ici : le contrat porte sur les marqueurs data-*, l'etat
 * des champs, les valeurs lues sur la route publique des parametres et la
 * geometrie.
 *
 * Lien herite : le payload sans exercice est derive d'un vrai lien de partage
 * (meme format que SimulationCodec : JSON {v, i}, deflate brut, base64url),
 * dont seule la cle `exercice` est retiree. Aucune saisie n'est fabriquee.
 *
 * Limitation de debit : le serveur de test tourne avec CACHE_STORE=array
 * (.github/workflows/ci.yml, docs/DEVELOPPEMENT.md), qui ne conserve pas
 * l'etat du limiteur d'une requete a l'autre. Ce contrat ne verifie donc pas
 * throttle:calculer.
 *
 * Les cellules marquees `capture` produisent des captures deterministes
 * relues comme preuves, dans tests/browser/.output/preuves-exercice/ (publiees
 * par la CI dans l'artefact preuves-exercice).
 */

const CAPTURE_DIR = path.join(__dirname, '..', '.output', 'preuves-exercice');

/** Le zoom 200 % est reproduit par le viewport CSS equivalent (voir helpers/matrix.js). */
const CELLS = [
    { id: 'fr-desktop-1440x900', viewport: { width: 1440, height: 900 }, locale: 'fr', capture: true, print: true },
    { id: 'en-laptop-1280x800', viewport: { width: 1280, height: 800 }, locale: 'en' },
    { id: 'es-laptop-1280x800', viewport: { width: 1280, height: 800 }, locale: 'es' },
    // Seule la carte confidentialite de Fiabilite est capturee en FR mobile (#300).
    { id: 'fr-mobile-390x844', viewport: { width: 390, height: 844 }, locale: 'fr', captureConfidentialite: true },
    { id: 'fr-zoom200-720x450', viewport: { width: 720, height: 450 }, locale: 'fr' },
    { id: 'ar-rtl-mobile-390x844', viewport: { width: 390, height: 844 }, locale: 'ar', capture: true },
    { id: 'ar-rtl-desktop-1440x900', viewport: { width: 1440, height: 900 }, locale: 'ar' },
];

/** Exercice des nouvelles simulations (#349), statut adopte. */
const EXERCICE_NOUVEAU = '2027';

/** Archive : liens deja emis, sans exercice ou en 2026 explicite. */
const EXERCICE_ARCHIVE = '2026';

/** Exercice declare mais non calculable (bareme seul). */
const EXERCICE_REFUSE = '2028';

/** Montant au format des vues (number_format(..., ',', ' ')) : 2 916,67. */
function formatMontant(montant, decimales) {
    const [entier, fraction] = Number(montant).toFixed(decimales).split('.');
    const groupe = entier.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return fraction ? `${groupe},${fraction}` : groupe;
}

/** Taux au format des vues : 0.45 donne 45, 0.355 donne 35,5. */
function formatTaux(taux) {
    return formatMontant(Number(taux) * 100, 2).replace(/,?0+$/, '');
}

/** Espaces normalises (y compris insecables) pour comparer des textes rendus. */
function normaliser(texte) {
    return String(texte || '').replace(/\s+/g, ' ').trim();
}

/** Saisie portee par un payload de partage (format de SimulationCodec). */
function lireSaisie(payload) {
    const json = JSON.parse(zlib.inflateRawSync(Buffer.from(String(payload), 'base64url')).toString('utf8'));
    expect(json.v, 'version du format de partage').toBe(1);
    return json;
}

/**
 * Lien herite, anterieur a #281 : le meme payload sans la cle exercice. Le
 * controleur doit l'epingler sur l'archive 2026, jamais sur 2027.
 */
function sansExercice(payload) {
    const json = lireSaisie(payload);
    delete json.i.exercice;
    return zlib.deflateRawSync(Buffer.from(JSON.stringify(json), 'utf8'), { level: 9 })
        .toString('base64url')
        .replace(/=+$/, '');
}

/**
 * Valeurs attendues lues sur la route publique /api/v1/parametres, source
 * unique cote application (config/payroll.php) : aucun taux n'est recopie ici.
 */
async function parametres(page) {
    const reponse = await page.request.get('/api/v1/parametres');
    expect(reponse.ok(), '/api/v1/parametres repond').toBe(true);
    const p = await reponse.json();

    expect(String(p.exercice_nouvelles_simulations), 'exercice des nouvelles simulations').toBe(EXERCICE_NOUVEAU);

    const fraisPro = p.exercices[EXERCICE_NOUVEAU].frais_pro;
    expect(fraisPro, 'profil 2027 a taux unique complet').toEqual(expect.objectContaining({
        taux: expect.any(Number),
        plafond_annuel: expect.any(Number),
        reference: expect.any(String),
    }));

    const plafondMensuel = Math.round((fraisPro.plafond_annuel / p.ir.nb_mois) * 100) / 100;

    return {
        declares: Object.keys(p.exercices).sort(),
        taux: formatTaux(fraisPro.taux),
        plafondMensuel: formatMontant(plafondMensuel, 2),
        plafondAnnuel: formatMontant(fraisPro.plafond_annuel, 0),
        reference: fraisPro.reference,
        // Seuil mensuel 2026 (cle historique) : ne doit jamais apparaitre dans le detail 2027.
        seuil2026: formatMontant(p.frais_pro.seuil_mensuel, 0),
    };
}

/**
 * Ligne des frais professionnels du bulletin : premiere ligne de la section
 * impot (libelle et detail, assiette, taux, montant deduit).
 */
async function ligneFraisPro(page) {
    const ligne = page.locator('tr.row-impot').first();
    await expect(ligne).toBeVisible();
    const cellules = ligne.locator('td');

    return {
        ligne,
        detail: normaliser(await ligne.locator('td').first().locator('small').textContent()),
        taux: normaliser(await cellules.nth(2).textContent()),
        montant: normaliser(await cellules.nth(3).textContent()),
    };
}

/** Le bulletin 2027 applique le taux unique, plafonne, sans le seuil 2026. */
async function assertFraisPro2027(page, attendu, where) {
    const fp = await ligneFraisPro(page);
    expect(fp.taux, `${where} : taux unique 2027`).toBe(`${attendu.taux}%`);
    expect(fp.montant, `${where} : montant plafonne`).toContain(attendu.plafondMensuel);
    expect(fp.detail, `${where} : detail cite le taux`).toContain(`${attendu.taux}%`);
    expect(fp.detail, `${where} : aucun seuil de salaire 2026 dans le detail`).not.toContain(attendu.seuil2026);
    return fp;
}

/** Categories de frais professionnels saisissables (champ type_frais_pro). */
const CATEGORIES = ['commun', 'journaliste', 'artiste'];

/**
 * Un libelle de categorie ne porte aucun taux (#282, LE-1) : ni chiffre, quel
 * que soit le systeme de chiffres, ni signe de pourcentage.
 */
const MOTIF_TAUX = /[\p{Nd}%\u{066A}\u{FE6A}\u{FF05}]/u;

async function libellesCategories(page, where) {
    const select = page.locator('select[name="type_frais_pro"]');
    await expect(select, `${where} : champ categorie professionnelle`).toHaveCount(1);

    const options = await select.evaluate((el) => Array.from(/** @type {HTMLSelectElement} */ (el).options)
        .map((o) => ({ value: o.value, label: o.textContent || '' })));
    expect(options.map((o) => o.value), `${where} : une option par categorie`).toEqual(CATEGORIES);

    const libelles = {};
    for (const option of options) {
        const libelle = normaliser(option.label);
        expect(libelle, `${where} : libelle ${option.value} non vide`).not.toBe('');
        expect(libelle, `${where} : libelle ${option.value} sans taux`).not.toMatch(MOTIF_TAUX);
        libelles[option.value] = libelle;
    }

    return libelles;
}

/**
 * Zone defilante d'un tableau (WCAG 2.1.1) : region nommee par le titre visible
 * de sa section, atteinte par de vraies frappes Tab, indicateur de focus
 * visible, puis, si le tableau deborde, defilement horizontal observable aux
 * fleches. Le sens de scrollLeft n'est pas suppose (negatif en RTL) : seul
 * l'ecart absolu compte, avec la fleche qui avance dans le sens de lecture.
 * La position initiale est restauree pour garder des captures deterministes.
 */
async function assertRegionDefilableAuClavier(page, region, titreId, where) {
    await expect(region, `${where} : une zone defilante`).toHaveCount(1);
    await expect(region).toHaveAttribute('role', 'region');
    await expect(region).toHaveAttribute('tabindex', '0');
    await expect(region).toHaveAttribute('aria-labelledby', titreId);

    const titre = page.locator(`#${titreId}`);
    await expect(titre, `${where} : titre de la zone`).toHaveCount(1);
    const nom = normaliser(await titre.textContent());
    expect(nom, `${where} : titre non vide`).not.toBe('');
    await expect(region, `${where} : nom accessible lu sur le titre`).toHaveAccessibleName(nom);

    let atteinte = false;
    for (let i = 0; i < 120 && !atteinte; i++) {
        await page.keyboard.press('Tab');
        atteinte = await region.evaluate((el) => el === document.activeElement);
    }
    expect(atteinte, `${where} : zone atteinte au clavier par Tab`).toBe(true);
    await expect(region).toBeFocused();

    const focus = await region.evaluate((el) => {
        const style = getComputedStyle(el);
        return { style: style.outlineStyle, width: parseFloat(style.outlineWidth) || 0 };
    });
    expect(focus.style, `${where} : indicateur de focus visible`).not.toBe('none');
    expect(focus.width, `${where} : contour de focus non nul`).toBeGreaterThan(0);

    const geometrie = await region.evaluate((el) => ({
        debordement: el.scrollWidth - el.clientWidth,
        depart: el.scrollLeft,
        rtl: getComputedStyle(el).direction === 'rtl',
    }));
    if (geometrie.debordement <= 1) {
        return { defile: false };
    }

    const avance = geometrie.rtl ? 'ArrowLeft' : 'ArrowRight';
    for (let i = 0; i < 5; i++) {
        await page.keyboard.press(avance);
    }
    await expect.poll(
        () => region.evaluate((el, depart) => Math.abs(el.scrollLeft - depart), geometrie.depart),
        { message: `${where} : defilement horizontal au clavier (${avance})` },
    ).toBeGreaterThan(0);

    await region.evaluate((el, depart) => { el.scrollLeft = depart; }, geometrie.depart);
    return { defile: true };
}

const BLOCKING_IMPACTS = ['critical', 'serious'];

/** Relatif a l'application : le lien partage peut porter l'URL absolue de APP_URL. */
function relatif(url) {
    const u = new URL(url, 'http://localhost');
    return `${u.pathname}${u.search}`;
}

/** Payload `s` du lien de partage de la page resultat courante. */
async function payloadPartage(page) {
    const s = new URL(await page.locator('#shareUrl').inputValue(), 'http://localhost').searchParams.get('s');
    expect(s, 'payload de partage present').toBeTruthy();
    return String(s);
}

async function capture(page, cell, step) {
    if (!cell.capture) return;
    await page.screenshot({ path: path.join(CAPTURE_DIR, `${cell.id}-${step}.png`), fullPage: true });
}

async function assertNoOverflow(page, where) {
    const overflow = await measureHorizontalOverflow(page);
    expect(
        overflow.overflow,
        `${where} : debordement horizontal de ${overflow.overflow}px `
        + `(scrollWidth ${overflow.scrollWidth} > clientWidth ${overflow.clientWidth}).`,
    ).toBeLessThanOrEqual(1);
}

async function assertAxeClean(page, selector, where) {
    const results = await new AxeBuilder({ page })
        .include(selector)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();

    const blocking = results.violations
        .filter((violation) => BLOCKING_IMPACTS.includes(violation.impact))
        .map((violation) => ({ id: violation.id, impact: violation.impact, nodes: violation.nodes.slice(0, 5).map((n) => n.target.join(' ')) }));

    expect(blocking, `${where} : violations bloquantes\n${JSON.stringify(blocking, null, 2)}`).toEqual([]);
}

/**
 * Etat de l'exercice porte par le formulaire (#349) : aucune liste d'annees,
 * un champ cache fixe et un groupe qui annonce l'annee, son statut et son
 * caractere d'archive.
 */
async function lireExerciceFormulaire(page) {
    await expect(page.locator('select[name="exercice"]'), 'aucune liste d\'annees').toHaveCount(0);
    const champ = page.locator('input[type="hidden"][name="exercice"]');
    await expect(champ, 'un seul champ exercice, cache').toHaveCount(1);
    const groupe = page.locator('#exerciceGroup');
    await expect(groupe).toBeVisible();
    await expect(page.locator('#exerciceResume'), 'annee affichee').toBeVisible();

    return {
        valeur: await champ.inputValue(),
        affiche: await groupe.getAttribute('data-exercice-formulaire'),
        statut: await groupe.getAttribute('data-exercice-statut'),
        archive: (await groupe.getAttribute('data-exercice-archive')) === '1',
        bandeau: await page.locator('[data-exercice-archive-banner]').count(),
        refus: await page.locator('#exerciceUnsupported').count(),
    };
}

/** Bloc de provenance unique d'un exercice, visible, dans une zone donnee. */
async function assertProvenance(scope, exercice, statut, where) {
    const bloc = scope.locator(`[data-fiscal-year="${exercice}"]`);
    await expect(bloc, `${where} : un bloc de provenance ${exercice}`).toHaveCount(1);
    await expect(bloc).toBeVisible();
    await expect(bloc).toHaveAttribute('data-fiscal-status', statut);

    // Un texte adopte date son adoption et sa date d'effet ; le profil en vigueur n'a ni l'une ni l'autre.
    const dates = bloc.locator('time[datetime]');
    if (statut === 'en_vigueur') {
        await expect(dates, `${where} : aucune date de texte pour ${exercice}`).toHaveCount(0);
    } else {
        expect(await dates.count(), `${where} : date du texte source ${exercice}`).toBeGreaterThan(0);
        await expect(bloc.locator('[data-fiscal-effective-date]'), `${where} : date d'effet distincte du statut`)
            .toHaveAttribute('data-fiscal-effective-date', `${exercice}-01-01`);
    }

    return bloc;
}

async function soumettreFormulaire(page) {
    await Promise.all([
        page.waitForURL('**/calculateur/calculer'),
        page.locator('#payrollForm .quick-submit-panel button[type="submit"]').click(),
    ]);
    await page.locator('h1').first().waitFor({ state: 'visible' });
    await stabilize(page);
}

/**
 * Vrai POST /calculateur/calculer depuis le formulaire courant (jeton CSRF
 * inclus), sans la validation HTML du navigateur : seule la reponse du
 * serveur est observee. Le referent reste /calculateur.
 */
async function posterDepuisFormulaire(page, fields) {
    const token = await page.locator('input[name="_token"]').first().inputValue();
    await Promise.all([
        page.waitForEvent('load'),
        page.evaluate(({ token, fields }) => {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '/calculateur/calculer';
            form.noValidate = true;
            const append = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = String(value);
                form.appendChild(input);
            };
            append('_token', token);
            for (const [name, value] of Object.entries(fields)) {
                append(name, value);
            }
            document.body.appendChild(form);
            form.submit();
        }, { token, fields }),
    ]);
    await stabilize(page);
}

for (const cell of CELLS) {
    test.describe(`Exercice fiscal - ${cell.id}`, () => {
        test.use({ viewport: cell.viewport });

        if (cell.capture) {
            test('retraite sur paie : retenue et lien de reprise', async ({ page }) => {
                await setLocale(page, cell.locale);
                await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
                await stabilize(page);
                await page.locator('#salaire_base').fill('20000');
                await page.locator('#step-cimr > summary').click();
                await expect(page.locator('#rc_mode')).toHaveValue('paie');
                await page.locator('#retraite_complementaire_mensuel').fill('1000');
                await assertNoOverflow(page, 'mode de paiement');
                await page.locator('#step-cimr').screenshot({ path: path.join(CAPTURE_DIR, cell.id + '-retraite.png') });
                await soumettreFormulaire(page);
                const ligne = page.locator('[data-rc-prelevee]');
                await expect(ligne).toContainText('1 000,00');
                await assertNoOverflow(page, 'retenue sur la paie');
                await ligne.screenshot({ path: path.join(CAPTURE_DIR, cell.id + '-retenue.png') });
                await page.goto('/calculateur?s=' + await payloadPartage(page));
                await expect(page.locator('#rc_mode')).toHaveValue('paie');
            });
        }

        test('nouvelle simulation : 2027 fixe, bulletin, partage et reprise', async ({ page }) => {
            await setLocale(page, cell.locale);
            const attendu = await parametres(page);

            // 1. Formulaire neuf : annee 2027 fixe, adoptee, aucune archive.
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            const champ = await lireExerciceFormulaire(page);
            expect(champ.valeur, 'nouvelle simulation en 2027').toBe(EXERCICE_NOUVEAU);
            expect(champ.affiche).toBe(EXERCICE_NOUVEAU);
            expect(champ.statut, 'statut adopte').toBe('adopte');
            expect(champ.archive, 'formulaire neuf : pas une archive').toBe(false);
            expect(champ.bandeau, 'aucun bandeau d\'archive').toBe(0);
            expect(champ.refus, 'aucun refus').toBe(0);

            const lienTrajectoire = page.locator('#exerciceGroup a[data-trajectoire-lien]');
            await expect(lienTrajectoire, 'lien vers la trajectoire publique').toHaveCount(1);
            expect(new URL(String(await lienTrajectoire.getAttribute('href')), 'http://localhost').hash).toBe('#trajectoire-ir');

            await libellesCategories(page, 'formulaire neuf');
            await assertNoOverflow(page, 'formulaire neuf');
            await assertAxeClean(page, '#exerciceGroup', 'groupe exercice du formulaire neuf');
            await page.locator('#exerciceGroup').scrollIntoViewIfNeeded();
            await capture(page, cell, '01-formulaire-2027');

            await page.locator('#salaire_base').fill('10000');
            await soumettreFormulaire(page);

            // 2. Resultat : provenance 2027 adoptee, date d'effet, frais professionnels 2027.
            await expect(page.locator('[data-fiscal-year]')).toHaveCount(1);
            await assertProvenance(page, EXERCICE_NOUVEAU, 'adopte', 'resultat 2027');
            const fp = await assertFraisPro2027(page, attendu, 'resultat 2027');
            await expect(page.locator('a[data-trajectoire-lien]'), 'lien trajectoire depuis le resultat').toHaveCount(1);
            await assertNoOverflow(page, 'resultat 2027');
            await assertAxeClean(page, '[data-fiscal-year]', 'provenance du resultat 2027');
            await assertAxeClean(page, 'tr.row-impot', 'lignes impot du resultat 2027');
            await fp.ligne.scrollIntoViewIfNeeded();
            await capture(page, cell, '02-resultat-2027');

            if (cell.print) {
                await page.emulateMedia({ media: 'print' });
                await stabilize(page);
                await assertProvenance(page, EXERCICE_NOUVEAU, 'adopte', 'resultat 2027 imprime');
                await assertFraisPro2027(page, attendu, 'resultat 2027 imprime');
                await assertNoOverflow(page, 'resultat 2027 imprime');
                await capture(page, cell, '03-resultat-2027-impression');
                await page.emulateMedia({ media: 'screen' });
            }

            // 3. Partage : le lien porte 2027 explicitement ; la reprise reste en 2027, sans bandeau.
            const partage = await payloadPartage(page);
            expect(String(lireSaisie(partage).i.exercice), 'lien emis avec 2027 explicite').toBe(EXERCICE_NOUVEAU);
            await page.goto(relatif(await page.locator('#shareUrl').inputValue()), { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            const repris = await lireExerciceFormulaire(page);
            expect(repris.valeur, 'exercice 2027 repris depuis le lien').toBe(EXERCICE_NOUVEAU);
            expect(repris.archive).toBe(false);
            await expect(page.locator('#salaire_base'), 'salaire repris depuis le lien').toHaveValue(/^10000(\.0+)?$/);
            await assertNoOverflow(page, 'formulaire 2027 repris');
        });

        test('archive 2026 : lien herite, bandeau, retour 2027 et comparaisons', async ({ page }) => {
            await setLocale(page, cell.locale);
            const attendu = await parametres(page);

            // Vrai resultat 2027, dont le lien sert de source au lien herite.
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await page.locator('#salaire_base').fill('10000');
            await soumettreFormulaire(page);
            const partage2027 = await payloadPartage(page);
            const herite = sansExercice(partage2027);
            expect(lireSaisie(herite).i.exercice, 'lien herite sans exercice').toBeUndefined();

            // 1. Lien herite : archive 2026, bandeau et lien de retour.
            await page.goto(`/calculateur?s=${herite}`, { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            const archive = await lireExerciceFormulaire(page);
            expect(archive.valeur, 'lien sans exercice epingle sur 2026').toBe(EXERCICE_ARCHIVE);
            expect(archive.statut).toBe('en_vigueur');
            expect(archive.archive, 'archive annoncee').toBe(true);
            expect(archive.bandeau, 'un bandeau d\'archive').toBe(1);
            const bandeau = page.locator('[data-exercice-archive-banner]');
            await expect(bandeau).toBeVisible();
            const retour = bandeau.locator('a[data-nouvelle-simulation]');
            await expect(retour, 'lien vers une nouvelle simulation').toHaveCount(1);
            await expect(page.locator('#salaire_base'), 'saisie de l\'archive restituee').toHaveValue(/^10000(\.0+)?$/);
            await assertNoOverflow(page, 'formulaire archive 2026');
            await assertAxeClean(page, '#exerciceGroup', 'groupe exercice de l\'archive');
            await bandeau.scrollIntoViewIfNeeded();
            await capture(page, cell, '04-archive-2026');

            // 2. Retour : meme saisie, reemise en 2027, sans bandeau.
            const urlArchive = page.url();
            await Promise.all([
                page.waitForURL((u) => u.href !== urlArchive),
                retour.click(),
            ]);
            await page.waitForLoadState('domcontentloaded');
            await stabilize(page);
            const nouveau = await lireExerciceFormulaire(page);
            expect(nouveau.valeur, 'retour en nouvelle simulation 2027').toBe(EXERCICE_NOUVEAU);
            expect(nouveau.archive).toBe(false);
            expect(nouveau.bandeau).toBe(0);
            await expect(page.locator('#salaire_base'), 'saisie conservee au retour').toHaveValue(/^10000(\.0+)?$/);

            // 3. Archive soumise : bulletin 2026 en vigueur, avec son seuil de frais professionnels.
            await page.goto(`/calculateur?s=${herite}`, { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await soumettreFormulaire(page);
            await expect(page.locator('[data-fiscal-year]')).toHaveCount(1);
            await assertProvenance(page, EXERCICE_ARCHIVE, 'en_vigueur', 'resultat archive 2026');
            const fp2026 = await ligneFraisPro(page);
            expect(fp2026.detail, 'le detail 2026 cite son seuil de salaire').toContain(attendu.seuil2026);
            expect(fp2026.taux, 'taux 2026 distinct du taux unique 2027').not.toBe(`${attendu.taux}%`);
            const partage2026 = await payloadPartage(page);
            expect(String(lireSaisie(partage2026).i.exercice), 'archive reemise avec 2026 explicite').toBe(EXERCICE_ARCHIVE);
            await assertNoOverflow(page, 'resultat archive 2026');
            await capture(page, cell, '05-resultat-archive-2026');

            // 4. Comparaison : lien herite contre 2026 explicite, aucune entree differente.
            await page.goto(
                `/calculateur/comparer?a=${encodeURIComponent(herite)}&b=${encodeURIComponent(partage2026)}`,
                { waitUntil: 'domcontentloaded' },
            );
            await page.waitForURL('**/calculateur/comparer**');
            await stabilize(page);
            const entreesArchive = page.locator('section[aria-labelledby="cmp-inputs-title"]');
            await expect(entreesArchive).toHaveCount(1);
            await expect(entreesArchive.locator('table'), 'entrees identiques : aucun tableau d\'ecarts').toHaveCount(0);
            const blocsArchive = entreesArchive.locator('[data-fiscal-year]');
            await expect(blocsArchive, 'un bloc de provenance par scenario').toHaveCount(2);
            for (const index of [0, 1]) {
                await expect(blocsArchive.nth(index)).toHaveAttribute('data-fiscal-year', EXERCICE_ARCHIVE);
                await expect(blocsArchive.nth(index)).toHaveAttribute('data-fiscal-status', 'en_vigueur');
            }
            await assertNoOverflow(page, 'comparaison des archives');

            // 5. Comparaison 2026 / 2027 : seule l'entree exercice differe.
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            const categories = await libellesCategories(page, 'formulaire');
            await page.goto(
                `/calculateur/comparer?a=${encodeURIComponent(partage2026)}&b=${encodeURIComponent(partage2027)}`,
                { waitUntil: 'domcontentloaded' },
            );
            await page.waitForURL('**/calculateur/comparer**');
            await stabilize(page);

            const entrees = page.locator('section[aria-labelledby="cmp-inputs-title"]');
            await expect(entrees).toHaveCount(1);
            await expect(entrees.locator('table'), 'l\'exercice differe : un tableau d\'ecarts').toHaveCount(1);
            await expect(entrees.locator('tr.cmp-row-changed'), 'seule l\'entree exercice differe').toHaveCount(1);
            const blocs = entrees.locator('[data-fiscal-year]');
            await expect(blocs, 'un bloc de provenance par scenario').toHaveCount(2);
            await expect(blocs.nth(0)).toHaveAttribute('data-fiscal-year', EXERCICE_ARCHIVE);
            await expect(blocs.nth(0)).toHaveAttribute('data-fiscal-status', 'en_vigueur');
            await expect(blocs.nth(1)).toHaveAttribute('data-fiscal-year', EXERCICE_NOUVEAU);
            await expect(blocs.nth(1)).toHaveAttribute('data-fiscal-status', 'adopte');
            await expect(blocs.nth(1)).toBeVisible();

            // Ligne categorie professionnelle : identique dans les deux scenarios, sans taux.
            const ligneCategorie = entrees.locator('tbody tr').filter({
                has: page.locator('td').filter({ hasText: categories.commun }),
            });
            await expect(ligneCategorie, 'une ligne categorie professionnelle').toHaveCount(1);
            await expect(ligneCategorie, 'categorie inchangee entre 2026 et 2027').not.toHaveClass(/cmp-row-changed/);
            const cellulesCategorie = ligneCategorie.locator('td');
            await expect(cellulesCategorie, 'une cellule par scenario').toHaveCount(2);
            const categorieA = normaliser(await cellulesCategorie.nth(0).textContent());
            const categorieB = normaliser(await cellulesCategorie.nth(1).textContent());
            expect(categorieA, 'scenario A (2026) : libelle du formulaire').toBe(categories.commun);
            expect(categorieB, 'scenario B (2027) : meme libelle que A').toBe(categorieA);
            expect(categorieB, 'aucun taux dans la categorie').not.toMatch(MOTIF_TAUX);

            await assertRegionDefilableAuClavier(
                page,
                entrees.locator('[role="region"][data-table-scroll]'),
                'cmp-inputs-title',
                'comparaison 2026 / 2027, entrees',
            );
            await assertRegionDefilableAuClavier(
                page,
                page.locator('section[aria-labelledby="cmp-metrics-title"] [role="region"][data-table-scroll]'),
                'cmp-metrics-title',
                'comparaison 2026 / 2027, indicateurs',
            );

            await assertNoOverflow(page, 'comparaison 2026 / 2027');
            await assertAxeClean(page, 'section[aria-labelledby="cmp-inputs-title"]', 'entrees de la comparaison 2026 / 2027');
            await assertAxeClean(page, 'section[aria-labelledby="cmp-metrics-title"]', 'indicateurs de la comparaison 2026 / 2027');
            await entrees.scrollIntoViewIfNeeded();
            await capture(page, cell, '07-comparaison-2026-2027');
        });

        test('erreurs : l\'annee archivee est conservee, une annee non calculable est refusee', async ({ page }) => {
            await setLocale(page, cell.locale);

            // 1. Erreur de validation sur une archive 2026 : retour au formulaire, annee conservee.
            await page.goto('/calculateur', { waitUntil: 'domcontentloaded' });
            await stabilize(page);
            await posterDepuisFormulaire(page, {
                mode: 'gross_to_net',
                exercice: EXERCICE_ARCHIVE,
                salaire_base: 'abc',
                type_frais_pro: 'commun',
            });
            expect(new URL(page.url()).pathname, 'retour au formulaire').toBe('/calculateur');
            expect(await page.locator('.is-invalid, .invalid-feedback.d-block').count(), 'erreur affichee').toBeGreaterThan(0);
            const conserve = await lireExerciceFormulaire(page);
            expect(conserve.valeur, 'annee archivee conservee apres erreur').toBe(EXERCICE_ARCHIVE);
            expect(conserve.archive).toBe(true);
            expect(conserve.bandeau).toBe(1);
            expect(conserve.refus, 'aucun refus d\'annee').toBe(0);
            await assertNoOverflow(page, 'erreur de validation');
            await assertAxeClean(page, '#exerciceGroup', 'groupe exercice apres erreur');
            await page.locator('#exerciceGroup').scrollIntoViewIfNeeded();
            await capture(page, cell, '08-erreur-archive');

            // 2. Annee declaree non calculable : refus visible, prochaine soumission en 2027.
            await posterDepuisFormulaire(page, {
                mode: 'gross_to_net',
                exercice: EXERCICE_REFUSE,
                salaire_base: 10000,
                type_frais_pro: 'commun',
            });
            expect(new URL(page.url()).pathname, 'retour au formulaire').toBe('/calculateur');
            const refuse = await lireExerciceFormulaire(page);
            expect(refuse.refus, 'refus de l\'annee affiche').toBe(1);
            await expect(page.locator('#exerciceUnsupported')).toBeVisible();
            expect(refuse.valeur, 'prochaine soumission en 2027, jamais 2026 en silence').toBe(EXERCICE_NOUVEAU);
            expect(refuse.archive).toBe(false);
            await expect(page.locator('#exerciceResume')).toHaveAttribute('aria-describedby', /exerciceUnsupported/);
            await assertNoOverflow(page, 'annee refusee');
            await assertAxeClean(page, '#exerciceGroup', 'groupe exercice refuse');
            await page.locator('#exerciceGroup').scrollIntoViewIfNeeded();
            await capture(page, cell, '09-annee-refusee');
        });

        test('Fiabilite : matrice, exercices declares, note 2027, limite retraite et confidentialite', async ({ page }) => {
            await setLocale(page, cell.locale);
            const attendu = await parametres(page);

            await page.goto('/fiabilite', { waitUntil: 'domcontentloaded' });
            await stabilize(page);

            // Le tableau lui-même doit porter le nom de la matrice, même hors de sa région (#326).
            const titre = normaliser(await page.locator('#trust-matrix-title').innerText());
            expect(titre).not.toBe('');
            const matrice = page.getByRole('table', { name: titre, exact: true });
            await expect(matrice).toHaveAttribute('aria-labelledby', 'trust-matrix-title');
            await expect(matrice.getByRole('columnheader')).toHaveCount(6);
            const lignes = await matrice.locator('tbody > tr').count();
            expect(lignes).toBeGreaterThan(0);
            const regles = matrice.locator('tbody > tr > th[scope="row"]:first-child');
            await expect(regles.and(matrice.getByRole('rowheader'))).toHaveCount(lignes);

            const liste = page.locator('#trust-fiscal-years');
            await expect(liste.locator('[data-fiscal-year]')).toHaveCount(attendu.declares.length);
            for (const exercice of attendu.declares) {
                await assertProvenance(liste, exercice, exercice === EXERCICE_ARCHIVE ? 'en_vigueur' : 'adopte', `Fiabilite ${exercice}`);
            }
            await expect(liste.locator('[data-fiscal-status="projet"]'), 'aucun exercice encore au stade du projet').toHaveCount(0);

            const entree2027 = liste.locator('li').filter({ has: page.locator(`[data-fiscal-year="${EXERCICE_NOUVEAU}"]`) });
            await expect(entree2027).toHaveCount(1);
            const note = normaliser(await entree2027.textContent());
            expect(note, 'Fiabilite 2027 : taux unique').toContain(`${attendu.taux}%`);
            expect(note, 'Fiabilite 2027 : plafond annuel').toContain(attendu.plafondAnnuel);
            expect(note, 'Fiabilite 2027 : reference').toContain(normaliser(attendu.reference));

            const entree2026 = liste.locator('li').filter({ has: page.locator(`[data-fiscal-year="${EXERCICE_ARCHIVE}"]`) });
            expect(normaliser(await entree2026.textContent()), 'Fiabilite 2026 : aucune reference 2027').not.toContain(normaliser(attendu.reference));

            // Frontiere #350 : regles retraite 2027 non modelisees, dit explicitement.
            await expect(liste.locator('[data-limite-retraite]'), 'limite retraite explicite').toBeVisible();

            await assertNoOverflow(page, 'Fiabilite');
            await assertAxeClean(page, '#trust-fiscal-years', 'exercices de la page Fiabilite');
            await liste.scrollIntoViewIfNeeded();
            await capture(page, cell, '10-fiabilite');

            // Carte confidentialite (#300) : rendue, lisible, sans debordement.
            const carte = page.locator('section[aria-labelledby="trust-privacy-title"]');
            await expect(carte, 'une carte confidentialite').toHaveCount(1);
            await expect(carte).toBeVisible();
            const intro = carte.locator('#trust-privacy-title + p');
            await expect(intro, 'paragraphe de confidentialite').toBeVisible();
            expect(normaliser(await intro.textContent()).length, 'paragraphe de confidentialite non vide').toBeGreaterThan(0);
            expect(await carte.locator('.row span').count(), 'inventaire des donnees traitees').toBeGreaterThan(0);
            await assertAxeClean(page, 'section[aria-labelledby="trust-privacy-title"]', 'carte confidentialite');

            if (cell.capture || cell.captureConfidentialite) {
                await carte.scrollIntoViewIfNeeded();
                await carte.screenshot({ path: path.join(CAPTURE_DIR, `${cell.id}-06-confidentialite.png`) });
            }
        });
    });
}
