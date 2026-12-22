<?php

namespace Tests\Unit;

use App\Services\ExercicesFiscaux;
use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Frais professionnels (issues #238 et #282).
 *
 * Source : loi de finances n° 60-26, BO n° 7568 bis du 11 décembre 2026.
 * - Art. 7-I, CGI art. 59-I modifié (p. 9544) : A, 45 % plafonnés à 35 000 MAD
 *   par an pour les personnes hors catégorie C ; B abrogé ; C, personnel
 *   navigant maritime, non modélisé.
 * - Art. 7-IV-11 (p. 9567) : revenus acquis à compter du 1er janvier 2027.
 * - Art. 7-IV-6 (p. 9566) : l'art. 57-1° modifié (indemnités) ne s'applique
 *   qu'aux revenus acquis à compter du 1er janvier 2030.
 *
 * Conséquences testées :
 * - taux unique de 45 %, sans seuil de salaire, plafond canonique annuel de
 *   35 000 MAD, mensualisé à round(35 000 / 12, 2) = 2 916,67 MAD ;
 * - journaliste et artiste relèvent du A par une déclaration explicite du
 *   profil ; une catégorie non déclarée par le profil est refusée ;
 * - 2028 à 2031 restent non calculables.
 */
class FraisProfessionnelsTest extends TestCase
{
    private PayrollCalculatorService $moteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moteur = app(PayrollCalculatorService::class);
    }

    /**
     * Salaire de base seul : sans ancienneté ni prime, le SBI vaut le salaire.
     */
    private function calcul(float $salaire, int $exercice, string $categorie = 'commun', array $extra = []): array
    {
        return $this->moteur->calculer(array_merge([
            'salaire_base' => $salaire,
            'type_frais_pro' => $categorie,
            'exercice' => $exercice,
        ], $extra));
    }

    private function plafondMensuel2027(): float
    {
        return round(35000 / 12, 2);
    }

    /**
     * Prémisse des tests qui surchargent une seule clé du profil 2027 : le
     * profil réel doit être complet, sinon la surcharge fabriquerait un profil
     * partiel au lieu de tester une variante du profil livré.
     */
    private function assertProfil2027Complet(): void
    {
        $fraisPro = config('payroll.exercices.2027.frais_pro');

        $this->assertIsArray($fraisPro, 'Prémisse : profil 2027 paramétré avant toute surcharge.');
        foreach (['taux', 'plafond_annuel', 'categories', 'reference'] as $cle) {
            $this->assertArrayHasKey($cle, $fraisPro, "Prémisse : clé {$cle} du profil 2027.");
        }
    }

    // ------------------------------------------------------------------
    // Paramètres du profil
    // ------------------------------------------------------------------

    public function test_le_profil_2027_declare_le_taux_et_le_plafond_annuel_canonique(): void
    {
        $fraisPro = config('payroll.exercices.2027.frais_pro');

        $this->assertIsArray($fraisPro, '2027 : frais professionnels paramétrés (#282).');
        $this->assertSame(0.45, $fraisPro['taux']);
        $this->assertSame(35000, $fraisPro['plafond_annuel'], 'Le plafond annuel du texte est la seule source.');
        $this->assertArrayNotHasKey('plafond', $fraisPro, 'Aucun plafond mensuel recopié : il est dérivé.');
        $this->assertArrayNotHasKey('seuil_mensuel', $fraisPro, 'Aucun seuil de salaire.');
        $this->assertSame(['commun', 'journaliste', 'artiste'], $fraisPro['categories'], 'Catégories explicitement rattachées au A.');
        $this->assertStringContainsString('59-I-A', $fraisPro['reference']);
        $this->assertStringContainsString('BO n° 7568 bis', $fraisPro['reference']);
        $this->assertStringContainsString('60-26', $fraisPro['reference']);
    }

    public function test_les_exercices_2028_a_2031_restent_non_calculables(): void
    {
        foreach ([2028, 2029, 2030, 2031] as $annee) {
            $this->assertNull(config("payroll.exercices.{$annee}.frais_pro"), "{$annee} : hors périmètre #282");
            $this->assertFalse(app(ExercicesFiscaux::class)->calculable($annee), "{$annee} : non calculable");
        }
    }

    // ------------------------------------------------------------------
    // Régime commun
    // ------------------------------------------------------------------

    public function test_exemple_de_l_issue_10000_mad(): void
    {
        $r2027 = $this->calcul(10000, 2027);

        $this->assertSame(2916.67, $r2027['frais_pro'], '2027 : 45 % plafonnés.');
        $this->assertTrue($r2027['fp_plafonne']);
        $this->assertSame(0.45, $r2027['taux_fp']);
        $this->assertSame($this->plafondMensuel2027(), $r2027['plafond_fp']);
        $this->assertSame('commun_unique', $r2027['regime_fp']);
    }

    public function test_un_bas_salaire_deduit_45_sans_atteindre_le_plafond(): void
    {
        $r = $this->calcul(5000, 2027);

        $this->assertSame(2250.0, $r['frais_pro']);
        $this->assertFalse($r['fp_plafonne']);
    }

    public function test_aucun_seuil_de_salaire_en_2027(): void
    {
        foreach ([6500.0, 6500.01] as $salaire) {
            $r = $this->calcul($salaire, 2027);

            $this->assertSame('commun_unique', $r['regime_fp'], "{$salaire} : même régime quel que soit le salaire");
            $this->assertSame(0.45, $r['taux_fp'], "{$salaire} : taux unique");
            $this->assertSame($this->plafondMensuel2027(), $r['frais_pro'], "{$salaire} : 45 % dépassent déjà le plafond");
        }
    }

    public function test_sous_et_au_dela_du_plafond_2027(): void
    {
        $sous = $this->calcul(6000, 2027);
        $this->assertSame(2700.0, $sous['frais_pro']);
        $this->assertFalse($sous['fp_plafonne']);

        $dessus = $this->calcul(7000, 2027);
        $this->assertSame(2916.67, $dessus['frais_pro']);
        $this->assertTrue($dessus['fp_plafonne']);

        $eleve = $this->calcul(50000, 2027);
        $this->assertSame(2916.67, $eleve['frais_pro'], 'Plafond indépendant du niveau de salaire.');
    }

    /**
     * Voisins au centime du plafond mensuel : 45 % x SBI arrondi au centime
     * atteint 2 916,67 entre 6 481,48 et 6 481,49 MAD. Le moteur compare le
     * montant arrondi au plafond : l'égalité n'est pas un dépassement.
     *
     * @return array<string, array{float, float, bool}>
     */
    public static function voisinsDuPlafond(): array
    {
        return [
            '6 481,47 : un centime sous le plafond' => [6481.47, 2916.66, false],
            '6 481,48 : atteint le plafond' => [6481.48, 2916.67, false],
            '6 481,49 : arrondi égal au plafond' => [6481.49, 2916.67, false],
            '6 481,51 : dépasse, plafonné' => [6481.51, 2916.67, true],
        ];
    }

    #[DataProvider('voisinsDuPlafond')]
    public function test_voisins_au_centime_du_plafond_mensuel(float $salaire, float $fraisPro, bool $plafonne): void
    {
        $r = $this->calcul($salaire, 2027);

        $this->assertSame($salaire, $r['sbi'], 'Prémisse : le SBI vaut le salaire de base.');
        $this->assertSame($this->plafondMensuel2027(), $r['plafond_fp']);
        $this->assertSame($fraisPro, $r['frais_pro']);
        $this->assertSame($plafonne, $r['fp_plafonne']);
        $this->assertSame('commun_unique', $r['regime_fp']);
    }

    public function test_salaire_nul_en_2027(): void
    {
        $r = $this->calcul(0, 2027);

        $this->assertSame(0.0, $r['sbi']);
        $this->assertSame(0.0, $r['frais_pro']);
        $this->assertFalse($r['fp_plafonne']);
        $this->assertSame('commun_unique', $r['regime_fp']);
        $this->assertSame(0.0, $r['ir_net']);
        $this->assertSame(0.0, $r['salaire_net']);
    }

    public function test_le_plafond_mensuel_suit_le_plafond_annuel_configure(): void
    {
        $this->assertProfil2027Complet();
        config(['payroll.exercices.2027.frais_pro.plafond_annuel' => 24000]);

        $r = $this->calcul(10000, 2027);

        $this->assertSame(2000.0, $r['plafond_fp'], 'Plafond mensuel dérivé de la configuration, jamais codé en dur.');
        $this->assertSame(2000.0, $r['frais_pro']);
    }

    public function test_les_frais_professionnels_reduisent_l_assiette_ir_et_ne_sont_pas_verses(): void
    {
        $r2027 = $this->calcul(10000, 2027);

        $this->assertSame(round($r2027['snc'] - $r2027['frais_pro'], 2), $r2027['rni']);
        $this->assertSame(
            round($r2027['sbi'] - $r2027['cotisation_cnss'] - $r2027['cotisation_amo'] - $r2027['cotisation_cimr'] - $r2027['ir_net'] + $r2027['total_indemnites'] - $r2027['total_retenues'], 2),
            $r2027['salaire_net'],
            'Le net ne contient aucune somme de frais professionnels.',
        );
    }

    // ------------------------------------------------------------------
    // Catégories particulières
    // ------------------------------------------------------------------

    /**
     * 7 000 - 268,80 de CNSS - 158,20 d'AMO - 2 916,67 de frais = 3 656,33 de
     * RNI mensuel, 43 875,96 par an : sous le seuil exonéré de 60 000 MAD.
     */
    public function test_artiste_montants_et_calcul_inverse(): void
    {
        $bulletin = $this->calcul(7000, 2027, 'artiste');
        $this->assertSame(3656.33, $bulletin['rni']);
        $this->assertSame(0.0, $bulletin['ir_net']);
        $this->assertSame(6573.0, $bulletin['salaire_net']);

        $inverse = $this->moteur->resoudreDepuisNet([
            'net_cible' => 6573.0, 'type_frais_pro' => 'artiste', 'exercice' => 2027,
        ]);
        $this->assertTrue($inverse['resolution_net']['converge']);
        $this->assertEqualsWithDelta(7000, $inverse['input']['salaire_base'], 0.02);
    }

    /**
     * Art. 59-I-B abrogé : ces catégories relèvent du A en 2027,
     * parce que le profil 2027 les y rattache explicitement.
     */
    public function test_journaliste_et_artiste_relevent_du_regime_general_en_2027(): void
    {
        $commun = $this->calcul(5000, 2027);

        foreach (['journaliste', 'artiste'] as $categorie) {
            $r = $this->calcul(5000, 2027, $categorie);

            $this->assertSame('commun_unique', $r['regime_fp'], "{$categorie} : régime A");
            $this->assertSame(0.45, $r['taux_fp'], $categorie);
            $this->assertSame($commun['frais_pro'], $r['frais_pro'], $categorie);
            $this->assertSame($commun['salaire_net'], $r['salaire_net'], $categorie);
            $this->assertSame($categorie, $r['input']['type_frais_pro'], "{$categorie} : saisie conservée");
        }

        $this->assertSame(2916.67, $this->calcul(10000, 2027, 'journaliste')['frais_pro'], 'Plafond A appliqué au journaliste.');
    }

    public function test_une_categorie_non_rattachee_par_le_profil_est_refusee_sans_repli(): void
    {
        $this->assertProfil2027Complet();
        config(['payroll.exercices.2027.frais_pro.categories' => ['commun', 'journaliste']]);

        $message = __('ui.validation.category_not_supported', ['exercice' => 2027]);
        $this->assertNotSame('ui.validation.category_not_supported', $message, 'Message traduit attendu.');

        try {
            $this->calcul(5000, 2027, 'artiste');
            $this->fail('Une catégorie non rattachée au profil 2027 doit être refusée.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }

        try {
            $this->moteur->resoudreDepuisNet(['net_cible' => 8000, 'type_frais_pro' => 'artiste', 'exercice' => 2027]);
            $this->fail('Le solveur doit refuser la même catégorie.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertSame('commun_unique', $this->calcul(5000, 2027, 'journaliste')['regime_fp']);
    }

    // ------------------------------------------------------------------
    // Indemnités (art. 57-1° modifié seulement à compter de 2030)
    // ------------------------------------------------------------------

    public function test_les_indemnites_gardent_leurs_plafonds_de_simulation_en_2027(): void
    {
        $r = $this->calcul(10000, 2027, 'commun', ['indemnites' => [
            ['type' => 'transport', 'montant' => 700],
            ['type' => 'panier', 'montant' => 500],
            ['type' => 'representation', 'montant' => 300],
        ]]);

        // Transport plafonné à 500 MAD ; panier et représentation sous plafond.
        $this->assertSame(1300.0, $r['total_indemnites']);
        $this->assertSame(200.0, $r['excedent_indemnites']);
    }

    // ------------------------------------------------------------------
    // Net vers brut
    // ------------------------------------------------------------------

    public function test_le_solveur_applique_les_frais_professionnels_de_l_exercice_demande(): void
    {
        $r = $this->moteur->resoudreDepuisNet(['net_cible' => 8000, 'type_frais_pro' => 'commun', 'exercice' => 2027]);

        $this->assertTrue($r['resolution_net']['converge']);
        $this->assertSame(2027, $r['exercice']);
        $this->assertSame('commun_unique', $r['regime_fp']);
        $this->assertSame(0.45, $r['taux_fp']);
        $this->assertEqualsWithDelta(8000, $r['salaire_net'], 0.01);

        $recalcul = $this->calcul($r['input']['salaire_base'], 2027);
        $this->assertSame($r['salaire_net'], $recalcul['salaire_net']);
        $this->assertSame($r['frais_pro'], $recalcul['frais_pro']);
    }
}
