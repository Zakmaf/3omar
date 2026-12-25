<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Arrondi au centime du moteur, demi-centime vers le haut.
 *
 * Un produit exact comme 3 525 x 2,26 % = 79,665 n'a pas de valeur binaire
 * exacte : le moteur calcule 79,66499999999999 et l'arrondi direct donne 79,66.
 * Les montants attendus sont calculés en entiers, sans nombre à virgule.
 */
class ArrondiCentimeTest extends TestCase
{
    /** Montant attendu en centimes : base en centimes x taux en dix-millièmes. */
    private static function attendu(int $baseCentimes, int $tauxDixMilliemes): float
    {
        return intdiv($baseCentimes * $tauxDixMilliemes + 5000, 10000) / 100;
    }

    /** @return array<string, array{string, int, bool}> clé du résultat, taux en dix-millièmes, assiette plafonnée */
    public static function cotisations(): array
    {
        return [
            'CNSS salarié 4,48 %' => ['cotisation_cnss', 448, true],
            'AMO salarié 2,26 %' => ['cotisation_amo', 226, false],
            'CIMR salarié 6 %' => ['cotisation_cimr', 600, false],
            'CNSS employeur 8,98 %' => ['cout_cnss_patronal', 898, true],
            'AMO employeur 4,11 %' => ['cout_amo_patronal', 411, false],
            'allocations familiales 6,40 %' => ['cout_af_patronal', 640, false],
            'taxe de formation 1,60 %' => ['cout_tfp_patronal', 160, false],
        ];
    }

    #[DataProvider('cotisations')]
    public function test_chaque_cotisation_arrondit_le_demi_centime_vers_le_haut(string $cle, int $taux, bool $plafonnee): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $ecarts = [];

        // Pas de 6,25 MAD : bruts entiers et bruts avec centimes.
        for ($centimes = 342500; $centimes <= 2000000; $centimes += 625) {
            $montant = $moteur->calculer([
                'salaire_base' => $centimes / 100, 'type_frais_pro' => 'commun', 'cimr_taux' => 6,
            ])[$cle];
            $attendu = self::attendu($plafonnee ? min($centimes, 600000) : $centimes, $taux);

            if ($montant !== $attendu) {
                $ecarts[] = sprintf('%.2f : %.2f au lieu de %.2f', $centimes / 100, $montant, $attendu);
            }
        }

        $this->assertSame([], $ecarts);
    }

    public function test_un_brut_rond_donne_l_amo_exacte(): void
    {
        $resultat = app(PayrollCalculatorService::class)->calculer(['salaire_base' => 3525, 'type_frais_pro' => 'commun']);

        // 3 525 x 2,26 % = 79,665 ; 3 525 - 157,92 - 79,67.
        $this->assertSame(79.67, $resultat['cotisation_amo']);
        $this->assertSame(3287.41, $resultat['salaire_net']);
    }

    /**
     * Un écart d'exactement un centime respecte la précision annoncée
     * (docs/CALCUL.md : converge si ecart ≤ precision).
     */
    public function test_un_ecart_d_un_centime_est_une_convergence(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $rates = [];

        $cas = [[6811.79, 24, 0], [11637.64, 20, 0], [37117.82, 20, 0], [48954.82, 24, 0]];
        for ($heures = 1; $heures <= 40; $heures++) {
            foreach ([9000.55, 14152.23, 27984.52, 46711.92] as $net) {
                $cas[] = [$net, 11, $heures];
            }
        }

        foreach ($cas as [$net, $annees, $heures]) {
            $r = $moteur->resoudreDepuisNet([
                'net_cible' => $net, 'type_frais_pro' => 'commun', 'nb_annees_anciennete' => $annees,
                'heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => $heures]],
            ]);
            $conforme = $r['resolution_net']['ecart'] <= $r['resolution_net']['precision'];

            if ($conforme !== $r['resolution_net']['converge'] || $conforme !== ($r['avertissements'] === [])) {
                $rates[] = sprintf('net %.2f, %d ans, %d h : écart %s', $net, $annees, $heures, $r['resolution_net']['ecart']);
            }
        }

        $this->assertSame([], $rates);
    }
}
