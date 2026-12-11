<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Réduction pour charges de famille par exercice (issue #349).
 *
 * CGI art. 74-I tel que modifié par la loi de finances n° 60-26 (texte adopté
 * en deuxième lecture le 7 décembre 2026, folio 15 du PDF transmis ; date
 * d'effet art. 7-IV-14, folio 37) : 700 MAD par an et par personne à charge,
 * plafond 4 200 MAD par an, pour les revenus acquis à compter du 1er janvier
 * 2027. Historique 2026 : 600 MAD et 3 600 MAD par an (50 et 300 MAD/mois).
 *
 * Contrat attendu du moteur (calculer avec exercice explicite) :
 * - la réduction est déterminée sur l'année, min(personnes x 700, 4 200), puis
 *   mensualisée une seule fois (÷ nb_mois, arrondi au centime). Elle n'est
 *   jamais obtenue en multipliant un montant individuel déjà arrondi
 *   (58,33 MAD) : 3 personnes donnent 175,00 et non 174,99 ;
 * - elle s'impute sur l'IR après le barème : ir_mensuel_brut ne bouge pas, et
 *   l'IR final est borné à zéro ;
 * - l'exercice 2026 explicite reste strictement inchangé.
 *
 * Oracle : montants légaux annuels du texte (700 et 4 200 MAD), pas la
 * configuration, pour que le test échoue si la configuration est fausse.
 * Données synthétiques uniquement. L'admissibilité des personnes (art. 74-II)
 * n'est pas jugée ici.
 *
 * Statut attendu au prochain run : ROUGE pour tout cas 2027 avec au moins une
 * personne à charge (le moteur applique 50 MAD/mois et 300 MAD/mois quel que
 * soit l'exercice) ; VERT pour les gardes 2026 et le cas sans personne.
 */
class ChargesFamille2027Test extends TestCase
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

    /**
     * Cas d'acceptation de l'issue : 20 000 MAD brut, commun, 2 / 6 / 7
     * personnes. 2027 : 116,67 / 350,00 / 350,00 ; 2026 : 100,00 / 300,00 /
     * 300,00.
     *
     * @return array<string, array{int, bool, float, float}>
     */
    public static function acceptation(): array
    {
        return [
            '2 personnes' => [1, true, 116.67, 100.0],
            '6 personnes' => [5, true, 350.0, 300.0],
            '7 personnes' => [6, true, 350.0, 300.0],
        ];
    }

    #[DataProvider('acceptation')]
    public function test_cas_d_acceptation_20000_par_exercice(int $enfants, bool $conjoint, float $attendu2027, float $attendu2026): void
    {
        $r2027 = $this->calculer(2027, self::BASE_IR_OBSERVABLE, $enfants, $conjoint);
        $r2026 = $this->calculer(2026, self::BASE_IR_OBSERVABLE, $enfants, $conjoint);

        $this->assertSame($attendu2027, $r2027['charges_famille'], '2027 : CGI 74-I modifié.');
        $this->assertSame($attendu2026, $r2026['charges_famille'], '2026 : historique inchangé.');
        $this->assertSame(2026, $r2026['exercice']);
    }

    public function test_l_exercice_2026_reste_identique_a_la_saisie_historique_sans_exercice(): void
    {
        foreach ([[0, false], [1, true], [5, true], [6, true]] as [$enfants, $conjoint]) {
            $explicite = $this->calculer(2026, self::BASE_IR_OBSERVABLE, $enfants, $conjoint);
            $historique = $this->moteur->calculer([
                'salaire_base' => self::BASE_IR_OBSERVABLE,
                'type_frais_pro' => 'commun',
                'nb_enfants' => $enfants,
                'conjoint_charge' => $conjoint ? 1 : 0,
            ]);

            // Le moteur appelé sans exercice reste le repli historique 2026 :
            // un ancien lien ou une ancienne saisie ne change pas de résultat.
            $sansInput = fn (array $r): array => array_diff_key($r, ['input' => true]);
            $this->assertSame($sansInput($explicite), $sansInput($historique), "2026 explicite = repli historique ({$enfants} enfants)");
        }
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
        // 6 personnes : avec l'ancien plafond (300 MAD/mois), cet IR brut
        // laisserait un IR positif ; le plafond 2027 (350 MAD/mois) l'annule.
        $resultat = $this->calculer(2027, 11000.0, 5, true);

        $this->assertGreaterThan(300.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 au-dessus de l\'ancien plafond à 11 000.');
        $this->assertLessThan(350.0, $resultat['ir_mensuel_brut'], 'Prémisse : IR brut 2027 sous le plafond 2027 à 11 000.');

        $this->assertSame(6, $resultat['nb_personnes']);
        $this->assertSame(350.0, $resultat['charges_famille']);
        $this->assertSame(0.0, $resultat['ir_net']);
    }

    public function test_l_avertissement_de_plafond_cite_le_plafond_de_l_exercice(): void
    {
        $r2027 = $this->calculer(2027, self::BASE_IR_OBSERVABLE, 6, true);
        $r2026 = $this->calculer(2026, self::BASE_IR_OBSERVABLE, 6, true);

        $this->assertContains(
            __('ui.result.warning_dependents_cap', ['nombre' => '7', 'max' => '6', 'plafond' => '350,00']),
            $r2027['avertissements'],
            '2027 : plafond mensuel 350,00 MAD (4 200 MAD/an).',
        );
        $this->assertContains(
            __('ui.result.warning_dependents_cap', ['nombre' => '7', 'max' => '6', 'plafond' => '300,00']),
            $r2026['avertissements'],
            '2026 : plafond mensuel historique 300,00 MAD.',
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

    public function test_aller_retour_net_vers_brut_2026_inchange(): void
    {
        $aller = $this->calculer(2026, self::BASE_IR_OBSERVABLE, 1, true);

        $retour = $this->moteur->resoudreDepuisNet([
            'net_cible' => $aller['salaire_net'],
            'type_frais_pro' => 'commun',
            'nb_enfants' => 1,
            'conjoint_charge' => 1,
            'exercice' => 2026,
        ]);

        $this->assertTrue($retour['resolution_net']['converge']);
        $this->assertSame(100.0, $retour['charges_famille']);
        $this->assertEqualsWithDelta(self::BASE_IR_OBSERVABLE, (float) $retour['input']['salaire_base'], 1.0);
    }
}
