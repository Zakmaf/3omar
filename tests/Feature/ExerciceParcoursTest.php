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
 *   profil (data-exercice-formulaire, data-exercice-statut). Exercice renvoyé
 *   non calculable ou inconnu : message traduit, prochaine soumission annoncée
 *   en 2027 ;
 * - résultat et comparaison : chaque scénario porte un bloc de provenance
 *   marqué data-fiscal-year et data-fiscal-status, qui affiche le libellé
 *   traduit du statut, le texte source lu dans config/payroll.php, sa date de
 *   publication et la date d'effet, et la réserve propre au statut (projet ou
 *   texte adopté), jamais pour une loi publiée ;
 * - Fiabilité : un bloc par exercice déclaré avec les mêmes marqueurs.
 */
class ExerciceParcoursTest extends TestCase
{
    private const LOCALES = ['fr', 'en', 'ar', 'es'];

    private const SCENARIO = ['mode' => 'gross_to_net', 'salaire_base' => 10000, 'type_frais_pro' => 'commun'];

    private const CLES = [
        'ui.fiscal_year.label',
        'ui.fiscal_year.status_publie',
        'ui.fiscal_year.status_adopte',
        'ui.fiscal_year.status_projet',
        'ui.fiscal_year.project_reserve',
        'ui.fiscal_year.adopted_reserve',
        'ui.fiscal_year.effective_date',
        'ui.fiscal_year.source_adopted_on',
        'ui.fiscal_year.source_published_on',
        'ui.calculator.share_recalculated',
        'ui.comparison.recalculated',
        'ui.fiscal_year.unsupported_next',
        'ui.fiscal_year.retirement_limit',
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
        $this->assertStringContainsString('01/01/2027', $this->texte($groupe), "{$locale} : date d'effet affichée");
        $this->assertStringContainsString($this->libelleStatut('publie', $locale), $this->texte($groupe), "{$locale} : statut affiché");
        $this->assertStringContainsString(trans('ui.fiscal_year.retirement_limit', [], $locale), $this->texte($this->xpath($html)->query('//*[@data-limite-retraite]')->item(0)), "{$locale} : limite retraite 2027 affichée");
    }

    #[DataProvider('locales')]
    public function test_la_fiabilite_affiche_la_limite_retraite_traduite(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $note = $this->xpath($html)->query('//*[@id="trust-fiscal-years"]//*[@data-limite-retraite]')->item(0);

        $this->assertNotNull($note, "{$locale} : note présente");
        $this->assertStringContainsString(trans('ui.fiscal_year.retirement_limit', [], $locale), $this->texte($note), "{$locale} : note traduite");
    }

    /**
     * Retour de validation pour un exercice non calculable (2028, trajectoire
     * seule) ou inconnu (1999) : message traduit et
     * prochaine soumission annoncée explicitement en 2027.
     */
    #[DataProvider('exercicesRefuses')]
    public function test_un_exercice_refuse_renvoye_par_la_validation_est_annonce(string $exercice, string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])
            ->followingRedirects()
            ->from('/calculateur')
            ->post('/calculateur/calculer', self::SCENARIO + ['exercice' => $exercice])
            ->assertOk()
            ->getContent();

        $contexte = "{$locale} / {$exercice}";
        $groupe = $this->exerciceFormulaire($html, $contexte);
        $this->assertSame('2027', $groupe->getAttribute('data-exercice-formulaire'), "{$contexte} : prochaine soumission en 2027");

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
        foreach ([self::SCENARIO, self::SCENARIO + ['exercice' => '2027']] as $saisie) {
            $html = $this->withSession(['locale' => $locale])
                ->post('/calculateur/calculer', $saisie)
                ->assertOk()
                ->getContent();

            $this->assertComposantsCompiles($html, "{$locale} : résultat");
            $blocs = $this->blocsProvenance($html);
            $this->assertCount(1, $blocs, "{$locale} : un bloc de provenance sur la page résultat");
            $this->assertBlocProvenance($blocs[0], 2027, $locale);
            $this->assertSame(1, $this->xpath($html)->query('//a[@data-trajectoire-lien]')->length, "{$locale} : lien vers la trajectoire");
        }
    }

    public function test_le_resultat_conserve_l_exercice_dans_le_lien_de_partage(): void
    {
        $response = $this->post('/calculateur/calculer', self::SCENARIO + ['exercice' => '2027'])->assertOk();
        $decode = $this->codec->decode($response->viewData('share_payload'));

        $this->assertNotNull($decode);
        $this->assertEquals(2027, $decode['exercice'] ?? null);
    }

    // ------------------------------------------------------------------
    // Comparaison
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_absence_et_2027_explicite_se_comparent_sans_ecart_fictif(string $locale): void
    {
        $a = $this->codec->encode(self::SCENARIO);
        $b = $this->codec->encode(self::SCENARIO + ['exercice' => 2027]);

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
            $this->assertBlocProvenance($bloc, 2027, $locale);
        }
    }

    // ------------------------------------------------------------------
    // Fiabilité
    // ------------------------------------------------------------------

    #[DataProvider('locales')]
    public function test_la_fiabilite_decrit_chaque_exercice_declare(string $locale): void
    {
        $html = $this->withSession(['locale' => $locale])->get('/fiabilite')->assertOk()->getContent();
        $this->assertComposantsCompiles($html, "{$locale} : Fiabilité");
        $xpath = $this->xpath($html);

        foreach (config('payroll.exercices') as $annee => $profil) {
            $blocs = $xpath->query('//*[@id="trust-fiscal-years"]//*[@data-fiscal-year="'.$annee.'"]');
            $this->assertSame(1, $blocs->length, "{$locale} : un bloc pour l'exercice {$annee}");

            $bloc = $blocs->item(0);
            $this->assertBlocProvenance($bloc, $annee, $locale);

            $this->assertSame(1, $xpath->query('.//time[@datetime="'.$profil['source']['date_publication'].'"]', $bloc)->length, "{$locale} : date de publication ({$annee})");
        }

        $this->assertSame(1, $xpath->query('//*[@data-limite-retraite]')->length, "{$locale} : limite retraite 2027 sur la page publique");
    }
}
