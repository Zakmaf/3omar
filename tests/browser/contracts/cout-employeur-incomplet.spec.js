// @ts-check
const path = require('path');
const { test, expect } = require('@playwright/test');
const AxeBuilder = require('@axe-core/playwright').default;
const { openResultPage, stabilize } = require('../helpers/simulation');
const { measureHorizontalOverflow, findFragmentedAmounts } = require('../helpers/layout');

/**
 * Cout employeur incomplet sur la page resultat (issue #208).
 *
 * Quand des charges patronales sont declarees inconnues dans le formulaire,
 * le total affiche n'est qu'un minimum. Contrat de rendu :
 *
 * - la carte de synthese `.result-kpi-employer`, la ligne total
 *   `tr.row-employer` et le rappel `[data-result-block="employer-note"]`
 *   indiquent « Au moins » ; la carte porte un badge « Incomplet » ;
 * - la carte nomme exactement les charges manquantes (libelle de leur ligne
 *   dans le detail employeur), jamais une charge connue, et propose un lien
 *   vers la rubrique du formulaire concernee, simulation retablie par le `s`
 *   original du lien de partage ;
 * - le detail reste exact a l'impression, liens d'ecran masques ;
 * - les hypotheses (charges manquantes, AMO personnalisee) quittent le bloc
 *   « Avertissements reglementaires » pour un bloc informatif distinct
 *   `[data-result-block="assumptions"]`, titre « Hypotheses de votre
 *   simulation » ; une vraie alerte reglementaire y reste.
 *
 * Chaque symptome a son propre test. Avant d'asserter, chaque test verifie
 * que la page resultat est fonctionnelle (titre, ancre de synthese, blocs
 * existants) et que le moteur a bien traite la charge comme inconnue (ligne
 * « Non renseigne » du detail). S'y ajoutent un controle RTL mobile arabe,
 * un controle axe cible du rendu partiel et des captures de preuve dans
 * tests/browser/.output/preuves-cout-employeur/ (artefact CI
 * preuves-cout-employeur). Manifeste :
 *   desktop-fr-partiel-{page,synthese,diagnostic,detail}.png
 *   mobile-fr-partiel-{page,synthese,diagnostic,detail}.png
 *   mobile-ar-rtl-partiel-{page,synthese,diagnostic,detail}.png
 *   print-fr-partiel-{page,synthese,diagnostic,detail}.png
 *   desktop-fr-complet-{page,synthese,diagnostic,detail}.png
 *
 * Donnees : fixture entierement synthetique de tests/browser/helpers/simulation.js,
 * ou toutes les charges patronales optionnelles sont connues et non nulles.
 */

const DESKTOP = { width: 1440, height: 900 };

const TITRE_HYPOTHESES = 'Hypothèses de votre simulation';

/** Texte d'une indication de minimum. */
const AU_MOINS = /Au moins/i;

/** Mention d'une information manquante, quelle que soit sa formulation. */
const INFO_MANQUANTE = /partiel|non renseign|inconnu|manquant/i;

/**
 * Les cinq charges patronales optionnelles. Le libelle complet est lu dans le
 * detail employeur de la page : seul son debut sert a reperer la ligne.
 */
const CHARGES = {
    cimr_taux_employeur: { prefixe: /^CIMR/, rubrique: 'step-cimr' },
    rc_part_employeur: { prefixe: /^Retraite compl/, rubrique: 'step-cimr' },
    mutuelle_patronale: { prefixe: /^Mutuelle/, rubrique: 'step-mutuelle' },
    assurance_at_taux: { prefixe: /^Assurance accident/, rubrique: 'step-mutuelle' },
    assurance_rc_pro: { prefixe: /^Assurance RC/, rubrique: 'step-mutuelle' },
};

/** Valeur numerique restituee par le formulaire, decimales eventuelles comprises. */
const nombre = (n) => new RegExp(`^${n}(\\.0+)?$`);

/**
 * Cas partiels. Chaque rubrique du formulaire est exercee ; les valeurs
 * connues sont celles de la fixture synthetique.
 */
const CAS_PARTIELS = [
    {
        id: 'mutuelle et RC pro inconnues',
        inconnus: ['mutuelle_patronale', 'assurance_rc_pro'],
        valeursConnues: { '#assurance_at_taux': nombre(1), '#mutuelle_salarie': nombre(200), '#cimrTauxEmployeur': nombre(6) },
    },
    {
        id: 'CIMR et retraite employeur inconnues',
        inconnus: ['cimr_taux_employeur', 'rc_part_employeur'],
        valeursConnues: { '#cimrTaux': nombre(6), '#mutuelle_patronale': nombre(300), '#assurance_rc_pro': nombre(100) },
    },
    {
        id: 'assurance AT seule inconnue',
        inconnus: ['assurance_at_taux'],
        valeursConnues: { '#mutuelle_patronale': nombre(300), '#assurance_rc_pro': nombre(100), '#cimrTauxEmployeur': nombre(6) },
    },
    {
        id: 'deux rubriques : CIMR employeur et mutuelle inconnues',
        inconnus: ['cimr_taux_employeur', 'mutuelle_patronale'],
        valeursConnues: { '#rc_part_employeur': nombre(500), '#assurance_at_taux': nombre(1), '#assurance_rc_pro': nombre(100) },
    },
];

/** Cas partiel utilise pour le RTL, axe et les captures : les deux rubriques. */
const CAS_DEUX_RUBRIQUES = CAS_PARTIELS[3];

const CAPTURE_DIR = path.join(__dirname, '..', '.output', 'preuves-cout-employeur');

/**
 * Captures d'une cellule : page entiere et zones utiles (synthese, diagnostic,
 * detail employeur), dans le dossier publie par l'artefact CI.
 */
async function capturer(page, cellule) {
    await page.screenshot({ path: path.join(CAPTURE_DIR, `${cellule}-page.png`), fullPage: true });
    const zones = {
        synthese: '[data-result-section="synthese"]',
        diagnostic: '[data-result-section="diagnostic"]',
        detail: '[data-result-block="employer-table"]',
    };
    for (const [nom, selecteur] of Object.entries(zones)) {
        await page.locator(selecteur).first().screenshot({ path: path.join(CAPTURE_DIR, `${cellule}-${nom}.png`) });
    }
}

function champsInconnus(inconnus) {
    return Object.fromEntries(inconnus.map((champ) => [`${champ}_inconnu`, 1]));
}

function rubriquesAttendues(inconnus) {
    return [...new Set(inconnus.map((champ) => CHARGES[champ].rubrique))].sort();
}

/** Chiffres seuls : compare des montants sans dependre du format ni d'un taux. */
const chiffres = (texte) => String(texte).replace(/\D/g, '');

/**
 * Ouvre la page resultat par le vrai POST et verifie qu'elle est
 * fonctionnelle avant toute assertion sur un manque.
 */
async function ouvrirResultat(page, fields = {}, locale = 'fr') {
    await openResultPage(page, { locale, fields });

    expect(new URL(page.url()).pathname, 'page resultat').toBe('/calculateur/calculer');
    await expect(page.locator('h1').first(), 'titre de la page resultat').toBeVisible();
    await expect(page.locator('#result-summary-title'), 'ancre de synthese').toBeVisible();
    await expect(page.locator('.result-kpi-employer'), 'carte cout employeur').toHaveCount(1);
    await expect(page.locator('tr.row-employer'), 'ligne total employeur').toHaveCount(1);
    await expect(page.locator('[data-result-block="employer-note"]'), 'rappel employeur').toHaveCount(1);

    return {
        carte: page.locator('.result-kpi-employer'),
        ligneTotal: page.locator('tr.row-employer'),
        rappel: page.locator('[data-result-block="employer-note"]'),
    };
}

/** Lignes patronales du detail : libelle (sans badge legal) et montant. */
async function lignesPatronales(page) {
    return page.locator('[data-result-block="employer-table"] tr.row-patron').evaluateAll((rows) => rows.map((row) => {
        const cells = row.querySelectorAll('td');
        const libelle = Array.from(cells[0].childNodes)
            .filter((node) => node.nodeType === Node.TEXT_NODE)
            .map((node) => node.textContent)
            .join(' ')
            .replace(/\s+/g, ' ')
            .trim();
        const montant = (cells[cells.length - 1].textContent || '').replace(/\s+/g, ' ').trim();
        return { libelle, montant };
    }));
}

/**
 * Libelles des charges manquantes et connues, lus dans le detail employeur.
 * Verifie au passage le comportement existant du moteur : chaque charge
 * inconnue y est « Non renseigne », chaque charge connue y a un montant.
 */
async function libellesDuCas(page, inconnus) {
    const lignes = await lignesPatronales(page);
    const manquants = [];
    const connus = [];

    for (const [champ, { prefixe }] of Object.entries(CHARGES)) {
        const ligne = lignes.find((l) => prefixe.test(l.libelle));
        expect(ligne, `ligne du detail employeur pour ${champ}`).toBeTruthy();
        if (inconnus.includes(champ)) {
            expect(ligne.montant, `${champ} traite comme inconnu par le moteur`).toBe('Non renseigné');
            manquants.push(ligne.libelle);
        } else {
            expect(ligne.montant, `${champ} connu dans la fixture`).toMatch(/^\+\s*\d/);
            connus.push(ligne.libelle);
        }
    }

    return { manquants, connus };
}

/** Valeur du parametre `s` du lien de partage de la page resultat. */
async function payloadPartage(page) {
    const s = new URL(await page.locator('#shareUrl').inputValue()).searchParams.get('s');
    expect(s, 'lien de partage de la simulation').toBeTruthy();
    return String(s);
}

/** Liens de la carte vers une rubrique du formulaire. */
function liensRubrique(carte) {
    return carte.locator('a[href*="#step-"]');
}

test.describe('Cout employeur incomplet - page resultat (desktop fr)', () => {
    test.use({ viewport: DESKTOP });

    for (const cas of CAS_PARTIELS) {
        test.describe(cas.id, () => {
            test('controle : montants coherents et charges inconnues dans le detail', async ({ page }) => {
                const { carte, ligneTotal, rappel } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);

                await expect(carte).toContainText('Coût total employeur');
                const montantCarte = chiffres(await carte.locator('.result-kpi-value').innerText());
                expect(montantCarte.length, 'montant de la carte').toBeGreaterThan(0);
                expect(chiffres(await ligneTotal.innerText()), 'ligne total : meme montant que la carte').toContain(montantCarte);
                expect(chiffres(await rappel.innerText()), 'rappel : meme montant que la carte').toContain(montantCarte);
            });

            test('carte de synthese : « Au moins » et badge « Incomplet »', async ({ page }) => {
                const { carte } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);

                await expect(carte, 'indication de minimum dans la carte').toContainText(AU_MOINS);
                await expect(carte.locator('.badge', { hasText: /^\s*Incomplet\s*$/ }), 'badge Incomplet').toHaveCount(1);
                await expect(carte.locator('.badge', { hasText: /^\s*Incomplet\s*$/ })).toBeVisible();
            });

            test('ligne total du bulletin : « Au moins »', async ({ page }) => {
                const { ligneTotal } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);

                await expect(ligneTotal, 'indication de minimum sur la ligne total').toContainText(AU_MOINS);
            });

            test('rappel de diagnostic employeur : « Au moins »', async ({ page }) => {
                const { rappel } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);

                await expect(rappel, 'indication de minimum dans le rappel').toContainText(AU_MOINS);
            });

            test('carte : nomme exactement les charges manquantes, aucune charge connue', async ({ page }) => {
                const { carte } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                const { manquants, connus } = await libellesDuCas(page, cas.inconnus);

                for (const libelle of manquants) {
                    await expect.soft(carte, `charge manquante citee : ${libelle}`).toContainText(libelle);
                }
                for (const libelle of connus) {
                    await expect.soft(carte, `charge connue non citee : ${libelle}`).not.toContainText(libelle);
                }
            });

            test('carte : lien vers la rubrique du formulaire avec le s original', async ({ page }) => {
                const { carte } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);
                const s = await payloadPartage(page);
                const attendues = rubriquesAttendues(cas.inconnus);

                const liens = liensRubrique(carte);
                await expect(liens, 'un lien par rubrique concernee').toHaveCount(attendues.length);

                const hrefs = await liens.evaluateAll((as) => as.map((a) => a.getAttribute('href') || ''));
                const rubriques = hrefs.map((href) => new URL(href, 'http://localhost').hash.replace('#', '')).sort();
                expect(rubriques, 'rubriques ciblees : seulement celles des charges manquantes').toEqual(attendues);
                for (const href of hrefs) {
                    const url = new URL(href, 'http://localhost');
                    expect(url.pathname, 'lien vers le formulaire du calculateur').toBe('/calculateur');
                    expect(url.searchParams.get('s'), 'simulation retablie par le s original').toBe(s);
                }
            });

            for (const rubrique of rubriquesAttendues(cas.inconnus)) test(`vrai clic vers #${rubrique} : la rubrique s'ouvre, valeurs et etats inconnus conserves`, async ({ page }) => {
                const { carte } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);
                const s = await payloadPartage(page);

                const lien = carte.locator(`a[href*="#${rubrique}"]`);
                await expect(lien, `lien vers #${rubrique} dans la carte`).toHaveCount(1);
                await expect(lien).toBeVisible();

                const navigation = page.waitForEvent('framenavigated', { predicate: (frame) => frame === page.mainFrame() });
                await lien.click();
                await navigation;
                await page.waitForLoadState('domcontentloaded');
                await stabilize(page);

                const arrivee = new URL(page.url());
                expect(arrivee.pathname, 'formulaire du calculateur').toBe('/calculateur');
                expect(arrivee.searchParams.get('s'), 's original conserve').toBe(s);
                expect(arrivee.hash, 'ancre de la rubrique').toBe(`#${rubrique}`);
                await expect(page.locator(`#${rubrique}`), `rubrique #${rubrique} ouverte`).toHaveAttribute('open', '');

                for (const champ of cas.inconnus) {
                    await expect(page.locator(`#${champ}_toggle`), `${champ} : case « inconnu » cochee`).toBeChecked();
                    await expect(page.locator(`#${champ}_inconnu`), `${champ} : drapeau transmis`).toHaveValue('1');
                    await expect(page.locator(`[data-inconnu-wrap="${champ}"]`), `${champ} : saisie masquee`).toBeHidden();
                }
                for (const [selecteur, valeur] of Object.entries(cas.valeursConnues)) {
                    await expect(page.locator(selecteur), `valeur connue restituee : ${selecteur}`).toHaveValue(valeur);
                }
            });

            test('impression : detail exact, liens d\'ecran masques', async ({ page }) => {
                const { carte, ligneTotal, rappel } = await ouvrirResultat(page, champsInconnus(cas.inconnus));
                const { manquants, connus } = await libellesDuCas(page, cas.inconnus);
                const attendues = rubriquesAttendues(cas.inconnus);

                await page.emulateMedia({ media: 'print' });
                await stabilize(page);

                await expect(carte).toBeVisible();
                await expect.soft(carte, 'impression : minimum dans la carte').toContainText(AU_MOINS);
                await expect.soft(carte.locator('.badge', { hasText: /^\s*Incomplet\s*$/ }), 'impression : badge Incomplet').toBeVisible();
                await expect.soft(ligneTotal, 'impression : minimum sur la ligne total').toContainText(AU_MOINS);
                await expect.soft(rappel, 'impression : minimum dans le rappel').toContainText(AU_MOINS);
                for (const libelle of manquants) {
                    await expect.soft(carte, `impression : charge manquante citee : ${libelle}`).toContainText(libelle);
                }
                for (const libelle of connus) {
                    await expect.soft(carte, `impression : charge connue non citee : ${libelle}`).not.toContainText(libelle);
                }

                // Le lien d'ecran existe mais n'est pas imprime.
                const liens = liensRubrique(carte);
                await expect(liens, 'impression : liens de rubrique presents dans le document').toHaveCount(attendues.length);
                for (let i = 0; i < attendues.length; i += 1) {
                    await expect(liens.nth(i), 'impression : lien d\'ecran masque').toBeHidden();
                }
            });

            test('hypotheses : l\'information manquante quitte les avertissements reglementaires', async ({ page }) => {
                await ouvrirResultat(page, champsInconnus(cas.inconnus));
                await libellesDuCas(page, cas.inconnus);
                await expect(page.locator('[data-result-section="diagnostic"]'), 'section diagnostic').toHaveCount(1);

                await expect.soft(
                    page.locator('[data-result-block="warnings"]', { hasText: INFO_MANQUANTE }),
                    'aucune information manquante sous « Avertissements reglementaires »',
                ).toHaveCount(0);

                const hypotheses = page.locator('[data-result-section="diagnostic"] [data-result-block="assumptions"]');
                await expect(hypotheses, 'bloc « Hypotheses de votre simulation »').toHaveCount(1);
                await expect.soft(hypotheses.getByRole('heading', { name: TITRE_HYPOTHESES, exact: true })).toBeVisible();
                await expect.soft(hypotheses, 'information manquante dans les hypotheses').toContainText(INFO_MANQUANTE);
            });
        });
    }

    test('cas mixte : vraie alerte reglementaire conservee, hypotheses classees a part', async ({ page }) => {
        // Saisie synthetique : base sous le SMIG (alerte reglementaire), AMO
        // personnalisee et mutuelle patronale inconnue (hypotheses), retenues
        // superieures a la remuneration (net negatif : categorie hors scope).
        await ouvrirResultat(page, {
            salaire_base: 1000,
            amo_taux_salarie_personnalise: 1,
            amo_taux_salarie: 3,
            mutuelle_patronale_inconnu: 1,
            retenues_imposees_ir: 5000,
        });
        await libellesDuCas(page, ['mutuelle_patronale']);

        const diagnostic = page.locator('[data-result-section="diagnostic"]');
        const avertissements = page.locator('[data-result-block="warnings"]');
        const hypotheses = diagnostic.locator('[data-result-block="assumptions"]');

        // Controles : les messages existent deja sur la page.
        await expect(diagnostic, 'alerte SMIG produite par le moteur').toContainText(/SMIG/);
        await expect(diagnostic, 'message AMO personnalisee produit par le moteur').toContainText(/\bAMO\b/);

        // La vraie alerte reste sous son titre reglementaire.
        await expect(avertissements, 'bloc des avertissements reglementaires').toHaveCount(1);
        await expect(avertissements).toContainText('Avertissements réglementaires');
        await expect(avertissements, 'alerte SMIG conservee').toContainText(/SMIG/);

        // Categorie hors scope : ni disparue, ni classee par ce contrat.
        await expect(diagnostic, 'net negatif toujours signale').toContainText(/Net à payer négatif/);

        // Classification des hypotheses.
        await expect.soft(avertissements, 'AMO personnalisee hors avertissements reglementaires').not.toContainText(/\bAMO\b/);
        await expect.soft(avertissements, 'information manquante hors avertissements reglementaires').not.toContainText(INFO_MANQUANTE);

        await expect(hypotheses, 'bloc informatif distinct').toHaveCount(1);
        await expect.soft(hypotheses.getByRole('heading', { name: TITRE_HYPOTHESES, exact: true })).toBeVisible();
        await expect.soft(hypotheses, 'AMO personnalisee dans les hypotheses').toContainText(/\bAMO\b/);
        await expect.soft(hypotheses, 'information manquante dans les hypotheses').toContainText(INFO_MANQUANTE);
        await expect.soft(hypotheses, 'alerte SMIG absente des hypotheses').not.toContainText(/SMIG/);
        await expect.soft(hypotheses, 'bloc informatif, pas une alerte').not.toHaveClass(/\balert-(warning|danger)\b/);
        await expect.soft(
            avertissements.locator('[data-result-block="assumptions"]'),
            'hypotheses hors du bloc reglementaire',
        ).toHaveCount(0);
    });

    test('controle negatif : saisie complete, aucune mention de cout incomplet ni lien de rubrique', async ({ page }) => {
        const { carte, ligneTotal, rappel } = await ouvrirResultat(page);
        await libellesDuCas(page, []);

        await expect(carte).not.toContainText(AU_MOINS);
        await expect(carte.locator('.badge', { hasText: /Incomplet/ })).toHaveCount(0);
        await expect(liensRubrique(carte)).toHaveCount(0);
        await expect(ligneTotal).not.toContainText(AU_MOINS);
        await expect(rappel).not.toContainText(AU_MOINS);
        await expect(page.locator('[data-result-block="warnings"]', { hasText: INFO_MANQUANTE })).toHaveCount(0);
        await expect(page.locator('[data-result-block="assumptions"]', { hasText: INFO_MANQUANTE })).toHaveCount(0);
    });

    test('axe : aucune violation critical ou serious sur le rendu partiel cible', async ({ page }) => {
        await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus));
        await libellesDuCas(page, CAS_DEUX_RUBRIQUES.inconnus);
        await expect(page.locator('[data-result-block="assumptions"]'), 'bloc des hypotheses rendu').toHaveCount(1);

        const results = await new AxeBuilder({ page })
            .include('.result-kpi-employer')
            .include('[data-result-section="diagnostic"]')
            .include('[data-result-block="employer-note"]')
            .include('[data-result-block="employer-table"]')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
            .analyze();

        const bloquantes = results.violations
            .filter((violation) => ['critical', 'serious'].includes(violation.impact))
            .map((violation) => ({ id: violation.id, impact: violation.impact, nodes: violation.nodes.slice(0, 8).map((node) => node.target.join(' ')) }));
        expect(bloquantes, `Violations bloquantes :\n${JSON.stringify(bloquantes, null, 2)}`).toEqual([]);
    });
});

test.describe('Cout employeur incomplet - mobile RTL arabe 390x844', () => {
    test.use({ viewport: { width: 390, height: 844 } });

    test('minimum, badge, liste et liens lisibles, montants isoles, rien hors ecran', async ({ page }) => {
        const { carte, ligneTotal, rappel } = await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus), 'ar');
        expect(await page.getAttribute('html', 'dir'), 'sens RTL').toBe('rtl');

        // Statut et minimum, sans dependre du texte arabe.
        await expect(carte.locator('.badge'), 'badge du statut').toHaveCount(1);
        await expect(carte.locator('.badge')).toBeVisible();
        for (const [nom, zone] of [['carte', carte], ['ligne total', ligneTotal], ['rappel', rappel]]) {
            await expect(zone.locator('.result-at-least').first(), `${nom} : minimum signale`).toBeVisible();
        }
        await expect(carte.locator('[data-employer-missing] li'), 'charges manquantes nommees').toHaveCount(CAS_DEUX_RUBRIQUES.inconnus.length);
        await expect(liensRubrique(carte), 'un lien par rubrique').toHaveCount(rubriquesAttendues(CAS_DEUX_RUBRIQUES.inconnus).length);

        // Montant de la carte isole en LTR dans le paragraphe arabe.
        const montant = carte.locator('.result-kpi-value .num');
        await expect(montant).toHaveCount(1);
        const style = await montant.evaluate((el) => {
            const cs = getComputedStyle(el);
            return { direction: cs.direction, unicodeBidi: cs.unicodeBidi, whiteSpace: cs.whiteSpace };
        });
        expect(style, 'montant isole').toEqual({ direction: 'ltr', unicodeBidi: 'isolate', whiteSpace: 'nowrap' });

        // Aucune largeur hors ecran, ni pour le document ni pour la carte.
        const debordement = await measureHorizontalOverflow(page);
        expect(debordement.overflow, `debordement horizontal de ${debordement.overflow}px`).toBeLessThanOrEqual(1);
        const horsEcran = await carte.evaluate((racine) => Array.from(racine.querySelectorAll('*'))
            .map((el) => ({ el, r: el.getBoundingClientRect() }))
            .filter(({ r }) => r.width > 0 && (r.left < -1 || r.right > window.innerWidth + 1))
            .map(({ el }) => el.tagName.toLowerCase() + (el.className ? `.${String(el.className).split(/\s+/)[0]}` : '')));
        expect(horsEcran, `elements de la carte hors ecran :\n${JSON.stringify(horsEcran)}`).toEqual([]);

        const coupes = await findFragmentedAmounts(page);
        expect(coupes, `montants coupes :\n${JSON.stringify(coupes, null, 2)}`).toEqual([]);
    });
});

test.describe('Cout employeur incomplet - captures de preuve', () => {
    test('desktop fr partiel', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus));
        await libellesDuCas(page, CAS_DEUX_RUBRIQUES.inconnus);
        await capturer(page, 'desktop-fr-partiel');
    });

    test('mobile fr partiel', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus));
        await libellesDuCas(page, CAS_DEUX_RUBRIQUES.inconnus);
        await capturer(page, 'mobile-fr-partiel');
    });

    test('mobile ar rtl partiel', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus), 'ar');
        expect(await page.getAttribute('html', 'dir')).toBe('rtl');
        await capturer(page, 'mobile-ar-rtl-partiel');
    });

    test('print fr partiel', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await ouvrirResultat(page, champsInconnus(CAS_DEUX_RUBRIQUES.inconnus));
        await libellesDuCas(page, CAS_DEUX_RUBRIQUES.inconnus);
        await page.emulateMedia({ media: 'print' });
        await stabilize(page);
        await capturer(page, 'print-fr-partiel');
    });

    test('desktop fr complet', async ({ page }) => {
        await page.setViewportSize(DESKTOP);
        await ouvrirResultat(page);
        await libellesDuCas(page, []);
        await capturer(page, 'desktop-fr-complet');
    });
});
