<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use Tests\TestCase;

/**
 * Part employeur d'un contrat collectif d'assurance retraite (#350).
 * CGI 57-11°, BO n° 7568 bis, p. 9543 : exonérée jusqu'à 18 % du salaire net
 * imposable régulier. Au-delà, le moteur avertit et ne change aucun montant.
 */
class RetraitePatronaleTest extends TestCase
{
    private const SAISIE = ['type_frais_pro' => 'commun', 'salaire_base' => 20000];

    // Net imposable mensuel de 20 000 MAD : 20 000 - 268,80 - 452 - 2 916,67 = 16 362,53.
    // Limite : 16 362,53 x 18 % = 2 945,2554, soit 2 945,26.
    private const LIMITE = 2945.26;

    /** @return list<string> avertissements au-delà de la limite */
    private function alertes(array $saisie): array
    {
        app()->setLocale('fr');
        $resultat = app(PayrollCalculatorService::class)->calculer($saisie + self::SAISIE);

        return array_values(array_filter($resultat['avertissements'], fn (string $m): bool => str_contains($m, 'part employeur de retraite')));
    }

    public function test_l_avertissement_commence_au_centime_au_dela_de_la_limite(): void
    {
        $this->assertSame([], $this->alertes([]));
        $this->assertSame([], $this->alertes(['rc_part_employeur' => self::LIMITE - 0.01]));
        $this->assertSame([], $this->alertes(['rc_part_employeur' => self::LIMITE]));

        $alertes = $this->alertes(['rc_part_employeur' => self::LIMITE + 0.01]);
        $this->assertCount(1, $alertes);
        foreach (['2 945,27', '2 945,26', '18 %', ' 0,01 MAD'] as $extrait) {
            $this->assertStringContainsString($extrait, $alertes[0]);
        }

        $this->assertStringContainsString('1 054,74 MAD restants', $this->alertes(['rc_part_employeur' => 4000])[0]);
    }

    public function test_la_base_precede_la_deduction_de_l_assurance_retraite_salariale(): void
    {
        $this->assertSame([], $this->alertes(['rc_part_employeur' => self::LIMITE, 'rc_mode' => 'paie', 'retraite_complementaire_mensuel' => 3000]));
    }

    public function test_un_net_imposable_negatif_donne_une_limite_nulle(): void
    {
        $this->assertStringContainsString('à 0,00 MAD', $this->alertes(['rc_part_employeur' => 100, 'retenues_exonerees_ir' => 30000])[0]);
    }

    public function test_la_cimr_employeur_ne_declenche_rien_seule_et_complete_le_message(): void
    {
        $rappel = __('ui.result.warning_retirement_employer_cimr', [], 'fr');

        $this->assertSame([], $this->alertes(['cimr_taux_employeur' => 40]));
        $this->assertStringNotContainsString($rappel, $this->alertes(['rc_part_employeur' => 4000])[0]);
        $this->assertStringEndsWith($rappel, $this->alertes(['rc_part_employeur' => 4000, 'cimr_taux_employeur' => 6])[0]);
    }

    public function test_l_excedent_ne_change_ni_l_impot_ni_le_net(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $sans = $moteur->calculer(self::SAISIE);
        $avec = $moteur->calculer(['rc_part_employeur' => 4000] + self::SAISIE);

        foreach (['sbi', 'rni', 'ir_net', 'salaire_net', 'assiette_sociale'] as $cle) {
            $this->assertSame($sans[$cle], $avec[$cle], $cle);
        }
        $this->assertSame(4000.0, round($avec['cout_total_employeur'] - $sans['cout_total_employeur'], 2));
    }

    public function test_le_calcul_inverse_et_chaque_langue_portent_le_meme_avertissement(): void
    {
        $moteur = app(PayrollCalculatorService::class);

        foreach (array_keys(config('app.supported_locales')) as $langue) {
            app()->setLocale($langue);
            $direct = $moteur->calculer(['rc_part_employeur' => 4000] + self::SAISIE);
            $inverse = $moteur->resoudreDepuisNet(['net_cible' => $direct['salaire_net'], 'rc_part_employeur' => 4000, 'type_frais_pro' => 'commun']);

            $this->assertCount(1, $direct['avertissements'], $langue);
            $this->assertCount(1, $inverse['avertissements'], $langue);
            $this->assertStringContainsString('2 945,26', $direct['avertissements'][0]);
            $this->assertStringNotContainsString(':', str_replace([': ', ' :'], '', $direct['avertissements'][0]), $langue);
        }
    }
}
