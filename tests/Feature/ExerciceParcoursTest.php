<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Propagation de l'exercice fiscal dans les parcours utilisateur (issues #281,
 * #349).
 *
 * Contrat attendu, en FR, EN, AR et ES :
 * - formulaire : aucune liste d'années ; une seule année fixe, envoyée par un
 *   champ caché name="exercice" et affichée en clair avec le statut de son
 *   profil (data-exercice-formulaire, data-exercice-statut). Formulaire neuf :
 *   2027. Lien ou saisie renvoyée d'un exercice calculable : cet exercice,
 *   conservé ; s'il s'agit de l'archive 2026, un bandeau d'archive. Exercice
 *   renvoyé non calculable ou inconnu : message traduit, prochaine soumission
 *   annoncée en 2027, jamais 2026 en silence ;
 * - résultat et comparaison : chaque scénario porte un bloc de provenance
 *   marqué data-fiscal-year et data-fiscal-status, qui affiche le libellé
 *   traduit du statut, le texte source lu dans config/payroll.php, la date
 *   d'effet distincte du statut, et la réserve propre au statut (projet ou
 *   texte adopté), jamais pour le profil en vigueur ;
 * - Fiabilité : un bloc par exercice déclaré avec les mêmes marqueurs ; pour un
 *   texte adopté, la date d'adoption dans <time datetime> et la réserve.
 *
 * Les scénarios « fixture » utilisent une CONFIGURATION SYNTHETIQUE DE TEST :
 * les frais professionnels du profil 2027 reçoivent une copie technique des
 * valeurs 2026 dont le seuil mensuel est volontairement modifié (7 777), pour
 * prouver que la vue lit le profil appliqué. Ce n'est pas un profil légal et
 * la configuration de production n'est pas modifiée.
 */
class ExerciceParcoursTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const SCENARIO = ['mode' => 'gross_to_net', 'salaire_base' => 10000, 'type_frais_pro' => 'commun'];

    private const CLES = [
        'ui.fiscal_year.label',
        'ui.fiscal_year.status_en_vigueur',
        'ui.fiscal_year.status_adopte',
        'ui.fiscal_year.status_projet',
        'ui.fiscal_year.project_reserve',
        'ui.fiscal_year.adopted_reserve',
        'ui.fiscal_year.effective_date',
        'ui.fiscal_year.source_adopted_on',
        'ui.fiscal_year.archive_banner',
        'ui.fiscal_year.archive_new_simulation',
        'ui.fiscal_year.unsupported_next',
        'ui.fiscal_year.retirement_limit_2027',
        'ui.trajectory.title',
        'ui.trajectory.jump_link',
    ];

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

    private function fixtureTechnique2027(): void
    {
        $fraisPro = config('payroll.frais_pro');
        $fraisPro['seuil_mensuel'] = 7777;
        config(['payroll.exercices.2027.frais_pro' => $fraisPro]);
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

    private function libelleStatut(string $statut, string $locale): string
    {
        return trans("ui.fiscal_year.status_{$statut}", [], $locale);
    }

    private function reserve(string $statut, string $locale): ?string
    {
        return match ($statut) {
            'projet' => trans('ui.fiscal_year.project_reserve', [], $locale),
            'adopte' => trans('ui.fiscal_year.adopted_reserve', [], $locale),
            default => null,
        };
    }

    /**
     * @return list<\DOMElement>
     */
    private function blocsProvenance(string $html): array
    {
        return iterator_to_array($this->xpath($html)->query('//*[@data-fiscal-year]'));
    }

    private function assertBlocProvenance(\DOMElement $bloc, int $exercice, string $locale): void
    {
        $profil = config("payroll.exercices.{$exercice}");
        $texte = $this->texte($bloc);
        $xpath = new \DOMXPath($bloc->ownerDocument);

        $this->assertSame((string) $exercice, $bloc->getAttribute('data-fiscal-year'), "{$locale} : exercice appliqué");
        $this->assertSame($profil['statut'], $bloc->getAttribute('data-fiscal-status'), "{$locale} : statut du profil");
        $this->assertStringContainsString($this->libelleStatut($profil['statut'], $locale), $texte, "{$locale} : libellé du statut");
        $this->assertStringContainsString($profil['source']['texte'], $texte, "{$locale} : texte source");

        // Les réserves des autres statuts ne s'affichent jamais.
        foreach (['projet', 'adopte'] as $statut) {
            if ($statut === $profil['statut']) {
                $this->assertStringContainsString($this->reserve($statut, $locale), $texte, "{$locale} : réserve {$statut}");
            } else {
                $this->assertStringNotContainsString($this->reserve($statut, $locale), $texte, "{$locale} : pas de réserve {$statut} ({$exercice})");
            }
        }

        // Date d'effet distincte du statut de la source.
        $effet = $xpath->query('.//*[@data-fiscal-effective-date]', $bloc);
        if ($profil['date_effet_projetee'] !== null) {
            $this->assertSame(1, $effet->length, "{$locale} : date d'effet ({$exercice})");
            $this->assertStringContainsString(trans('ui.fiscal_year.effective_date', [], $locale), $this->texte($effet->item(0)));
            $this->assertSame(1, $xpath->query('.//time[@datetime="'.$profil['date_effet_projetee'].'"]', $effet->item(0))->length);
        } else {
            $this->assertSame(0, $effet->length, "{$locale} : aucune date d'effet pour l'archive");
        }

        // Le lien vers le texte source s'ouvre dans un nouvel onglet sans
        // transmettre l'URL de la page, qui peut porter des payloads de
        // simulation non chiffrés (comparaison).
        if (! empty($profil['source']['url'])) {
            $liens = $xpath->query('.//a[@href="'.$profil['source']['url'].'"]', $bloc);
            $this->assertSame(1, $liens->length, "{$locale} : lien vers le texte source ({$exercice})");

            $lien = $liens->item(0);
            $rel = preg_split('/\s+/', trim($lien->getAttribute('rel')));
            $this->assertSame('_blank', $lien->getAttribute('target'), "{$locale} : source ouverte dans un nouvel onglet");
            $this->assertContains('noopener', $rel, "{$locale} : rel noopener sur la source ({$exercice})");
            $this->assertContains('noreferrer', $rel, "{$locale} : rel noreferrer sur la source ({$exercice})");
        }
    }

    private function assertComposantsCompiles(string $html, string $contexte): void
    {
        $this->assertStringNotContainsString('<x-', $html, "{$contexte} : balise de composant Blade non compilée");
    }

    /**
     * Exercice porté par le formulaire : champ caché unique, année affichée.
     */
    private function exerciceFormulaire(string $html, string $contexte): \DOMElement
    {
        $xpath = $this->xpath($html);

        $this->assertSame(0, $xpath->query('//select[@name="exercice"]')->length, "{$contexte} : aucune liste d'années");
        $champs = $xpath->query('//input[@type="hidden"][@name="exercice"]');
        $this->assertSame(1, $champs->length, "{$contexte} : un seul champ exercice");

        $groupes = $xpath->query('//*[@data-exercice-formulaire]');
        $this->assertSame(1, $groupes->length, "{$contexte} : année affichée");
        $this->assertSame($champs->item(0)->getAttribute('value'), $groupes->item(0)->getAttribute('data-exercice-formulaire'), "{$contexte} : année affichée = année envoyée");

        return $groupes->item(0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function exercicesRefuses(): array
    {
        $cas = [];
        foreach (self::LOCALES as $locale) {
            $cas["2028 trajectoire {$locale}"] = ['2028', $locale];
            $cas["1999 inconnu {$locale}"] = ['1999', $locale];
        }

        return $cas;
    }

    private function messageRefusAttendu(string $exercice, string $locale): string
    {
        if ($exercice === '1999') {
            return trans('validation.min.numeric', [
                'attribute' => trans('validation.attributes.exercice', [], $locale),
                'min' => min(array_keys(config('payroll.exercices'))),
            ], $locale);
        }

        return trans('ui.validation.exercise_not_calculable', ['exercice' => (int) $exercice], $locale);
    }

    // ------------------------------------------------------------------
    // Catalogues
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_les_libelles_de_provenance_existent_dans_chaque_langue(string $locale): void
    {
        foreach (self::CLES as $cle) {
            $this->assertNotSame($cle, trans($cle, [], $locale), "{$locale} : clé {$cle} absente du catalogue");
        }
    }

    // ------------------------------------------------------------------
    // Formulaire
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_le_formulaire_neuf_porte_2027_fixe_avec_son_statut(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/calculateur')->assertOk()->getContent();
        $groupe = $this->exerciceFormulaire($html, $locale);

        $this->assertSame('2027', $groupe->getAttribute('data-exercice-formulaire'));
        $this->assertSame(config('payroll.exercices.2027.statut'), $groupe->getAttribute('data-exercice-statut'));
        $this->assertSame('0', $groupe->getAttribute('data-exercice-archive'));
        $this->assertStringContainsString($this->libelleStatut('adopte', $locale), $this->texte($groupe), "{$locale} : statut affiché");
        $this->assertStringContainsString(trans('ui.fiscal_year.retirement_limit_2027', [], $locale), $this->texte($this->xpath($html)->query('//*[@data-limite-retraite]')->item(0)), "{$locale} : limite retraite 2027 affichée");
    }

    #[DataProvider('locales')]
    public function test_un_lien_2026_reste_une_archive_avec_bandeau_et_retour_2027(string $locale): void
    {
        foreach ([self::SCENARIO, self::SCENARIO + ['exercice' => 2026]] as $saisie) {
            $html = $this->withSession(['locale' => $locale])
                ->get('/calculateur?s='.$this->codec->encode($saisie))
                ->assertOk()
                ->getContent();

            $groupe = $this->exerciceFormulaire($html, $locale);
            $this->assertSame('2026', $groupe->getAttribute('data-exercice-formulaire'), "{$locale} : archive conservée");
            $this->assertSame('1', $groupe->getAttribute('data-exercice-archive'));
            $this->assertSame(1, $this->xpath($html)->query('//*[@data-exercice-archive-banner]')->length, "{$locale} : bandeau d'archive");
            $this->assertSame(1, $this->xpath($html)->query('//a[@data-nouvelle-simulation]')->length, "{$locale} : retour vers 2027");
            $this->assertSame(0, $this->xpath($html)->query('//*[@data-limite-retraite]')->length, "{$locale} : pas de limite 2027 sur l'archive");
        }
    }

    public function test_un_lien_2027_n_est_pas_une_archive(): void
    {
        $this->fixtureTechnique2027();
        $html = $this->get('/calculateur?s='.$this->codec->encode(self::SCENARIO + ['exercice' => 2027]))->assertOk()->getContent();

        $groupe = $this->exerciceFormulaire($html, 'lien 2027');
        $this->assertSame('2027', $groupe->getAttribute('data-exercice-formulaire'));
        $this->assertSame(0, $this->xpath($html)->query('//*[@data-exercice-archive-banner]')->length);
    }

    public function test_une_saisie_renvoyee_par_la_validation_conserve_l_exercice(): void
    {
        foreach (['2026', '2027'] as $exercice) {
            $html = $this->followingRedirects()
                ->from('/calculateur')
                ->post('/calculateur/calculer', ['mode' => 'gross_to_net', 'salaire_base' => '', 'type_frais_pro' => 'commun', 'exercice' => $exercice])
                ->assertOk()
                ->getContent();

            $this->assertSame($exercice, $this->exerciceFormulaire($html, "retour {$exercice}")->getAttribute('data-exercice-formulaire'));
        }
    }

    /**
     * Retour de validation pour un exercice non calculable (2028, trajectoire
     * seule) ou inconnu (1999) : jamais 2026 en silence ; message traduit et
     * prochaine soumission annoncée explicitement en 2027.
     */
    #[DataProvider('exercicesRefuses')]
    public function test_un_exercice_refuse_renvoye_par_la_validation_n_est_pas_remplace_par_2026(string $exercice, string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])
            ->followingRedirects()
            ->from('/calculateur')
            ->post('/calculateur/calculer', self::SCENARIO + ['exercice' => $exercice])
            ->assertOk()
            ->getContent();

        $contexte = "{$locale} / {$exercice}";
        $groupe = $this->exerciceFormulaire($html, $contexte);
        $this->assertSame('2027', $groupe->getAttribute('data-exercice-formulaire'), "{$contexte} : prochaine soumission en 2027, jamais 2026");

        $xpath = $this->xpath($html);
        $retour = $xpath->query('//*[@id="exerciceUnsupported"]');
        $this->assertSame(1, $retour->length, "{$contexte} : message d'erreur du champ exercice");
        $this->assertStringContainsString('exerciceUnsupported', $xpath->query('//*[@id="exerciceResume"]')->item(0)->getAttribute('aria-describedby'), "{$contexte} : message relié");
        $this->assertStringContainsString($this->messageRefusAttendu($exercice, $locale), $this->texte($retour->item(0)), "{$contexte} : message explicite traduit");
        $this->assertStringContainsString(trans('ui.fiscal_year.unsupported_next', ['exercice' => 2027], $locale), $this->texte($retour->item(0)));
    }

    // ------------------------------------------------------------------
    // Résultat
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_le_resultat_affiche_l_exercice_le_statut_et_la_source(string $locale): void
    {
        foreach ([[self::SCENARIO, 2027], [self::SCENARIO + ['exercice' => '2026'], 2026], [self::SCENARIO + ['exercice' => '2027'], 2027]] as [$saisie, $attendu]) {
            $html = $this->withSession(['locale' => $locale])
                ->post('/calculateur/calculer', $saisie)
                ->assertOk()
                ->getContent();

            $this->assertComposantsCompiles($html, "{$locale} : résultat");
            $blocs = $this->blocsProvenance($html);
            $this->assertCount(1, $blocs, "{$locale} : un bloc de provenance sur la page résultat");
            $this->assertBlocProvenance($blocs[0], $attendu, $locale);
            $this->assertSame(1, $this->xpath($html)->query('//a[@data-trajectoire-lien]')->length, "{$locale} : lien vers la trajectoire");
        }
    }

    public function test_le_resultat_conserve_l_exercice_dans_le_lien_de_partage(): void
    {
        foreach (['2026', '2027'] as $exercice) {
            $response = $this->post('/calculateur/calculer', self::SCENARIO + ['exercice' => $exercice])->assertOk();
            $decode = $this->codec->decode($response->viewData('share_payload'));

            $this->assertNotNull($decode);
            $this->assertEquals((int) $exercice, $decode['exercice'] ?? null);
        }
    }

    #[DataProvider('locales')]
    public function test_un_resultat_2027_lit_les_parametres_de_son_profil(string $locale): void
    {
        $this->fixtureTechnique2027();

        $html = $this->withSession(['locale' => $locale])
            ->post('/calculateur/calculer', ['mode' => 'gross_to_net', 'salaire_base' => 5000, 'type_frais_pro' => 'commun', 'exercice' => '2027'])
            ->assertOk()
            ->getContent();

        $this->assertComposantsCompiles($html, "{$locale} : résultat 2027");
        $blocs = $this->blocsProvenance($html);
        $this->assertCount(1, $blocs);
        $this->assertBlocProvenance($blocs[0], 2027, $locale);

        if ($locale === 'fr') {
            $this->assertStringContainsString('7 777', $html);
        }
    }

    // ------------------------------------------------------------------
    // Comparaison
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_absence_et_2026_explicite_se_comparent_sans_ecart_fictif(string $locale): void
    {
        $a = $this->codec->encode(self::SCENARIO);
        $b = $this->codec->encode(self::SCENARIO + ['exercice' => 2026]);

        $html = $this->withSession(['locale' => $locale])
            ->get('/calculateur/comparer?a='.$a.'&b='.$b)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(e(trans('ui.comparison.inputs_identical', [], $locale)), $html, "{$locale} : entrées identiques");
        $this->assertStringNotContainsString(e(trans('ui.comparison.inputs_advanced_diff', [], $locale)), $html, "{$locale} : aucun écart caché");

        $this->assertComposantsCompiles($html, "{$locale} : comparaison");
        $blocs = $this->blocsProvenance($html);
        $this->assertCount(2, $blocs);
        foreach ($blocs as $bloc) {
            $this->assertBlocProvenance($bloc, 2026, $locale);
        }
    }

    #[DataProvider('locales')]
    public function test_une_comparaison_2026_et_2027_montre_les_deux_provenances(string $locale): void
    {
        $a = $this->codec->encode(self::SCENARIO + ['exercice' => 2026]);
        $b = $this->codec->encode(self::SCENARIO + ['exercice' => 2027]);

        $html = $this->withSession(['locale' => $locale])
            ->get('/calculateur/comparer?a='.$a.'&b='.$b)
            ->assertOk()
            ->getContent();

        $this->assertComposantsCompiles($html, "{$locale} : comparaison 2026 / 2027");
        $blocs = $this->blocsProvenance($html);
        $this->assertCount(2, $blocs);
        $this->assertBlocProvenance($blocs[0], 2026, $locale);
        $this->assertBlocProvenance($blocs[1], 2027, $locale);
    }

    // ------------------------------------------------------------------
    // Fiabilité
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_la_fiabilite_distingue_le_profil_en_vigueur_des_textes_adoptes(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $this->assertComposantsCompiles($html, "{$locale} : Fiabilité");
        $xpath = $this->xpath($html);

        foreach (config('payroll.exercices') as $annee => $profil) {
            $blocs = $xpath->query('//*[@id="trust-fiscal-years"]//*[@data-fiscal-year="'.$annee.'"]');
            $this->assertSame(1, $blocs->length, "{$locale} : un bloc pour l'exercice {$annee}");

            $bloc = $blocs->item(0);
            $this->assertBlocProvenance($bloc, $annee, $locale);

            $dateSource = $profil['source']['date_adoption'] ?? $profil['source']['date_publication'] ?? null;
            if ($dateSource !== null) {
                $this->assertGreaterThan(0, $xpath->query('.//time[@datetime="'.$dateSource.'"]', $bloc)->length, "{$locale} : date du texte source ({$annee})");
            }
        }

        // Aucun faux numéro ou date de Bulletin officiel.
        $this->assertNull(config('payroll.exercices.2027.source.bulletin_officiel'));
        $this->assertSame(1, $xpath->query('//*[@data-limite-retraite]')->length, "{$locale} : limite retraite 2027 sur la page publique");
    }
}
