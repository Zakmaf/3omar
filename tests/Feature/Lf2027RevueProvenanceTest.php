<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Corrections de la revue indépendante de la PR 352 (#349, #351).
 *
 * 1. Provenance du profil 2027. Le PDF haché est la copie conforme du texte
 *    approuvé par la Chambre des conseillers le 03/12/2026 puis transmis ; le
 *    vote final en deuxième lecture du 07/12/2026 repose sur deux sources
 *    distinctes vérifiées par le coordinateur (communiqué officiel du
 *    ministère et rapport de commission). Les deux dates et les trois liens
 *    sont distincts, en configuration, en rendu (quatre langues) et en API.
 *    La publication au Bulletin officiel n'est pas vérifiée : ni absence
 *    affirmée, ni activation légale. Les références citent le PLF n° 60-26
 *    (texte adopté), jamais une « LF n° 60-26 » promulguée.
 * 2. Matrice Fiabilité : l'exercice (2027) et son statut non rapproché du BO
 *    figurent sur chacune des trois lignes IR, frais professionnels et charges
 *    de famille, et seulement sur elles.
 * 3. URLs à état du calculateur (s, a ou b) : noindex ; calculateur neuf
 *    indexable ; no-referrer inchangé. Bandeau d'archive sans reprise de
 *    saisie : texte ajusté, aucun payload construit depuis l'ancien input.
 */
class Lf2027RevueProvenanceTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const URL_PDF = 'https://www.chambredesrepresentants.ma/sites/default/files/loi/Projet_loi_Lec_2_60.26_2.pdf';

    private const SHA256_PDF = '94a03c84e617210ce7950e253c897c2de8001a855ebe6a8ddfe76ac03b4bd88f';

    private const URL_COMMUNIQUE = 'https://www.finances.gov.ma/fr/pages/detail-actualite.aspx?fiche=7909';

    private const URL_RAPPORT = 'https://www.chambredesrepresentants.ma/sites/default/files/RapportL2-PLF2027.pdf';

    private const SCENARIO = ['mode' => 'gross_to_net', 'salaire_base' => 10000, 'type_frais_pro' => 'commun'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        $cas = [];
        foreach (self::LOCALES as $locale) {
            $cas[$locale] = [$locale];
        }

        return $cas;
    }

    private function xpath(string $html): \DOMXPath
    {
        $document = new \DOMDocument;
        $precedent = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($precedent);

        return new \DOMXPath($document);
    }

    private function texte(\DOMNode $noeud): string
    {
        return trim(preg_replace('/\s+/u', ' ', $noeud->textContent));
    }

    /** @return list<string> directives robots, en minuscules. */
    private function directivesRobots(string $html): array
    {
        $metas = $this->xpath($html)->query('//meta[translate(@name, "ROBTS", "robts")="robots"]');
        if ($metas->length === 0) {
            return [];
        }
        $this->assertSame(1, $metas->length, 'Une seule balise robots.');

        return array_values(array_filter(array_map(
            fn (string $d): string => strtolower(trim($d)),
            explode(',', $metas->item(0)->getAttribute('content')),
        )));
    }

    private function assertLienExterneSansReferent(\DOMXPath $xpath, \DOMNode $contexte, string $url, string $libelle): void
    {
        $liens = $xpath->query('.//a[@href="'.$url.'"]', $contexte);
        $this->assertSame(1, $liens->length, "{$libelle} : un seul lien");

        $lien = $liens->item(0);
        $rel = preg_split('/\s+/', trim($lien->getAttribute('rel')));
        $this->assertSame('_blank', $lien->getAttribute('target'), "{$libelle} : nouvel onglet");
        $this->assertContains('noopener', $rel, "{$libelle} : noopener");
        $this->assertContains('noreferrer', $rel, "{$libelle} : noreferrer");
        $this->assertNotSame('', $this->texte($lien), "{$libelle} : lien nommé");
    }

    // ------------------------------------------------------------------
    // 1. Provenance : configuration
    // ------------------------------------------------------------------

    public function test_la_source_2027_distingue_le_texte_transmis_du_vote_final(): void
    {
        foreach ([2027, 2028, 2029, 2030, 2031] as $annee) {
            $source = config("payroll.exercices.{$annee}.source");

            // PDF haché inchangé : copie conforme du texte transmis.
            $this->assertSame(self::URL_PDF, $source['url'], "{$annee} : URL du PDF conservée");
            $this->assertSame(self::SHA256_PDF, $source['sha256'], "{$annee} : empreinte conservée");
            $this->assertSame('2026-12-03', $source['date_texte_transmis'], "{$annee} : date du texte approuvé par la Chambre des conseillers puis transmis");
            $this->assertStringContainsString('Chambre des conseillers', $source['version'], "{$annee} : version du PDF");

            // Vote final : date et liens officiels distincts du PDF.
            $this->assertSame('2026-12-07', $source['date_adoption'], "{$annee} : vote final en deuxième lecture");
            $this->assertSame(self::URL_COMMUNIQUE, $source['url_adoption'], "{$annee} : communiqué officiel du vote final");
            $this->assertSame(self::URL_RAPPORT, $source['url_rapport_adoption'], "{$annee} : rapport de commission");
            $this->assertNotSame($source['url'], $source['url_adoption']);
            $this->assertNotSame($source['url'], $source['url_rapport_adoption']);
            $this->assertNotSame($source['date_texte_transmis'], $source['date_adoption']);

            // Bulletin officiel non vérifié : jamais renseigné par hypothèse.
            $this->assertNull($source['bulletin_officiel'], "{$annee} : aucun BO inventé");
            $this->assertArrayNotHasKey('date_publication', $source);
        }
    }

    public function test_les_references_citent_le_plf_adopte_et_non_une_lf_promulguee(): void
    {
        $chaines = [];
        $exercices = config('payroll.exercices');
        array_walk_recursive($exercices, function ($valeur) use (&$chaines): void {
            if (is_string($valeur)) {
                $chaines[] = $valeur;
            }
        });

        $plf = array_filter($chaines, fn (string $s): bool => str_contains($s, 'PLF n° 60-26 (texte adopté)'));
        $this->assertNotEmpty($plf, 'Les références 2027 citent le PLF n° 60-26 (texte adopté).');

        foreach ($chaines as $chaine) {
            $this->assertDoesNotMatchRegularExpression('/(?<!P)LF n° 60-26/u', $chaine, "Référence présentée comme loi promulguée : {$chaine}");
        }

        foreach (['frais_pro', 'charges_famille'] as $cle) {
            $this->assertStringContainsString('PLF n° 60-26 (texte adopté)', (string) config("payroll.exercices.2027.{$cle}.reference"), "2027 : référence {$cle}");
        }
        $this->assertStringContainsString('PLF n° 60-26 (texte adopté)', (string) config('payroll.exercices.2027.reference_ir'));
    }

    // ------------------------------------------------------------------
    // 1. Provenance : rendu public, quatre langues
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_la_fiabilite_affiche_le_texte_transmis_et_le_vote_final(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $blocs = $xpath->query('//*[@id="trust-fiscal-years"]//*[@data-fiscal-year="2027"]');
        $this->assertSame(1, $blocs->length, "{$locale} : bloc 2027");
        $bloc = $blocs->item(0);

        // Deux dates distinctes, chacune sous son libellé traduit.
        $transmis = $xpath->query('.//*[@data-fiscal-source-transmitted="2026-12-03"]', $bloc);
        $this->assertSame(1, $transmis->length, "{$locale} : date du texte transmis");
        $this->assertSame(1, $xpath->query('.//time[@datetime="2026-12-03"]', $transmis->item(0))->length);
        $this->assertStringContainsString(trans('ui.fiscal_year.source_transmitted_on', [], $locale), $this->texte($transmis->item(0)));

        $adopte = $xpath->query('.//*[@data-fiscal-source-adopted="2026-12-07"]', $bloc);
        $this->assertSame(1, $adopte->length, "{$locale} : date du vote final");
        $this->assertSame(1, $xpath->query('.//time[@datetime="2026-12-07"]', $adopte->item(0))->length);
        $this->assertStringContainsString(trans('ui.fiscal_year.source_adopted_on', [], $locale), $this->texte($adopte->item(0)));

        // Trois liens distincts : PDF haché, communiqué et rapport du vote final.
        $this->assertLienExterneSansReferent($xpath, $bloc, self::URL_PDF, "{$locale} : PDF du texte transmis");
        $this->assertLienExterneSansReferent($xpath, $adopte->item(0), self::URL_COMMUNIQUE, "{$locale} : communiqué du vote final");
        $this->assertLienExterneSansReferent($xpath, $adopte->item(0), self::URL_RAPPORT, "{$locale} : rapport de commission");
        $this->assertStringContainsString(trans('ui.fiscal_year.source_adoption_release', [], $locale), $this->texte($adopte->item(0)));
        $this->assertStringContainsString(trans('ui.fiscal_year.source_adoption_report', [], $locale), $this->texte($adopte->item(0)));

        // BO non vérifié : la réserve le dit, sans affirmer une absence.
        $this->assertStringContainsString(trans('ui.fiscal_year.adopted_reserve', [], $locale), $this->texte($bloc));
    }

    /**
     * Les libellés de provenance et de réserve ne présentent jamais le texte
     * comme absent du BO ni comme loi en vigueur (contrôle du catalogue
     * français, langue des textes cités).
     */
    public function test_les_libelles_ne_concluent_ni_a_l_absence_au_bo_ni_a_la_vigueur(): void
    {
        foreach (['ui.fiscal_year.adopted_reserve', 'ui.fiscal_year.trust_intro', 'ui.gain2027.prospective_notice'] as $cle) {
            $texte = trans($cle, [], 'fr');
            $this->assertStringNotContainsString('non encore publié', $texte, "{$cle} : absence au BO affirmée");
            $this->assertStringNotContainsString('pas encore publié', $texte, "{$cle} : absence au BO affirmée");
            $this->assertStringContainsString('non vérifié', $texte, "{$cle} : BO non vérifié");
        }

        foreach (self::LOCALES as $locale) {
            foreach (['source_transmitted_on', 'source_adoption_release', 'source_adoption_report'] as $cle) {
                $this->assertNotSame("ui.fiscal_year.{$cle}", trans("ui.fiscal_year.{$cle}", [], $locale), "{$locale} : clé {$cle}");
            }
        }
    }

    // ------------------------------------------------------------------
    // 1. Provenance : API et OpenAPI
    // ------------------------------------------------------------------

    public function test_l_api_expose_les_deux_dates_et_les_trois_liens(): void
    {
        foreach (['/api/v1/simuler/brut-vers-net' => ['salaire_base' => 10000], '/api/v1/simuler/net-vers-brut' => ['net_cible' => 8000]] as $route => $saisie) {
            $this->postJson($route, $saisie + ['type_frais_pro' => 'commun', 'exercice' => 2027])
                ->assertOk()
                ->assertJsonPath('exercice', 2027)
                ->assertJsonPath('reference_fiscale.statut', 'adopte')
                ->assertJsonPath('reference_fiscale.source.url', self::URL_PDF)
                ->assertJsonPath('reference_fiscale.source.sha256', self::SHA256_PDF)
                ->assertJsonPath('reference_fiscale.source.date_texte_transmis', '2026-12-03')
                ->assertJsonPath('reference_fiscale.source.date_adoption', '2026-12-07')
                ->assertJsonPath('reference_fiscale.source.url_adoption', self::URL_COMMUNIQUE)
                ->assertJsonPath('reference_fiscale.source.url_rapport_adoption', self::URL_RAPPORT)
                ->assertJsonPath('reference_fiscale.source.bulletin_officiel', null)
                ->assertJsonPath('reference_fiscale.validation_legale', null);
        }
    }

    public function test_openapi_documente_la_provenance_et_la_tolerance_blanche(): void
    {
        $spec = json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        $source = $this->sourceDecrite($spec);
        foreach (['date_texte_transmis', 'date_adoption', 'url_adoption', 'url_rapport_adoption', 'sha256', 'bulletin_officiel'] as $cle) {
            $this->assertStringContainsString($cle, $source, "OpenAPI : source.{$cle} documentée");
        }

        $this->assertStringNotContainsString('non publie au Bulletin officiel', $spec['info']['description'], 'OpenAPI : pas d\'absence au BO affirmée');
        $this->assertStringContainsString('non verifie', $spec['info']['description']);

        $parametres = $spec['paths']['/parametres']['get']['description'];
        $this->assertStringNotContainsString('non publie au Bulletin officiel', $parametres);
        $this->assertStringContainsString('publication au Bulletin officiel non verifiee', $parametres);

        foreach (['BrutVersNetInput', 'NetVersBrutInput'] as $schema) {
            $exercice = $spec['components']['schemas'][$schema]['properties']['exercice'];
            $this->assertSame('integer', $exercice['type'], "{$schema}.exercice : type inchangé");
            $this->assertTrue($exercice['nullable'], "{$schema}.exercice : nullable");
            $this->assertSame(2026, $exercice['default'], "{$schema}.exercice : le défaut v1 reste 2026");
            $this->assertStringContainsString('2026', $exercice['description']);
            $this->assertStringContainsString('blanche', $exercice['description'], "{$schema}.exercice : tolérance chaîne vide ou blanche décrite");
            $this->assertStringContainsString('null', $exercice['description']);
        }
    }

    /** Description de reference_fiscale.source, quel que soit le nom du schéma de résultat. */
    private function sourceDecrite(array $spec): string
    {
        foreach ($spec['components']['schemas'] as $schema) {
            $description = $schema['properties']['reference_fiscale']['properties']['source']['description'] ?? null;
            if (is_string($description)) {
                return $description;
            }
        }

        $this->fail('OpenAPI : reference_fiscale.source introuvable.');
    }

    // ------------------------------------------------------------------
    // 2. Matrice Fiabilité
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_la_matrice_date_et_qualifie_les_trois_lignes_ir(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $xpath = $this->xpath($html);
        $statut = trans('ui.trust.matrix_year_status.adopte', ['exercice' => 2027], $locale);
        $this->assertNotSame('ui.trust.matrix_year_status.adopte', $statut, "{$locale} : clé de statut traduite");
        $this->assertStringContainsString('2027', $statut, "{$locale} : le statut porte l'année");

        foreach (['ir', 'frais_pro', 'charges_famille'] as $ligne) {
            $lignes = $xpath->query('//table//tr[@data-matrice-ligne="'.$ligne.'"]');
            $this->assertSame(1, $lignes->length, "{$locale} : ligne {$ligne}");
            $tr = $lignes->item(0);

            $this->assertSame('2027', $tr->getAttribute('data-matrice-exercice'), "{$locale} : exercice de la ligne {$ligne}");
            $this->assertSame('adopte', $tr->getAttribute('data-matrice-statut'), "{$locale} : statut de la ligne {$ligne}");

            $regle = $xpath->query('./th[@scope="row"]', $tr)->item(0);
            $this->assertNotNull($regle, "{$locale} : en-tête de la ligne {$ligne}");
            $this->assertStringContainsString('2027', $this->texte($regle), "{$locale} : année visible sur la ligne {$ligne}");
            $this->assertStringContainsString($statut, $this->texte($regle), "{$locale} : statut non rapproché du BO sur la ligne {$ligne}");
        }

        // Prélèvements sociaux et autres lignes inchangés : aucun statut 2027.
        $this->assertSame(3, $xpath->query('//table//tr[@data-matrice-exercice]')->length, "{$locale} : trois lignes datées seulement");
        $avecStatut = 0;
        foreach ($xpath->query('//table//tbody/tr') as $tr) {
            if (str_contains($this->texte($tr), $statut)) {
                $avecStatut++;
            }
        }
        $this->assertSame(3, $avecStatut, "{$locale} : statut affiché sur les trois lignes IR seulement");

        // Aucun raccourci « en vigueur » pour ce profil dans la matrice.
        $tableau = $this->texte($xpath->query('//section[@aria-labelledby="trust-matrix-title"]//table')->item(0));
        $this->assertStringNotContainsString(trans('ui.fiscal_year.status_en_vigueur', [], $locale), $tableau, "{$locale} : aucun profil présenté comme en vigueur");
    }

    // ------------------------------------------------------------------
    // 3. URLs à état : indexation et référent
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function parametresAEtat(): array
    {
        return ['s' => ['s'], 'a' => ['a'], 'b' => ['b']];
    }

    #[DataProvider('parametresAEtat')]
    public function test_le_calculateur_porteur_d_etat_n_est_pas_indexe(string $parametre): void
    {
        $payload = app(SimulationCodec::class)->encode(self::SCENARIO + ['exercice' => 2026]);

        foreach ([$payload, 'illisible'] as $valeur) {
            $response = $this->get('/calculateur?'.$parametre.'='.$valeur)->assertOk();

            $this->assertContains('noindex', $this->directivesRobots($response->getContent()), "?{$parametre}= : noindex");
            $response->assertHeader('Referrer-Policy', 'no-referrer');
        }
    }

    public function test_la_comparaison_a_et_b_n_est_pas_indexee(): void
    {
        $codec = app(SimulationCodec::class);
        $a = $codec->encode(self::SCENARIO + ['exercice' => 2026]);
        $b = $codec->encode(self::SCENARIO + ['exercice' => 2027]);

        $response = $this->get('/calculateur/comparer?a='.$a.'&b='.$b)->assertOk();

        $this->assertContains('noindex', $this->directivesRobots($response->getContent()), 'Comparaison a/b : noindex');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_le_calculateur_neuf_reste_indexable_et_sans_referent(): void
    {
        $response = $this->get('/calculateur')->assertOk();

        $directives = $this->directivesRobots($response->getContent());
        $this->assertNotContains('noindex', $directives, 'Calculateur neuf indexable.');
        $this->assertNotContains('none', $directives, 'Calculateur neuf indexable.');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    // ------------------------------------------------------------------
    // 3. Bandeau d'archive
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_le_bandeau_d_archive_annonce_un_formulaire_vide_sans_reprise(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])
            ->followingRedirects()
            ->from('/calculateur')
            ->post('/calculateur/calculer', ['mode' => 'gross_to_net', 'salaire_base' => '', 'type_frais_pro' => 'commun', 'exercice' => '2026'])
            ->assertOk()
            ->getContent();
        $xpath = $this->xpath($html);

        $bandeaux = $xpath->query('//*[@data-exercice-archive-banner]');
        $this->assertSame(1, $bandeaux->length, "{$locale} : bandeau d'archive après erreur de validation");
        $bandeau = $bandeaux->item(0);

        $lien = $xpath->query('.//a[@data-nouvelle-simulation]', $bandeau)->item(0);
        $this->assertSame(route('calculator.index'), $lien->getAttribute('href'), "{$locale} : formulaire neuf, aucun payload construit depuis l'ancien input");
        $this->assertSame('0', $lien->getAttribute('data-reprise-saisie'));
        $this->assertSame(trans('ui.fiscal_year.archive_new_empty', ['exercice' => 2027], $locale), $this->texte($lien), "{$locale} : libellé sans promesse de reprise");
        $this->assertStringNotContainsString(trans('ui.fiscal_year.archive_new_simulation', ['exercice' => 2027], $locale), $this->texte($bandeau));
        $this->assertStringContainsString(trans('ui.fiscal_year.archive_no_resume', ['nouvel' => 2027], $locale), $this->texte($bandeau), "{$locale} : la saisie n'est pas reprise");
    }

    #[DataProvider('locales')]
    public function test_le_bandeau_d_archive_reprend_la_saisie_d_un_lien(string $locale): void
    {
        $payload = app(SimulationCodec::class)->encode(self::SCENARIO + ['exercice' => 2026]);
        $html = $this->withSession(['locale' => $locale])->get('/calculateur?s='.$payload)->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $bandeau = $xpath->query('//*[@data-exercice-archive-banner]')->item(0);
        $this->assertNotNull($bandeau, "{$locale} : bandeau d'archive");
        $lien = $xpath->query('.//a[@data-nouvelle-simulation]', $bandeau)->item(0);

        $this->assertStringContainsString('?s=', $lien->getAttribute('href'), "{$locale} : même saisie réémise");
        $this->assertSame('1', $lien->getAttribute('data-reprise-saisie'));
        $this->assertSame(trans('ui.fiscal_year.archive_new_simulation', ['exercice' => 2027], $locale), $this->texte($lien));
        $this->assertStringNotContainsString(trans('ui.fiscal_year.archive_no_resume', ['nouvel' => 2027], $locale), $this->texte($bandeau));
    }
}
