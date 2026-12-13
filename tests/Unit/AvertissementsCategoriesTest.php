<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use Tests\TestCase;

/**
 * Coût employeur incomplet (#208), côté moteur :
 *
 * - chaque avertissement reçoit à la source une catégorie réservée au rendu
 *   web (réglementaire, hypothèse, vérification), alignée index par index sur
 *   la liste publique `avertissements`, qui reste inchangée ;
 * - `champs_employeur_inconnus` couvre aussi les drapeaux du formulaire web,
 *   sans doublon quand drapeau et null visent le même champ ;
 * - sansDonneesWeb() retire la catégorie et rien d'autre.
 *
 * Saisies synthétiques. Aucun taux n'est recalculé : seules la présence, la
 * position et la catégorie des messages sont vérifiées.
 */
class AvertissementsCategoriesTest extends TestCase
{
    private const R = PayrollCalculatorService::AVERTISSEMENT_REGLEMENTAIRE;

    private const H = PayrollCalculatorService::AVERTISSEMENT_HYPOTHESE;

    private const V = PayrollCalculatorService::AVERTISSEMENT_VERIFICATION;

    private const CLE = PayrollCalculatorService::CLE_CATEGORIES_AVERTISSEMENTS;

    /**
     * Déclenche tous les avertissements de calculer() : indemnité au-delà du
     * plafond, AMO personnalisée, base sous le SMIG, deux taux CIMR au-delà du
     * plafond, personnes à charge, épargne retraite au-delà du plafond de
     * déduction, coût employeur partiel et net négatif.
     */
    private const SAISIE_TOUS_AVERTISSEMENTS = [
        'salaire_base' => 3000,
        'type_frais_pro' => 'commun',
        'amo_taux_salarie_personnalise' => 1,
        'amo_taux_salarie' => 0,
        'cimr_taux' => 60,
        'cimr_taux_employeur' => 55,
        'nb_enfants' => 7,
        'conjoint_charge' => 1,
        'retraite_complementaire_mensuel' => 2000,
        'rc_mode' => 'paie',
        'mutuelle_patronale_inconnu' => 1,
        'retenues_imposees_ir' => 50000,
        'indemnites' => [['type' => 'transport', 'montant' => 800]],
    ];

    private function moteur(): PayrollCalculatorService
    {
        return app(PayrollCalculatorService::class);
    }

    public function test_each_warning_is_classified_at_the_source_in_emission_order(): void
    {
        app()->setLocale('fr');
        $resultat = $this->moteur()->calculer(self::SAISIE_TOUS_AVERTISSEMENTS);

        $this->assertSame(
            [self::R, self::H, self::R, self::R, self::R, self::R, self::V, self::R, self::H, self::V],
            $resultat[self::CLE],
            'Indemnite, AMO, SMIG, CIMR salarie, CIMR employeur, charges de famille, cumul, retraite, cout partiel, net negatif.'
        );
        $this->assertCount(count($resultat['avertissements']), $resultat[self::CLE]);
        $this->assertTrue(array_is_list($resultat[self::CLE]));

        // Alignement : le message de coût partiel porte la catégorie hypothèse.
        $this->assertSame(__('ui.result.warning_partial_employer_cost'), $resultat['avertissements'][8]);
    }

    public function test_fiscal_year_cap_and_retirement_limit_keep_their_categories(): void
    {
        app()->setLocale('fr');
        $saisie = [
            'salaire_base' => 20000,
            'type_frais_pro' => 'commun',
            'nb_enfants' => 7,
            'cimr_taux' => 6,
            'mutuelle_patronale_inconnu' => 1,
            'retenues_imposees_ir' => 50000,
        ];

        $historique = $this->moteur()->calculer($saisie + ['exercice' => 2026]);
        $nouveau = $this->moteur()->calculer($saisie + ['exercice' => 2027]);

        $this->assertSame([self::R, self::H, self::V], $historique[self::CLE]);
        $this->assertSame([self::R, self::H, self::V, self::V], $nouveau[self::CLE]);
        $this->assertCount(count($historique[self::CLE]), $historique['avertissements']);
        $this->assertCount(count($nouveau[self::CLE]), $nouveau['avertissements']);

        $this->assertStringContainsString('300,00', $historique['avertissements'][0]);
        $this->assertStringContainsString('350,00', $nouveau['avertissements'][0]);
        $this->assertSame(__('ui.result.warning_partial_employer_cost'), $nouveau['avertissements'][1]);
        $this->assertSame(__('ui.result.warning_retirement_rules_not_modelled', [
            'exercice' => '2027',
            'reference' => config('payroll.exercices.2027.limites_non_modelisees.retraite'),
        ]), $nouveau['avertissements'][2]);
        $this->assertStringContainsString('Net à payer négatif', $nouveau['avertissements'][3]);
    }

    public function test_classification_does_not_depend_on_the_locale(): void
    {
        $categories = [];
        foreach (array_keys(config('app.supported_locales')) as $locale) {
            app()->setLocale($locale);
            $categories[$locale] = $this->moteur()->calculer(self::SAISIE_TOUS_AVERTISSEMENTS)[self::CLE];
        }

        $this->assertCount(1, array_unique(array_map('json_encode', $categories)), json_encode($categories));
    }

    public function test_a_result_without_warning_has_an_empty_category_list(): void
    {
        $resultat = $this->moteur()->calculer(['salaire_base' => 10000, 'type_frais_pro' => 'commun']);

        $this->assertSame([], $resultat['avertissements']);
        $this->assertSame([], $resultat[self::CLE]);
    }

    public function test_net_to_gross_resolution_warning_is_a_check_aligned_with_the_public_list(): void
    {
        $resultat = $this->moteur()->resoudreDepuisNet([
            'net_cible' => 100,
            'type_frais_pro' => 'commun',
            'indemnites' => [['type' => 'transport', 'montant' => 500]],
        ]);

        $this->assertNotEmpty($resultat['avertissements']);
        $this->assertCount(count($resultat['avertissements']), $resultat[self::CLE]);
        $this->assertSame(self::V, $resultat[self::CLE][array_key_last($resultat[self::CLE])]);
        $this->assertSame(__('ui.result.warning_net_already_reached'), end($resultat['avertissements']));
    }

    public function test_web_flags_feed_the_unknown_field_list_without_duplicates(): void
    {
        $resultat = $this->moteur()->calculer([
            'salaire_base' => 10000,
            'type_frais_pro' => 'commun',
            'mutuelle_patronale' => null,
            'mutuelle_patronale_inconnu' => 1,
            'assurance_at_taux_inconnu' => '1',
            'rc_part_employeur' => 500,
            'cimr_taux_employeur_inconnu' => 0,
        ]);

        $this->assertTrue($resultat['mutuelle_patronale_inconnue']);
        $this->assertTrue($resultat['assurance_at_inconnue']);
        $this->assertFalse($resultat['rc_part_employeur_inconnu']);
        $this->assertFalse($resultat['cimr_taux_employeur_inconnu']);
        $this->assertTrue($resultat['cout_employeur_partiel']);
        $this->assertEqualsCanonicalizing(['mutuelle_patronale', 'assurance_at_taux'], $resultat['champs_employeur_inconnus']);
        $this->assertSame(
            count($resultat['champs_employeur_inconnus']),
            count(array_unique($resultat['champs_employeur_inconnus'])),
        );
    }

    public function test_api_projection_only_drops_the_web_category(): void
    {
        $resultat = $this->moteur()->calculer(self::SAISIE_TOUS_AVERTISSEMENTS);
        $api = PayrollCalculatorService::sansDonneesWeb($resultat);

        $this->assertArrayNotHasKey(self::CLE, $api);
        unset($resultat[self::CLE]);
        $this->assertSame($resultat, $api);
    }
}
