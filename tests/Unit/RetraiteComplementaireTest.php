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
        foreach ([2026, 2027] as $annee) {
            // Cas synthétique #209. Pour ce brut uniquement, le scénario 2027
            // réduit l’impôt de 500 MAD par mois dans les trois circuits.
            $gain = $annee === 2027 ? 500 : 0;
            foreach ([
                ['paie', 1000.0, 12000.0, 3400.80, 14878.40],
                ['hors_paie', 0.0, 0.0, 3770.80, 15508.40],
                ['paie_sans_deduction', 1000.0, 0.0, 3770.80, 14508.40],
            ] as [$mode, $retenue, $deduction, $ir, $net]) {
                $saisie = self::CAS + ['rc_mode' => $mode, 'exercice' => $annee];
                $r = $moteur->calculer($saisie);
                $this->assertSame($net + $gain, $r['salaire_net']);
                $this->assertSame($ir - $gain, $r['ir_net']);
                $this->assertSame($deduction, $r['rc_deduite']);
                $this->assertSame($retenue, $r['rc_prelevee']);
                $this->assertSame($retenue, $r['total_retenues']);
                $this->assertSame(12000.0, $r['rc_annuel']);
                unset($saisie['salaire_base']);
                $inverse = $moteur->resoudreDepuisNet($saisie + ['net_cible' => $net + $gain]);
                $this->assertTrue($inverse['resolution_net']['converge']);
                $this->assertEqualsWithDelta(20000, $inverse['input']['salaire_base'], 0.03);
            }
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
        // CGI 2026, art. 28-III-A, salaire net imposable régulier de 26 136,53.
        $moteur = app(PayrollCalculatorService::class);
        $saisie = ['salaire_base' => 30000, 'rc_mode' => 'paie', 'retraite_complementaire_mensuel' => 14000];
        $r = $moteur->calculer($saisie);
        $this->assertSame(156819.18, $r['rc_deduite']);
        $this->assertSame(2609.88, $r['ir_net']);
        $this->assertSame(14000.0, $r['total_retenues']);
        $this->assertSame(12443.32, $r['salaire_net']);
        $this->assertCount(1, $r['avertissements']);
        $this->assertSame(168000.0, $moteur->calculer(['rc_mode' => null] + $saisie)['rc_deduite']);
    }

    public function test_les_bornes_du_plafond_et_les_autres_retenues(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        // 10 000 - 268,80 - 226 - 2 500 = 7 005,20 MAD mensuels.
        foreach ([3502.59, 3502.60, 3502.61] as $montant) {
            $r = $moteur->calculer([
                'salaire_base' => 10000,
                'retraite_complementaire_mensuel' => $montant,
                'rc_mode' => 'paie',
                'retenues_imposees_ir' => 80,
                'rc_part_employeur' => 200,
            ]);
            $this->assertSame(round(min($montant, 3502.60) * 12, 2), $r['rc_deduite']);
            $this->assertSame(round($montant + 80, 2), $r['total_retenues']);
            $this->assertSame(11949.80, $r['cout_total_employeur']);
            $this->assertCount($montant > 3502.60 ? 1 : 0, $r['avertissements']);
        }
        $nul = $moteur->calculer(['rc_mode' => 'paie', 'mutuelle_salarie' => 17000] + self::CAS);
        $this->assertSame(0.0, $nul['rc_deduite']);
        $this->assertSame(18000.0, $nul['total_retenues']);
    }
}
