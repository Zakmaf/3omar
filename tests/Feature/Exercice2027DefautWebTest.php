<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Exercice d'une nouvelle simulation web et reproductibilité des liens déjà
 * émis (décision du propriétaire, issues #349 et #297).
 *
 * Contrat attendu, en FR, EN, AR et ES :
 * - un formulaire neuf (/calculateur sans paramètre) présélectionne 2027 ;
 * - un lien partagé déjà émis SANS exercice (?s=) reste une simulation 2026 :
 *   le formulaire prérempli présélectionne 2026, jamais le nouveau défaut, pour
 *   qu'une nouvelle soumission ne change pas le résultat en silence ;
 * - une comparaison d'anciens liens sans exercice reste 2026 de part et
 *   d'autre ;
 * - la page de gain ouverte depuis un ancien lien sans exercice garde une
 *   source 2026 ;
 * - un résultat 2027 soumis depuis le formulaire affiche la réduction 2027
 *   (116,67 MAD pour 2 personnes à 20 000 MAD) et conserve l'exercice dans
 *   son lien de partage.
 *
 * Le défaut se lit dans le HTML rendu. Tranche GREEN : le formulaire ne
 * propose plus de liste d'années ; l'exercice est un champ caché à année fixe,
 * affiché en clair (data-exercice-formulaire), avec un bandeau d'archive et un
 * lien de retour vers une simulation 2027 pour un lien 2026. Données
 * synthétiques uniquement.
 */
class Exercice2027DefautWebTest extends TestCase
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

    private function estArchive(string $html): bool
    {
        return $this->xpath($html)->query('//*[@data-exercice-archive-banner]')->length === 1;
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
        $this->assertFalse($this->estArchive($html), "{$locale} : pas de bandeau d'archive");
        $this->assertStringNotContainsString('value="2026"', $html, "{$locale} : 2026 n'est pas proposé à une simulation neuve");

        // Les années de trajectoire ne sont pas des choix de simulation.
        foreach ([2028, 2029, 2030, 2031] as $annee) {
            $this->assertSame(0, $this->xpath($html)->query('//*[@name="exercice"][@value="'.$annee.'"]')->length, "{$locale} : {$annee} non proposé");
        }
        $this->assertSame(1, $this->xpath($html)->query('//a[@data-trajectoire-lien][contains(@href, "#trajectoire-ir")]')->length, "{$locale} : lien vers la trajectoire");
    }

    #[DataProvider('locales')]
    public function test_un_ancien_lien_sans_exercice_reste_2026_dans_le_formulaire(string $locale): void
    {
        $lien = $this->codec->encode(self::SCENARIO);

        $html = $this->withSession(['locale' => $locale])->get('/calculateur?s='.$lien)->assertOk()->getContent();

        $this->assertSame('2026', $this->exerciceSelectionne($html, $locale), "{$locale} : lien historique, jamais le nouveau défaut");
        $this->assertTrue($this->estArchive($html), "{$locale} : bandeau d'archive");
        $this->assertStringContainsString(e(trans('ui.fiscal_year.archive_banner', ['exercice' => 2026, 'nouvel' => 2027], $locale)), $html, "{$locale} : texte du bandeau");

        // Retour vers une simulation 2027 de la même saisie, exercice explicite.
        $retour = $this->xpath($html)->query('//a[@data-nouvelle-simulation]');
        $this->assertSame(1, $retour->length, "{$locale} : lien de retour vers 2027");
        parse_str((string) parse_url($retour->item(0)->getAttribute('href'), PHP_URL_QUERY), $requete);
        $saisie = $this->codec->decode($requete['s'] ?? null);
        $this->assertNotNull($saisie, "{$locale} : lien de retour décodable");
        $this->assertEquals(2027, $saisie['exercice'] ?? null, "{$locale} : retour en 2027 explicite");
        $this->assertEquals(20000, $saisie['salaire_base'] ?? null, "{$locale} : même saisie");
    }

    public function test_un_lien_2026_explicite_reposte_2026_et_reste_2026(): void
    {
        $lien = $this->codec->encode(self::SCENARIO + ['exercice' => 2026]);
        $html = $this->get('/calculateur?s='.$lien)->assertOk()->getContent();
        $this->assertSame('2026', $this->exerciceSelectionne($html, '2026 explicite'));

        // Repost de l'archive telle qu'affichée : résultat 2026, lien réémis en 2026.
        $response = $this->post('/calculateur/calculer', self::SCENARIO + ['exercice' => '2026'])->assertOk();
        $this->assertSame(['2026'], $this->exercicesAppliques($response->getContent()));
        $this->assertEquals(2026, $this->codec->decode($response->viewData('share_payload'))['exercice'] ?? null);
    }

    public function test_un_post_sans_exercice_est_une_nouvelle_simulation_2027_partagee_en_2027(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO)->assertOk();

        $this->assertSame(['2027'], $this->exercicesAppliques($response->getContent()));
        $this->assertEquals(2027, $this->codec->decode($response->viewData('share_payload'))['exercice'] ?? null, 'Le lien émis porte 2027.');
    }

    public function test_une_erreur_de_validation_conserve_l_exercice_d_archive(): void
    {
        foreach (self::LOCALES as $locale) {
            $html = $this->withSession(['locale' => $locale])
                ->followingRedirects()
                ->from('/calculateur')
                ->post('/calculateur/calculer', ['mode' => 'gross_to_net', 'salaire_base' => '', 'type_frais_pro' => 'commun', 'exercice' => '2026'])
                ->assertOk()
                ->getContent();

            $this->assertSame('2026', $this->exerciceSelectionne($html, $locale), "{$locale} : archive conservée après erreur");
            $this->assertTrue($this->estArchive($html), "{$locale} : bandeau conservé");
        }
    }

    public function test_une_erreur_en_net_cible_conserve_2027(): void
    {
        $html = $this->followingRedirects()
            ->from('/calculateur')
            ->post('/calculateur/calculer', ['mode' => 'net_to_gross', 'net_cible' => '', 'type_frais_pro' => 'commun'])
            ->assertOk()
            ->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, 'net cible'));
        $this->assertFalse($this->estArchive($html));
    }

    /**
     * Exercice renvoyé non calculable (2028) ou inconnu : refus affiché, la
     * prochaine soumission annoncée en 2027, jamais 2026 en silence.
     */
    public function test_un_exercice_refuse_annonce_2027_et_jamais_2026(): void
    {
        foreach (['2028', '1999'] as $refuse) {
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

    public function test_une_comparaison_reemet_des_liens_portant_l_exercice_de_chaque_scenario(): void
    {
        $a = $this->codec->encode(self::SCENARIO);
        $b = $this->codec->encode(self::SCENARIO + ['exercice' => 2027]);

        $response = $this->get('/calculateur/comparer?a='.$a.'&b='.$b)->assertOk();

        $this->assertEquals(2026, $this->codec->decode($response->viewData('payload_a'))['exercice'] ?? null, 'A sans exercice : archive 2026 épinglée.');
        $this->assertEquals(2027, $this->codec->decode($response->viewData('payload_b'))['exercice'] ?? null);
        $this->assertSame(['2026', '2027'], $this->exercicesAppliques($response->getContent()));
    }

    public function test_un_scenario_a_memorise_sans_exercice_reste_2026_face_a_un_b_neuf(): void
    {
        $a = $this->codec->encode(self::SCENARIO);

        $response = $this->post('/calculateur/calculer', self::SCENARIO + ['comparer_a' => $a])->assertOk();

        $this->assertSame(['2026', '2027'], $this->exercicesAppliques($response->getContent()));
    }

    /**
     * Net cible 2027 convergent : jamais résolu en 2026 ; la page résultat
     * propose une comparaison à partir du brut déjà résolu en 2027 (saisie
     * brute, exercice 2027, sans net cible).
     */
    public function test_un_net_cible_2027_convergent_propose_une_comparaison_a_brut_fige(): void
    {
        $response = $this->post('/calculateur/calculer', [
            'mode' => 'net_to_gross', 'net_cible' => 12000, 'type_frais_pro' => 'commun', 'nb_enfants' => 1,
        ])->assertOk();

        $this->assertSame('ui.gain2027.net_source_2027_refused', $response->viewData('gain2027_refus'));
        $payload = $response->viewData('gain2027_brut_fige');
        $this->assertNotNull($payload, 'Comparaison à brut figé proposée.');
        $this->assertSame(1, $this->xpath($response->getContent())->query('//a[@data-gain2027-brut-fige]')->length);

        $saisie = $this->codec->decode($payload);
        $this->assertNotNull($saisie);
        $this->assertSame('gross_to_net', $saisie['mode']);
        $this->assertEquals(2027, $saisie['exercice']);
        $this->assertArrayNotHasKey('net_cible', $saisie, 'Aucune cible réinterprétée.');
        $this->assertEqualsWithDelta((float) $response->viewData('r')['input']['salaire_base'], (float) $saisie['salaire_base'], 0.000001, 'Brut résolu en 2027, figé.');
        $this->assertEquals(1, $saisie['nb_enfants'], 'Autres entrées conservées.');

        $page = $this->get('/calculateur/gain-2027?s='.$payload)->assertOk()->getContent();
        $this->assertSame('2027', $this->xpath($page)->query('//*[@data-gain2027-page]')->item(0)->getAttribute('data-source-exercice'));
    }

    public function test_un_net_cible_2027_non_atteint_ne_propose_aucune_comparaison(): void
    {
        $response = $this->post('/calculateur/calculer', [
            'mode' => 'net_to_gross', 'net_cible' => 9000000, 'type_frais_pro' => 'commun',
        ])->assertOk();

        $this->assertFalse($response->viewData('r')['resolution_net']['converge'], 'Prémisse : cible hors de portée.');
        $this->assertNull($response->viewData('gain2027_brut_fige'));
        $this->assertSame(0, $this->xpath($response->getContent())->query('//a[@data-gain2027-brut-fige] | //a[@data-gain2027-cta]')->length);
    }

    public function test_un_profil_pret_a_l_emploi_est_une_nouvelle_simulation_2027(): void
    {
        $html = $this->get('/calculateur?profil=standard')->assertOk()->getContent();

        $this->assertSame('2027', $this->exerciceSelectionne($html, 'profil'));
        $this->assertFalse($this->estArchive($html));
    }

    public function test_une_comparaison_d_anciens_liens_sans_exercice_reste_2026(): void
    {
        $a = $this->codec->encode(self::SCENARIO);
        $b = $this->codec->encode(array_merge(self::SCENARIO, ['nb_enfants' => 2]));

        $response = $this->get('/calculateur/comparer?a='.$a.'&b='.$b)->assertOk();

        $this->assertSame(['2026', '2026'], $this->exercicesAppliques($response->getContent()));
        $this->assertSame(100.0, $response->viewData('b')['charges_famille'], 'Réduction 2026 historique conservée.');
    }

    public function test_la_page_de_gain_d_un_ancien_lien_sans_exercice_garde_une_source_2026(): void
    {
        $lien = $this->codec->encode(self::SCENARIO);

        $html = $this->get('/calculateur/gain-2027?s='.$lien)->assertOk()->getContent();
        $page = $this->xpath($html)->query('//*[@data-gain2027-page]');

        $this->assertSame(1, $page->length);
        $this->assertSame('2026', $page->item(0)->getAttribute('data-source-exercice'));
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
