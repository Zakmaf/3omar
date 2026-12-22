<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Réduction pour charges de famille (issues #273 et #349).
 *
 * CGI art. 74-I modifié par la loi de finances n° 60-26 (BO n° 7568 bis,
 * p. 9545 ; effet art. 7-IV-14, p. 9567) : 700 MAD par an et par personne à
 * charge, plafond 4 200 MAD par an, pour les revenus acquis à compter du
 * 1er janvier 2027.
 *
 * Contrat du moteur :
 * - la réduction est déterminée sur l'année, min(personnes x 700, 4 200), puis
 *   mensualisée une seule fois (÷ nb_mois, arrondi au centime). Elle n'est
 *   jamais obtenue en multipliant un montant individuel déjà arrondi
 *   (58,33 MAD) : 3 personnes donnent 175,00 et non 174,99 ;
 * - elle s'impute sur l'IR après le barème : ir_mensuel_brut ne bouge pas, et
 *   l'IR final est borné à zéro ;
 * - au-delà de six personnes, un avertissement signale le plafond.
 *
 * Oracle : montants légaux annuels du texte (700 et 4 200 MAD), pas la
 * configuration, pour que le test échoue si la configuration est fausse.
 * Données synthétiques uniquement. L'admissibilité des personnes (art. 74-II)
 * n'est pas jugée ici.
 */
class ChargesFamilleTest extends TestCase
{
    /** Base dont l'IR mensuel brut 2027 dépasse largement 350 MAD. */
    private const BASE_IR_OBSERVABLE = 20000.0;

    /** Montants légaux annuels 2027 (CGI 74-I modifié). */
    private const PAR_PERSONNE_ANNUEL_2027 = 700.0;

    private const PLAFOND_ANNUEL_2027 = 4200.0;

    private PayrollCalculatorService $moteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moteur = app(PayrollCalculatorService::class);
    }

    private function calculer(int $exercice, float $base, int $nbEnfants, bool $conjoint): array
    {
        return $this->moteur->calculer([
            'salaire_base' => $base,
            'type_frais_pro' => 'commun',
            'nb_enfants' => $nbEnfants,
            'conjoint_charge' => $conjoint ? 1 : 0,
            'exercice' => $exercice,
        ]);
    }

    private function reductionMensuelle2027(int $personnes): float
    {
        return round(min($personnes * self::PAR_PERSONNE_ANNUEL_2027, self::PLAFOND_ANNUEL_2027) / 12, 2);
    }

    /**
     * Libellé, enfants, conjoint, personnes, réduction mensuelle attendue.
     * Les montants « piège » (3 et 5 personnes) diffèrent d'un centime ou plus
     * d'une multiplication de 58,33.
     *
     * @return array<string, array{int, bool, int, float}>
     */
    public static function cas2027(): array
    {
        return [
            'aucune personne' => [0, false, 0, 0.0],
            'conjoint seul' => [0, true, 1, 58.33],
            'deux enfants' => [2, false, 2, 116.67],
            'conjoint et un enfant' => [1, true, 2, 116.67],
            'trois personnes, pas 3 x 58,33' => [2, true, 3, 175.0],
            'quatre enfants' => [4, false, 4, 233.33],
            'cinq personnes, pas 5 x 58,33' => [4, true, 5, 291.67],
            'au plafond, six enfants' => [6, false, 6, 350.0],
            'au plafond atteint par le conjoint' => [5, true, 6, 350.0],
            'sept personnes, plafond' => [6, true, 7, 350.0],
            'huit enfants, plafond' => [8, false, 8, 350.0],
        ];
    }

    #[DataProvider('cas2027')]
    public function test_la_reduction_2027_est_annuelle_puis_mensualisee(int $enfants, bool $conjoint, int $personnes, float $attendu): void
    {
        $this->assertSame($attendu, $this->reductionMensuelle2027($personnes), 'Oracle cohérent avec 700 / 4 200 MAD par an.');

        $sansPersonne = $this->calculer(2027, self::BASE_IR_OBSERVABLE, 0, false);
        $resultat = $this->calculer(2027, self::BASE_IR_OBSERVABLE, $enfants, $conjoint);

        $this->assertSame(2027, $resultat['exercice']);
        $this->assertGreaterThan(350.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 supérieur à la réduction maximale.');
        $this->assertSame($personnes, $resultat['nb_personnes']);
        $this->assertCount($personnes > 6 ? 1 : 0, $resultat['avertissements'], 'Le plafond couvre six personnes.');
        $this->assertSame($attendu, $resultat['charges_famille'], 'Réduction mensuelle 2027 issue du montant annuel.');

        // Imputation sur l'impôt, jamais sur l'assiette.
        $this->assertSame($sansPersonne['ir_mensuel_brut'], $resultat['ir_mensuel_brut']);
        $this->assertSame($sansPersonne['rni_annuel_net'], $resultat['rni_annuel_net']);
        $this->assertSame(round($resultat['ir_mensuel_brut'] - $attendu, 2), $resultat['ir_net']);
        $this->assertSame(round($sansPersonne['salaire_net'] + $attendu, 2), $resultat['salaire_net'], 'Le net gagne exactement la réduction.');

        // Ni le coût employeur ni les cotisations ne dépendent de la réduction.
        $this->assertSame($sansPersonne['cout_total_employeur'], $resultat['cout_total_employeur']);
        $this->assertSame($sansPersonne['total_sociales'], $resultat['total_sociales']);
    }

    public function test_l_ir_final_2027_est_borne_a_zero_quand_la_reduction_depasse_l_ir_brut(): void
    {
        $resultat = $this->calculer(2027, 8500.0, 1, false);

        $this->assertGreaterThan(0.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 positif à 8 500.');
        $this->assertLessThan(58.33, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 inférieur à la réduction d\'une personne.');

        $this->assertSame(58.33, $resultat['charges_famille']);
        $this->assertSame(0.0, $resultat['ir_net'], 'IR final borné à zéro, jamais négatif.');
        $this->assertSame(
            round($resultat['sbi'] - $resultat['cotisation_cnss'] - $resultat['cotisation_amo'] - $resultat['cotisation_cimr'], 2),
            $resultat['salaire_net'],
            'Un IR nul ne rend rien au salarié.',
        );
    }

    public function test_un_ir_brut_2027_entre_300_et_350_est_annule_par_le_plafond_2027(): void
    {
        // 6 personnes : l'IR brut est positif mais inférieur au plafond mensuel
        // de 350 MAD, donc annulé.
        $resultat = $this->calculer(2027, 11000.0, 5, true);

        $this->assertGreaterThan(300.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 de cinq personnes dépassé à 11 000.');
        $this->assertLessThan(350.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 sous le plafond 2027 à 11 000.');

        $this->assertSame(6, $resultat['nb_personnes']);
        $this->assertSame(350.0, $resultat['charges_famille']);
        $this->assertSame(0.0, $resultat['ir_net']);
    }

    public function test_l_avertissement_de_plafond_cite_le_plafond_de_l_exercice(): void
    {
        $r2027 = $this->calculer(2027, self::BASE_IR_OBSERVABLE, 6, true);

        $this->assertContains(
            __('ui.result.warning_dependents_cap', ['nombre' => '7', 'max' => '6', 'plafond' => '350,00']),
            $r2027['avertissements'],
            '2027 : plafond mensuel 350,00 MAD (4 200 MAD/an).',
        );
    }

    /**
     * Aller-retour : un net obtenu en 2027 avec personnes à charge, résolu en
     * net vers brut sous 2027, retrouve le brut et la réduction 2027.
     */
    public function test_aller_retour_net_vers_brut_2027_avec_personnes_a_charge(): void
    {
        $aller = $this->calculer(2027, self::BASE_IR_OBSERVABLE, 1, true);
        $this->assertSame(116.67, $aller['charges_famille'], 'Aller : réduction 2027.');

        $retour = $this->moteur->resoudreDepuisNet([
            'net_cible' => $aller['salaire_net'],
            'type_frais_pro' => 'commun',
            'nb_enfants' => 1,
            'conjoint_charge' => 1,
            'exercice' => 2027,
        ]);

        $this->assertTrue($retour['resolution_net']['converge']);
        $this->assertSame(2027, $retour['exercice']);
        $this->assertSame(116.67, $retour['charges_famille'], 'Retour : même réduction 2027.');
        $this->assertEqualsWithDelta($aller['salaire_net'], $retour['salaire_net'], 0.01);
        $this->assertEqualsWithDelta(self::BASE_IR_OBSERVABLE, (float) $retour['input']['salaire_base'], 1.0, 'Brut retrouvé.');
    }
}
