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
        foreach ([2027] as $annee) {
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

    /**
     * CNSS, exonération partielle : solidarité de 1,85 % seule, soit 185 MAD sur
     * 10 000 et 226 de moins que l'hypothèse standard. Ni une mutuelle, ni une
     * autre valeur, ni un autre mode ne la déclenchent.
     */
    public function test_l_exoneration_partielle_declaree_limite_la_part_patronale_a_la_solidarite(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $input = ['salaire_base' => 10000, 'type_frais_pro' => 'commun', 'amo_mode' => 'sans_prelevement'];
        $hypothese = $moteur->calculer($input);

        foreach ([true, 1, '1'] as $vrai) {
            $r = $moteur->calculer($input + ['amo_exoneration_partielle' => $vrai]);
            $this->assertTrue($r['amo_exoneration_partielle']);
            $this->assertSame([0.0, 185.0, 0.0185], [$r['cotisation_amo'], $r['cout_amo_patronal'], $r['amo_taux_patronal']]);
            $this->assertSame(226.0, round($hypothese['cout_total_employeur'] - $r['cout_total_employeur'], 2));
            $this->assertSame($hypothese['salaire_net'], $r['salaire_net']);
            $this->assertSame([__('ui.result.warning_amo_partial_exemption', ['taux' => '1,85'])], $r['avertissements']);
        }

        // 3 510 x 1,85 % = 64,935 : demi-centime vers le haut.
        $this->assertSame(64.94, $moteur->calculer(['salaire_base' => 3510, 'amo_exoneration_partielle' => true] + $input)['cout_amo_patronal']);

        $inverse = $moteur->resoudreDepuisNet(['net_cible' => $hypothese['salaire_net'], 'amo_exoneration_partielle' => true] + $input);
        $this->assertTrue($inverse['resolution_net']['converge']);
        $this->assertSame(185.0, $inverse['cout_amo_patronal']);

        $ancienZero = ['amo_mode' => null, 'amo_taux_salarie_personnalise' => true, 'amo_exoneration_partielle' => true] + $input;
        $this->assertSame(185.0, $moteur->calculer($ancienZero)['cout_amo_patronal']);

        foreach ([
            ['amo_exoneration_partielle' => false], ['amo_exoneration_partielle' => null], ['amo_exoneration_partielle' => '0'],
            ['mutuelle_salarie' => 300, 'mutuelle_patronale' => 300],
            ['amo_exoneration_partielle' => true, 'amo_mode' => 'standard'],
            ['amo_exoneration_partielle' => true, 'amo_mode' => 'personnalise', 'amo_taux_salarie' => 0],
        ] as $sansEffet) {
            $r = $moteur->calculer($sansEffet + $input);
            $this->assertFalse($r['amo_exoneration_partielle']);
            $this->assertSame(411.0, $r['cout_amo_patronal']);
        }
    }

    /** Loi 54.23 : en vigueur le 1er février 2027, sans date de fin connue pour les contrats en transition. */
    public function test_l_exoneration_partielle_ne_depend_pas_du_mois(): void
    {
        foreach (['2027-01-31', '2027-02-01', '2027-12-31'] as $jour) {
            $this->travelTo($jour);
            $r = app(PayrollCalculatorService::class)->calculer(['salaire_base' => 10000, 'amo_mode' => 'sans_prelevement', 'amo_exoneration_partielle' => true]);
            $this->assertSame(185.0, $r['cout_amo_patronal'], $jour);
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
