<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use Tests\TestCase;

class RetraiteComplementaireTest extends TestCase
{
    private const CAS = [
        'salaire_base' => 20000,
        'type_frais_pro' => 'commun',
        'retraite_complementaire_mensuel' => 1000,
    ];

    public function test_le_circuit_change_le_virement_et_la_deduction_independamment(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        foreach ([
            ['paie', 1000.0, 12000.0, 2900.80, 15378.40],
            ['hors_paie', 0.0, 0.0, 3270.80, 16008.40],
            ['paie_sans_deduction', 1000.0, 0.0, 3270.80, 15008.40],
        ] as [$mode, $retenue, $deduction, $ir, $net]) {
            $saisie = self::CAS + ['rc_mode' => $mode, 'exercice' => 2027];
            $r = $moteur->calculer($saisie);
            $this->assertSame($net, $r['salaire_net']);
            $this->assertSame($ir, $r['ir_net']);
            $this->assertSame($deduction, $r['rc_deduite']);
            $this->assertSame($retenue, $r['rc_prelevee']);
            $this->assertSame($retenue, $r['total_retenues']);
            $this->assertSame(12000.0, $r['rc_annuel']);
            unset($saisie['salaire_base']);
            $inverse = $moteur->resoudreDepuisNet($saisie + ['net_cible' => $net]);
            $this->assertTrue($inverse['resolution_net']['converge']);
            $this->assertEqualsWithDelta(20000, $inverse['input']['salaire_base'], 0.03);
        }
    }

    public function test_la_mensualite_arrondie_est_retenue_une_fois_et_annualisee(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $saisie = ['retraite_complementaire_mensuel' => 1000.005] + self::CAS;
        $r = $moteur->calculer(['rc_mode' => 'paie'] + $saisie);
        $this->assertSame(1000.01, $r['rc_prelevee']);
        $this->assertSame(12000.12, $r['rc_deduite']);
        $this->assertSame(12000.06, $moteur->calculer($saisie)['rc_annuel']);
        $this->assertSame($r['salaire_net'], round(
            $r['salaire_brut_total'] - $r['total_sociales'] - $r['total_retenues'] - $r['ir_net'], 2
        ));
    }

    public function test_le_plafond_annuel_ne_reduit_pas_le_prelevement(): void
    {
        // CGI, art. 28-III-A, salaire net imposable régulier de 26 136,53.
        $moteur = app(PayrollCalculatorService::class);
        $saisie = ['salaire_base' => 30000, 'rc_mode' => 'paie', 'retraite_complementaire_mensuel' => 14000];
        $r = $moteur->calculer($saisie);
        $this->assertSame(156819.18, $r['rc_deduite']);
        $this->assertSame(2109.88, $r['ir_net']);
        $this->assertSame(14000.0, $r['total_retenues']);
        $this->assertSame(12943.32, $r['salaire_net']);
        // Plafond de déduction, puis règles de retraite 2027 non modélisées (#350).
        $this->assertCount(1, $r['avertissements']);
        $this->assertSame(168000.0, $moteur->calculer(['rc_mode' => null] + $saisie)['rc_deduite']);
    }

    public function test_les_bornes_du_plafond_et_les_autres_retenues(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        // (10 000 - 268,80 - 226 - 2 916,67) x 12 = 79 062,36, dont 50 % = 39 531,18.
        foreach ([3294.25, 3294.26, 3294.27] as $montant) {
            $r = $moteur->calculer([
                'salaire_base' => 10000,
                'retraite_complementaire_mensuel' => $montant,
                'rc_mode' => 'paie',
                'retenues_imposees_ir' => 80,
                'rc_part_employeur' => 200,
            ]);
            $this->assertSame(min(round($montant * 12, 2), 39531.18), $r['rc_deduite']);
            $this->assertSame(round($montant + 80, 2), $r['total_retenues']);
            $this->assertSame(11949.80, $r['cout_total_employeur']);
            $this->assertCount($montant > 3294.26 ? 1 : 0, $r['avertissements']);
        }
        $nul = $moteur->calculer(['rc_mode' => 'paie', 'mutuelle_salarie' => 17000] + self::CAS);
        $this->assertSame(0.0, $nul['rc_deduite']);
        $this->assertSame(18000.0, $nul['total_retenues']);
    }
}
