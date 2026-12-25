<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Indemnités, avantages en nature et aides ponctuelles (#158, #127, #54) : la
 * base IR, la base sociale et les espèces versées sont contrôlées séparément.
 * Cas fictifs des audits du 12 décembre 2026.
 */
class IndemnitesTraitementsTest extends TestCase
{
    private function calculer(array $indemnites, array $saisie = []): array
    {
        $lignes = [];
        foreach ($indemnites as $type => $montant) {
            $lignes[] = ['type' => $type, 'montant' => $montant];
        }

        return app(PayrollCalculatorService::class)->calculer($saisie + [
            'type_frais_pro' => 'commun', 'salaire_base' => 8000, 'indemnites' => $lignes,
        ]);
    }

    /**
     * SMIG horaire 17,92 : outillage social 7 x 17,92 = 125,44 ; salissure
     * sociale 14 x 17,92 = 250,88 ; panier 2 x 17,92 = 35,84 par jour.
     *
     * @return array<string, array{string, float, float, float}> type, montant, ajout IR, ajout social
     */
    public static function plafonds(): array
    {
        return [
            'transport au plafond' => ['transport', 500, 0, 0],
            'transport au-dessus' => ['transport', 500.01, 0.01, 0.01],
            'transport hors zone urbaine au plafond' => ['transport_hors_urbain', 750, 0, 0],
            'transport hors zone urbaine au-dessus' => ['transport_hors_urbain', 800, 50, 50],
            'panier au plafond' => ['panier', 931.84, 0, 0],
            'panier au-dessus' => ['panier', 931.85, 0.01, 0.01],
            'représentation au plafond' => ['representation', 800, 0, 0],
            'représentation au-dessus' => ['representation', 900, 100, 100],
            'outillage sous les deux plafonds' => ['outillage', 100, 0, 0],
            'outillage entre les deux plafonds' => ['outillage', 125.44, 25.44, 0],
            'outillage au-dessus' => ['outillage', 200, 100, 74.56],
            'salissure sous les deux plafonds' => ['salissure', 210, 0, 0],
            'salissure entre les deux plafonds' => ['salissure', 250.88, 40.88, 0],
            'salissure au-dessus' => ['salissure', 300, 90, 49.12],
            'logement versé, aucune exonération' => ['logement', 600, 600, 600],
            'logement fourni, aucune exonération' => ['logement_nature', 600, 600, 600],
            'voiture de fonction, aucune exonération' => ['voiture_fonction', 600, 600, 600],
        ];
    }

    #[DataProvider('plafonds')]
    public function test_chaque_regime_a_son_plafond(string $type, float $montant, float $ajoutIr, float $ajoutSocial): void
    {
        $r = $this->calculer([$type => $montant]);

        $this->assertSame([round(8000 + $ajoutIr, 2), round(8000 + $ajoutSocial, 2)], [$r['sbi'], $r['assiette_sociale']]);
        $this->assertSame([round($ajoutIr, 2), round($ajoutSocial, 2)], [$r['excedent_indemnites'], $r['excedent_indemnites_social']]);
        $this->assertSame($ajoutIr > 0, $r['detail_indemnites'][0]['depasse']);
        $this->assertCount($ajoutIr > 0 || $ajoutSocial > 0 ? 1 : 0, $r['avertissements']);
    }

    /** 20 titres de 40 MAD : 800 admis à l'IR, 716,80 au social, aucun virement. */
    public function test_les_titres_restaurant_suivent_deux_plafonds_et_ne_sont_pas_verses(): void
    {
        $sans = $this->calculer([], ['jours_travailles' => 20]);
        $avec = $this->calculer(['titres_restaurant' => 800], ['jours_travailles' => 20]);

        $this->assertSame(8000.0, $avec['sbi']);
        $this->assertSame(8083.2, $avec['assiette_sociale']);
        $this->assertSame(800.0, $avec['total_avantages_nature']);
        // Seule l'AMO bouge : la CNSS est déjà au plafond de 6 000 MAD.
        $this->assertSame(round($sans['cotisation_amo'] + 1.88, 2), $avec['cotisation_amo']);
        $this->assertLessThan($sans['salaire_net'], $avec['salaire_net']);
        $this->assertSame(round($sans['salaire_brut_total'] + 800, 2), $avec['salaire_brut_total']);
    }

    /** 26 jours x 40 = 1 040, mais 20 % de 4 000 = 800 : la limite la plus basse s'applique. */
    public function test_les_titres_restaurant_sont_bornes_par_le_brut_avant_leur_propre_excedent(): void
    {
        $r = $this->calculer(['titres_restaurant' => 1000], ['salaire_base' => 4000]);
        $this->assertSame([800.0, 200.0, 4200.0], [$r['detail_indemnites'][0]['plafond'], $r['excedent_indemnites'], $r['sbi']]);

        // L'excédent d'une autre ligne élève le brut, quel que soit l'ordre de saisie : 20 % de 4 500 = 900.
        foreach ([['titres_restaurant' => 1000, 'transport' => 1000], ['transport' => 1000, 'titres_restaurant' => 1000]] as $lignes) {
            $r = $this->calculer($lignes, ['salaire_base' => 4000]);
            $detail = array_column($r['detail_indemnites'], null, 'type');
            $this->assertSame(array_keys($lignes), array_keys($detail));
            $this->assertSame(900.0, $detail['titres_restaurant']['plafond']);
        }
    }

    public function test_salissure_et_vetements_partagent_une_seule_enveloppe(): void
    {
        $r = $this->calculer(['salissure' => 150, 'vestimentaire' => 150]);
        $detail = array_column($r['detail_indemnites'], null, 'type');

        $this->assertSame([210.0, 60.0], [$detail['salissure']['plafond'], $detail['vestimentaire']['plafond']]);
        // IR : 300 - 210. Social : 300 - 250,88.
        $this->assertSame([90.0, 49.12], [$r['excedent_indemnites'], $r['excedent_indemnites_social']]);
        $this->assertSame([90.0, 49.12], [$this->calculer(['vestimentaire' => 300])['excedent_indemnites'], $this->calculer(['vestimentaire' => 300])['excedent_indemnites_social']]);
    }

    public function test_le_plafond_social_pour_26_jours_est_au_prorata_sans_depasser_26_jours(): void
    {
        $plafond = fn (int $jours): float => $this->calculer(['outillage' => 200], ['jours_travailles' => $jours])['detail_indemnites'][0]['plafond_social'];

        $this->assertSame([62.72, 125.44, 125.44], [$plafond(13), $plafond(26), $plafond(31)]);
    }

    /** Trois aides de 2 000 MAD la même année : plafonds de 2 500 (IR) et 5 000 (social). */
    public function test_les_aides_ponctuelles_partagent_deux_plafonds_annuels(): void
    {
        foreach ([[0, 0.0, 0.0], [2000, 1500.0, 0.0], [4000, 2000.0, 1000.0], [6000, 2000.0, 2000.0]] as [$deja, $ir, $social]) {
            $r = $this->calculer(['aide_sociale' => 2000], ['aides_sociales_deja_versees' => $deja]);

            $this->assertSame([$ir, $social], [$r['excedent_indemnites'], $r['excedent_indemnites_social']], "cumul {$deja}");
            $this->assertStringContainsString(number_format($deja, 2, ',', ' '), implode(' ', $r['avertissements']));
        }

        // Sans aide ce mois-ci, le cumul n'a aucun effet.
        $sans = $this->calculer([]);
        $cumul = $this->calculer([], ['aides_sociales_deja_versees' => 4000]);
        $this->assertSame([$sans['salaire_net'], [], 0.0], [$cumul['salaire_net'], $cumul['avertissements'], $cumul['aides_sociales_deja_versees']]);
    }

    /** Même valeur, mêmes bases : seul le versement augmente les espèces. */
    public function test_un_avantage_en_nature_ne_cree_aucun_versement(): void
    {
        $verse = $this->calculer(['logement' => 1000], ['salaire_base' => 4000]);
        $fourni = $this->calculer(['logement_nature' => 1000], ['salaire_base' => 4000]);

        foreach (['sbi', 'assiette_sociale', 'cotisation_cnss', 'cotisation_amo', 'cout_total_employeur'] as $cle) {
            $this->assertSame($verse[$cle], $fourni[$cle], $cle);
        }
        // Art. 59-I : l'avantage en nature sort de l'assiette du forfait, 45 % de 4 000 et non de 5 000.
        $this->assertSame([2250.0, 1800.0], [$verse['frais_pro'], $fourni['frais_pro']]);
        $this->assertSame(round($verse['salaire_net'] - 1000 - ($fourni['ir_net'] - $verse['ir_net']), 2), $fourni['salaire_net']);
    }

    /** Condition non remplie : la même somme en prime imposable entre dans les deux bases. */
    public function test_reclasser_une_somme_en_prime_la_soumet_aux_deux_regimes(): void
    {
        $prime = $this->calculer([], ['autres_primes' => 500]);

        $this->assertSame([8500.0, 8500.0], [$prime['sbi'], $prime['assiette_sociale']]);
        $this->assertSame([8000.0, 8000.0], [$this->calculer(['transport' => 500])['sbi'], $this->calculer(['transport' => 500])['assiette_sociale']]);
    }

    public function test_le_bulletin_s_additionne_au_centime_avec_tous_les_types(): void
    {
        $r = $this->calculer([
            'transport' => 612.35, 'titres_restaurant' => 1111.11, 'representation' => 950.5, 'salissure' => 180.2, 'outillage' => 133.33,
            'vestimentaire' => 99.99, 'logement' => 700, 'logement_nature' => 1500.45, 'voiture_fonction' => 820.6, 'aide_sociale' => 2750.75,
        ], ['avantages_cnss' => 300, 'cimr_taux' => 3, 'mutuelle_salarie' => 100, 'prevoyance_salarie' => 0.3, 'assurance_at_taux' => 1]);

        $especes = 8000 + 300 + 612.35 + 950.5 + 180.2 + 133.33 + 99.99 + 700 + 2750.75;
        $this->assertSame($r['salaire_net'], round($especes - $r['total_sociales'] - $r['ir_net'] - $r['total_retenues'], 2));
        $this->assertSame($r['salaire_brut_total'], round($especes + $r['total_avantages_nature'], 2));
        $this->assertSame($r['cout_total_employeur'], round($r['salaire_brut_total'] + $r['total_patronal'], 2));
        $this->assertSame($r['sbi'], round(8300 + $r['excedent_indemnites'], 2));
        $this->assertSame($r['assiette_sociale'], round(8000 + $r['excedent_indemnites_social'], 2));
        $this->assertSame($r['salaire_brut_total'], round(array_sum(array_column($r['repartition'], 'montant')), 2));
    }

    public function test_le_calcul_inverse_retrouve_le_brut_avec_chaque_type(): void
    {
        foreach (array_keys(config('payroll.indemnites')) as $type) {
            $direct = $this->calculer([$type => 1200], ['salaire_base' => 9000]);
            $inverse = app(PayrollCalculatorService::class)->resoudreDepuisNet([
                'net_cible' => $direct['salaire_net'], 'type_frais_pro' => 'commun', 'indemnites' => [['type' => $type, 'montant' => 1200]],
            ]);

            $this->assertTrue($inverse['resolution_net']['converge'], $type);
            $this->assertEqualsWithDelta(9000, $inverse['input']['salaire_base'], 0.05, $type);
        }
    }

    public function test_chaque_type_declare_ses_deux_regimes_et_sa_source(): void
    {
        foreach (config('payroll.indemnites') as $type => $cfg) {
            $this->assertContains($cfg['versement'], ['especes', 'nature'], $type);
            $this->assertIsArray($cfg['plafond_ir'], $type);
            $this->assertIsArray($cfg['plafond_social'], $type);
            $this->assertNotSame('', $cfg['source'], $type);
            foreach ($cfg['exclut'] ?? [] as $autre) {
                $this->assertContains($type, config("payroll.indemnites.{$autre}.exclut"), "{$type} et {$autre} s'excluent mutuellement.");
            }
        }
        $this->assertSame(round(7 * config('payroll.smig.horaire'), 2), config('payroll.indemnites.outillage.plafond_social.mois_26j'));
    }
}
