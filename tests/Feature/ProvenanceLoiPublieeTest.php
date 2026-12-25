<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Provenance de la loi de finances n° 60-26 publiée au Bulletin officiel (#297)
 * et protections des URLs à état du calculateur (revue de la PR 352).
 *
 * 1. Provenance : numéro, date, PDF et empreinte du Bulletin officiel, en
 *    configuration, en rendu (quatre langues) et en API. Le rapprochement
 *    n'est pas un avis professionnel : validation_legale reste null.
 * 2. Matrice Fiabilité : l'exercice et le statut figurent sur chacune des
 *    trois lignes IR, frais professionnels et charges de famille, et
 *    seulement sur elles.
 * 3. URLs à état du calculateur (s, a ou b) : noindex ; calculateur neuf
 *    indexable ; no-referrer inchangé.
 */
class ProvenanceLoiPublieeTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const URL_PDF = 'https://www.sgg.gov.ma/BO/AR/3111/2026/BO_7568-bis_Ar.pdf';

    private const SHA256_PDF = '4f6f50ac15c783bbe062c6ce9792c6ea0e9e8ca315c8981382781a208c070246';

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

    public function test_chaque_reference_ir_cite_la_loi_et_sa_page_du_bulletin_officiel(): void
    {
        $references = [];
        $exercices = config('payroll.exercices');
        array_walk_recursive($exercices, function ($valeur, $cle) use (&$references): void {
            if (in_array($cle, ['reference', 'reference_ir', 'retraite'], true) && is_string($valeur)) {
                $references[] = $valeur;
            }
        });

        $this->assertCount(10, $references);
        foreach ($references as $reference) {
            $this->assertMatchesRegularExpression('/CGI.* \(LF n° 60-26, art\. 7 ; BO n° 7568 bis, p\. 95\d\d(-95\d\d)?\)$/u', $reference);
        }
    }

    // ------------------------------------------------------------------
    // 1. Provenance : rendu public, quatre langues
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_la_fiabilite_affiche_la_publication_au_bulletin_officiel(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $xpath = $this->xpath($html);

        $blocs = $xpath->query('//*[@id="trust-fiscal-years"]//*[@data-fiscal-year="2027"]');
        $this->assertSame(1, $blocs->length, "{$locale} : bloc 2027");
        $bloc = $blocs->item(0);

        $publie = $xpath->query('.//*[@data-fiscal-source-date="2026-12-11"]', $bloc);
        $this->assertSame(1, $publie->length, "{$locale} : date de publication");
        $this->assertStringContainsString(trans('ui.fiscal_year.source_published_on', [], $locale), $this->texte($publie->item(0)));
        $this->assertStringContainsString('n° 7568 bis', $this->texte($bloc), "{$locale} : numéro du Bulletin officiel");
        $this->assertLienExterneSansReferent($xpath, $bloc, self::URL_PDF, "{$locale} : PDF du Bulletin officiel");
        $this->assertStringNotContainsString(trans('ui.fiscal_year.adopted_reserve', [], $locale), $this->texte($bloc), "{$locale} : plus de réserve de publication");
    }

    // ------------------------------------------------------------------
    // 1. Provenance : API et OpenAPI
    // ------------------------------------------------------------------

    public function test_l_api_expose_les_references_de_publication(): void
    {
        foreach (['/api/v1/simuler/brut-vers-net' => ['salaire_base' => 10000], '/api/v1/simuler/net-vers-brut' => ['net_cible' => 8000]] as $route => $saisie) {
            $this->postJson($route, $saisie + ['type_frais_pro' => 'commun'])
                ->assertOk()
                ->assertJsonPath('exercice', 2027)
                ->assertJsonPath('reference_fiscale.statut', 'publie')
                ->assertJsonPath('reference_fiscale.source.url', self::URL_PDF)
                ->assertJsonPath('reference_fiscale.source.sha256', self::SHA256_PDF)
                ->assertJsonPath('reference_fiscale.source.bulletin_officiel', 'n° 7568 bis')
                ->assertJsonPath('reference_fiscale.source.date_publication', '2026-12-11')
                ->assertJsonPath('reference_fiscale.validation_legale', null);
        }
    }

    public function test_openapi_documente_la_provenance_et_la_tolerance_blanche(): void
    {
        $spec = json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        $source = $this->sourceDecrite($spec);
        foreach (['dahir', 'bulletin_officiel', 'date_publication', 'sha256'] as $cle) {
            $this->assertStringContainsString($cle, $source, "OpenAPI : source.{$cle} documentée");
        }

        foreach ([$spec['info']['description'], $spec['paths']['/parametres']['get']['description']] as $description) {
            $this->assertStringContainsString('Bulletin officiel n° 7568 bis', $description);
            $this->assertStringNotContainsString('non verifiee', $description);
        }

        foreach (['BrutVersNetInput', 'NetVersBrutInput'] as $schema) {
            $exercice = $spec['components']['schemas'][$schema]['properties']['exercice'];
            $this->assertSame('integer', $exercice['type'], "{$schema}.exercice : type inchangé");
            $this->assertTrue($exercice['nullable'], "{$schema}.exercice : nullable");
            $this->assertSame(2027, $exercice['default'], "{$schema}.exercice : défaut v1");
            $this->assertSame([2027, null], $exercice['enum']);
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
        $statut = trans('ui.trust.matrix_year_status.publie', ['exercice' => 2027], $locale);
        $this->assertNotSame('ui.trust.matrix_year_status.publie', $statut, "{$locale} : clé de statut traduite");
        $this->assertStringContainsString('2027', $statut, "{$locale} : le statut porte l'année");

        foreach (['ir', 'frais_pro', 'charges_famille'] as $ligne) {
            $lignes = $xpath->query('//table//tr[@data-matrice-ligne="'.$ligne.'"]');
            $this->assertSame(1, $lignes->length, "{$locale} : ligne {$ligne}");
            $tr = $lignes->item(0);

            $this->assertSame('2027', $tr->getAttribute('data-matrice-exercice'), "{$locale} : exercice de la ligne {$ligne}");
            $this->assertSame('publie', $tr->getAttribute('data-matrice-statut'), "{$locale} : statut de la ligne {$ligne}");

            $regle = $xpath->query('./th[@scope="row"]', $tr)->item(0);
            $this->assertNotNull($regle, "{$locale} : en-tête de la ligne {$ligne}");
            $this->assertStringContainsString('2027', $this->texte($regle), "{$locale} : année visible sur la ligne {$ligne}");
            $this->assertStringContainsString($statut, $this->texte($regle), "{$locale} : statut de publication sur la ligne {$ligne}");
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
        $payload = app(SimulationCodec::class)->encode(self::SCENARIO + ['exercice' => 2027]);

        foreach ([$payload, 'illisible'] as $valeur) {
            $response = $this->get('/calculateur?'.$parametre.'='.$valeur)->assertOk();

            $this->assertContains('noindex', $this->directivesRobots($response->getContent()), "?{$parametre}= : noindex");
            $response->assertHeader('Referrer-Policy', 'no-referrer');
        }
    }

    public function test_la_comparaison_a_et_b_n_est_pas_indexee(): void
    {
        $codec = app(SimulationCodec::class);
        $a = $codec->encode(self::SCENARIO + ['exercice' => 2027]);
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
}
