<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Exercice appliqué sur le web et liens déjà émis (décision du propriétaire du
 * 22 décembre 2026, issue #297), en FR, EN, AR et ES :
 * - formulaire neuf, profil prêt à l'emploi ou POST sans exercice : 2027 ;
 * - lien partagé sans exercice ou sous un exercice retiré : même saisie,
 *   recalculée sous 2027, avec un avis ; jamais les montants d'origine en
 *   silence ;
 * - comparaison : même règle pour chaque scénario, avis unique ;
 * - ancienne page de comparaison entre exercices : redirigée vers le
 *   calculateur avec la même saisie.
 * Le défaut se lit dans le HTML rendu. Données synthétiques uniquement.
 */
class ExerciceParDefautWebTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const SCENARIO = ['mode' => 'gross_to_net', 'salaire_base' => 20000, 'type_frais_pro' => 'commun'];

    private SimulationCodec $codec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->codec = app(SimulationCodec::class);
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

    /**
     * Exercice porté par le formulaire (#349) : plus de liste d'années, une
     * seule année fixe, envoyée par un champ caché et affichée en clair.
     */
    private function exerciceSelectionne(string $html, string $contexte): ?string
    {
        $xpath = $this->xpath($html);
        $this->assertSame(0, $xpath->query('//select[@name="exercice"]')->length, "{$contexte} : aucune liste d'années");

        $champs = $xpath->query('//input[@type="hidden"][@name="exercice"]');
        $this->assertSame(1, $champs->length, "{$contexte} : un seul champ exercice");

        $groupe = $xpath->query('//*[@data-exercice-formulaire]');
        $this->assertSame(1, $groupe->length, "{$contexte} : année affichée");
        $this->assertSame($champs->item(0)->getAttribute('value'), $groupe->item(0)->getAttribute('data-exercice-formulaire'), "{$contexte} : année affichée = année envoyée");

        return $champs->item(0)->getAttribute('value');
    }

    /** Texte de l'avis de recalcul, ou null s'il n'est pas affiché. */
    private function avisRecalcul(string $html): ?string
    {
        $avis = $this->xpath($html)->query('//*[@data-simulation-recalculee]');
        $this->assertLessThanOrEqual(1, $avis->length, 'Un seul avis.');

        return $avis->length === 0 ? null : trim(preg_replace('/\s+/u', ' ', $avis->item(0)->textContent));
    }

    /**
     * @return list<string>
     */
    private function exercicesAppliques(string $html): array
    {
        $annees = [];
        foreach ($this->xpath($html)->query('//*[@data-fiscal-year]') as $bloc) {
            $annees[] = $bloc->getAttribute('data-fiscal-year');
        }

        return $annees;
    }

    #[DataProvider('locales')]
    public function test_un_formulaire_neuf_preselectionne_2027(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/calculateur')->assertOk()->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, $locale), "{$locale} : nouvelle simulation en 2027");
        $this->assertNull($this->avisRecalcul($html), "{$locale} : aucun avis sur un formulaire neuf");

        // Les années de trajectoire ne sont pas des choix de simulation.
        foreach ([2028, 2029, 2030, 2031] as $annee) {
            $this->assertSame(0, $this->xpath($html)->query('//*[@name="exercice"][@value="'.$annee.'"]')->length, "{$locale} : {$annee} non proposé");
        }
        $this->assertSame(1, $this->xpath($html)->query('//a[@data-trajectoire-lien][contains(@href, "#trajectoire-ir")]')->length, "{$locale} : lien vers la trajectoire");
    }

    #[DataProvider('locales')]
    public function test_un_ancien_lien_est_repris_en_2027_avec_un_avis(string $locale): void
    {
        foreach ([[], ['exercice' => null], ['exercice' => 2026], ['exercice' => '2026']] as $exercice) {
            $lien = $this->codec->encode(self::SCENARIO + $exercice);
            $html = $this->withSession(['locale' => $locale])->get('/calculateur?s='.$lien)->assertOk()->getContent();

            $this->assertSame('2027', $this->exerciceSelectionne($html, $locale), "{$locale} : règles applicables");
            $this->assertSame(trans('ui.calculator.share_recalculated', ['exercice' => 2027], $locale), $this->avisRecalcul($html), "{$locale} : avis traduit");
            $this->assertStringContainsString('value="20000"', $html, "{$locale} : même saisie");
        }
    }

    public function test_un_lien_2027_est_repris_sans_avis(): void
    {
        $html = $this->get('/calculateur?s='.$this->codec->encode(self::SCENARIO + ['exercice' => 2027]))->assertOk()->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, 'lien 2027'));
        $this->assertNull($this->avisRecalcul($html));
    }

    public function test_un_ancien_lien_illisible_n_affiche_pas_d_avis_de_recalcul(): void
    {
        $lien = $this->codec->encode(array_merge(self::SCENARIO, ['type_frais_pro' => 'inconnu']));

        $this->assertNull($this->avisRecalcul($this->get('/calculateur?s='.$lien)->assertOk()->getContent()));
    }

    public function test_un_post_sans_exercice_est_une_nouvelle_simulation_2027_partagee_en_2027(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO)->assertOk();

        $this->assertSame(['2027'], $this->exercicesAppliques($response->getContent()));
        $this->assertEquals(2027, $this->codec->decode($response->viewData('share_payload'))['exercice'] ?? null, 'Le lien émis porte 2027.');
    }

    public function test_une_erreur_en_net_cible_conserve_2027(): void
    {
        $html = $this->followingRedirects()
            ->from('/calculateur')
            ->post('/calculateur/calculer', ['mode' => 'net_to_gross', 'net_cible' => '', 'type_frais_pro' => 'commun'])
            ->assertOk()
            ->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, 'net cible'));
    }

    /**
     * Exercice renvoyé non calculable (2028), retiré (2026, onglet resté ouvert)
     * ou inconnu : refus affiché, la prochaine soumission annoncée en 2027.
     */
    public function test_un_exercice_refuse_annonce_la_prochaine_soumission_en_2027(): void
    {
        foreach (['2028', '2026', '1999'] as $refuse) {
            $html = $this->followingRedirects()
                ->from('/calculateur')
                ->post('/calculateur/calculer', self::SCENARIO + ['exercice' => $refuse])
                ->assertOk()
                ->getContent();

            $this->assertSame('2027', $this->exerciceSelectionne($html, $refuse));
            $message = $this->xpath($html)->query('//*[@id="exerciceUnsupported"]');
            $this->assertSame(1, $message->length, "{$refuse} : message du refus");
            $this->assertStringContainsString(trans('ui.fiscal_year.unsupported_next', ['exercice' => 2027]), $message->item(0)->textContent);
        }
    }

    public function test_une_valeur_malformee_reste_refusee(): void
    {
        $this->post('/calculateur/calculer', self::SCENARIO + ['exercice' => 'abc'])->assertRedirect();
        $this->postJson('/api/v1/simuler/brut-vers-net', ['salaire_base' => 20000, 'type_frais_pro' => 'commun', 'exercice' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('exercice');
    }

    #[DataProvider('locales')]
    public function test_une_comparaison_d_anciens_liens_est_recalculee_en_2027_avec_un_avis(string $locale): void
    {
        $ancien = $this->codec->encode(self::SCENARIO);
        $retire = $this->codec->encode(self::SCENARIO + ['exercice' => 2026, 'nb_enfants' => 2]);
        $actuel = $this->codec->encode(self::SCENARIO + ['exercice' => 2027]);

        foreach ([[$ancien, $actuel], [$actuel, $retire], [$ancien, $retire]] as [$a, $b]) {
            $response = $this->withSession(['locale' => $locale])->get('/calculateur/comparer?a='.$a.'&b='.$b)->assertOk();

            $this->assertSame(['2027', '2027'], $this->exercicesAppliques($response->getContent()));
            $this->assertSame(trans('ui.comparison.recalculated', ['exercice' => 2027], $locale), $this->avisRecalcul($response->getContent()));
            foreach (['payload_a', 'payload_b'] as $payload) {
                $this->assertEquals(2027, $this->codec->decode($response->viewData($payload))['exercice'] ?? null, 'Lien réémis en 2027.');
                $this->assertFalse($this->codec->estRecalcule($response->viewData($payload)), 'Lien réémis : plus aucun avis.');
            }
        }

        $response = $this->get('/calculateur/comparer?a='.$actuel.'&b='.$actuel)->assertOk();
        $this->assertNull($this->avisRecalcul($response->getContent()));
    }

    public function test_un_scenario_a_memorise_sans_exercice_est_recalcule_face_a_un_b_neuf(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO + ['comparer_a' => $this->codec->encode(self::SCENARIO)])->assertOk();

        $this->assertSame(['2027', '2027'], $this->exercicesAppliques($response->getContent()));
        $this->assertNotNull($this->avisRecalcul($response->getContent()));
    }

    public function test_l_ancienne_page_de_comparaison_entre_exercices_redirige_vers_le_calculateur(): void
    {
        $lien = $this->codec->encode(self::SCENARIO);

        $this->get('/calculateur/gain-2027?s='.$lien)
            ->assertRedirect(route('calculator.index', ['s' => $lien]))
            ->assertHeader('Referrer-Policy', 'no-referrer');
        foreach (['', '?s=', '?s[]=x'] as $requete) {
            $this->get('/calculateur/gain-2027'.$requete)->assertRedirect(route('calculator.index'));
        }
    }

    public function test_un_profil_pret_a_l_emploi_est_une_nouvelle_simulation_2027(): void
    {
        $html = $this->get('/calculateur?profil=standard')->assertOk()->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, 'profil'));
        $this->assertNull($this->avisRecalcul($html));
    }

    public function test_un_resultat_2027_soumis_applique_la_reduction_2027_et_garde_l_exercice(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO + [
            'exercice' => '2027',
            'nb_enfants' => 1,
            'conjoint_charge' => 1,
        ])->assertOk();

        $this->assertSame(['2027'], $this->exercicesAppliques($response->getContent()));
        $this->assertSame(116.67, $response->viewData('r')['charges_famille']);

        $partage = $this->codec->decode($response->viewData('share_payload'));
        $this->assertNotNull($partage);
        $this->assertEquals(2027, $partage['exercice'] ?? null, 'Le lien émis porte l\'exercice explicite.');
    }
}
