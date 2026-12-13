<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use Tests\TestCase;

class AmoBulletinTest extends TestCase
{
    public function test_la_retenue_observee_ne_determine_pas_la_part_patronale(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        // ACAPS, secteur privé. 4,52 % partagés et 1,85 % déjà inclus côté employeur.
        foreach ([2026, 2027] as $annee) {
            foreach ([
                ['standard', 226.0, 0.0226],
                ['sans_prelevement', 0.0, 0.0],
                ['personnalise', 150.0, 0.015],
            ] as [$mode, $part, $taux]) {
                $input = [
                    'exercice' => $annee,
                    'type_frais_pro' => 'commun',
                    'amo_mode' => $mode,
                    'amo_taux_salarie' => 1.5,
                    'mutuelle_salarie' => 50,
                    'mutuelle_patronale' => 75,
                ];
                $r = $moteur->calculer(['salaire_base' => 10000] + $input);
                $this->assertSame($part, $r['cotisation_amo']);
                $this->assertSame(411.0, $r['cout_amo_patronal']);
                $this->assertSame(11824.8, $r['cout_total_employeur']);
                $this->assertSame($taux, $r['amo_taux_salarie']);
                $this->assertSame(0.0411, $r['amo_taux_patronal']);
                $this->assertSame($mode, $r['amo_mode']);
                $this->assertCount($mode === 'standard' ? 0 : 1, $r['avertissements']);
                $inverse = $moteur->resoudreDepuisNet(['net_cible' => $r['salaire_net']] + $input);
                $this->assertTrue($inverse['resolution_net']['converge']);
                $this->assertEqualsWithDelta(10000.0, $inverse['input']['salaire_base'], 0.03);
                $this->assertSame($mode, $inverse['amo_mode']);
            }
        }
    }

    public function test_la_priorite_du_mode_preserve_les_anciens_zeros(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $ancien = ['salaire_base' => 10000, 'amo_taux_salarie_personnalise' => true];
        foreach ([[], ['amo_mode' => null], ['amo_taux_salarie' => 0]] as $options) {
            $r = $moteur->calculer($ancien + $options);
            $this->assertSame(0.0, $r['cotisation_amo']);
            $this->assertSame(411.0, $r['cout_amo_patronal']);
            $this->assertSame('sans_prelevement', $r['amo_mode']);
        }
        $standard = $moteur->calculer($ancien + ['amo_mode' => 'standard']);
        $this->assertSame(226.0, $standard['cotisation_amo']);
        $this->assertFalse($standard['amo_taux_salarie_personnalise']);
    }
}
