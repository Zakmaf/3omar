<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Prévoyance salariale et saisie en % ou en MAD (#210).
 * CGI 59-IV : part salariale d'une assurance de groupe maladie, maternité,
 * invalidité ou décès. Valeurs entièrement fictives.
 */
class PrevoyanceEtUnitesTest extends TestCase
{
    private const SAISIE = ['type_frais_pro' => 'commun', 'salaire_base' => 10000];

    private function calculer(array $saisie): array
    {
        return app(PayrollCalculatorService::class)->calculer($saisie + self::SAISIE);
    }

    public function test_une_prevoyance_deductible_reduit_la_base_ir_et_le_net_une_seule_fois(): void
    {
        $sans = $this->calculer([]);
        $avec = $this->calculer(['prevoyance_salarie' => 0.3]);

        $this->assertSame([30.0, true], [$avec['prevoyance_salarie'], $avec['prevoyance_deductible']]);
        $this->assertSame(30.0, round($sans['rni'] - $avec['rni'], 2));
        $this->assertSame(30.0, $avec['total_retenues']);
        // Le net baisse de 30 MAD, moins l'IR économisé.
        $this->assertSame(round(30 - ($sans['ir_net'] - $avec['ir_net']), 2), round($sans['salaire_net'] - $avec['salaire_net'], 2));
        $this->assertLessThan($sans['ir_net'], $avec['ir_net']);
        $this->assertSame($sans['total_patronal'], $avec['total_patronal']);
        $this->assertSame($sans['cout_total_employeur'], $avec['cout_total_employeur']);
        $this->assertSame([__('ui.result.warning_prevoyance_deductible')], $avec['avertissements']);
    }

    public function test_une_prevoyance_non_deductible_ne_reduit_que_le_net(): void
    {
        $sans = $this->calculer([]);

        foreach ([false, 0, '0'] as $non) {
            $avec = $this->calculer(['prevoyance_salarie' => 0.3, 'prevoyance_deductible' => $non]);

            $this->assertFalse($avec['prevoyance_deductible']);
            $this->assertSame($sans['rni'], $avec['rni']);
            $this->assertSame($sans['ir_net'], $avec['ir_net']);
            $this->assertSame(30.0, round($sans['salaire_net'] - $avec['salaire_net'], 2));
            $this->assertSame($sans['cout_total_employeur'], $avec['cout_total_employeur']);
            $this->assertSame([], $avec['avertissements']);
        }
    }

    /** @return array<string, array{string, string, float, float}> */
    public static function parites(): array
    {
        return [
            'mutuelle' => ['mutuelle_salarie', 'mutuelle_salarie_unite', 0.3, 30.0],
            'prévoyance' => ['prevoyance_salarie', 'prevoyance_salarie_unite', 0.3, 30.0],
            'accident du travail' => ['assurance_at_taux', 'assurance_at_unite', 0.347, 34.7],
            'RC professionnelle' => ['assurance_rc_pro', 'assurance_rc_pro_unite', 0.8, 80.0],
        ];
    }

    #[DataProvider('parites')]
    public function test_un_taux_et_son_montant_donnent_le_meme_bulletin(string $champ, string $unite, float $taux, float $montant): void
    {
        $enTaux = $this->calculer([$champ => $taux, $unite => 'pct']);
        $enMad = $this->calculer([$champ => $montant, $unite => 'mad']);

        foreach (['rni', 'ir_net', 'salaire_net', 'total_retenues', 'total_patronal', 'cout_total_employeur'] as $cle) {
            $this->assertSame($enTaux[$cle], $enMad[$cle], $cle);
        }
        $this->assertNotSame($this->calculer([])['cout_total_employeur'].$this->calculer([])['salaire_net'], $enMad['cout_total_employeur'].$enMad['salaire_net']);
    }

    public function test_sans_unite_chaque_champ_garde_son_ancienne_unite(): void
    {
        $ancien = $this->calculer(['mutuelle_salarie' => 50, 'assurance_at_taux' => 1, 'assurance_rc_pro' => 80]);

        $this->assertSame([50.0, 100.0, 0.01, 80.0], [$ancien['mutuelle_salarie'], $ancien['assurance_at'], $ancien['assurance_at_taux'], $ancien['assurance_rc_pro']]);

        $null = $this->calculer(['mutuelle_salarie' => 50, 'mutuelle_salarie_unite' => null, 'assurance_at_taux' => 1, 'assurance_at_unite' => null, 'assurance_rc_pro' => 80, 'assurance_rc_pro_unite' => null]);
        $this->assertSame($ancien['cout_total_employeur'], $null['cout_total_employeur']);
        $this->assertSame($ancien['salaire_net'], $null['salaire_net']);
    }

    /** 500 MAD d'avantages exclus de l'assiette sociale mais imposables : les deux assiettes diffèrent. */
    public function test_chaque_pourcentage_suit_son_assiette(): void
    {
        $r = $this->calculer(['avantages_cnss' => 500, 'mutuelle_salarie' => 1, 'mutuelle_salarie_unite' => 'pct', 'assurance_rc_pro' => 1, 'assurance_rc_pro_unite' => 'pct', 'assurance_at_taux' => 1]);

        $this->assertNotSame($r['sbi'], $r['assiette_sociale']);
        $this->assertSame(round($r['assiette_sociale'] / 100, 2), $r['mutuelle_salarie']);
        $this->assertSame([round($r['sbi'] / 100, 2), round($r['sbi'] / 100, 2)], [$r['assurance_rc_pro'], $r['assurance_at']]);
    }

    public function test_l_arrondi_au_demi_centime_monte(): void
    {
        // 3 510 x 0,5 % = 17,55 ; 3 501 x 0,5 % = 17,505, arrondi à 17,51.
        $this->assertSame(17.55, $this->calculer(['salaire_base' => 3510, 'prevoyance_salarie' => 0.5])['prevoyance_salarie']);
        $this->assertSame(17.51, $this->calculer(['salaire_base' => 3501, 'prevoyance_salarie' => 0.5])['prevoyance_salarie']);
    }

    public function test_le_calcul_inverse_retrouve_le_brut_avec_une_prevoyance_en_taux(): void
    {
        $direct = $this->calculer(['prevoyance_salarie' => 0.3, 'mutuelle_salarie' => 2, 'mutuelle_salarie_unite' => 'pct']);
        $inverse = app(PayrollCalculatorService::class)->resoudreDepuisNet([
            'net_cible' => $direct['salaire_net'], 'type_frais_pro' => 'commun',
            'prevoyance_salarie' => 0.3, 'mutuelle_salarie' => 2, 'mutuelle_salarie_unite' => 'pct',
        ]);

        $this->assertTrue($inverse['resolution_net']['converge']);
        $this->assertEqualsWithDelta(10000, $inverse['input']['salaire_base'], 0.05);
    }

    public function test_une_unite_inconnue_est_refusee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->calculer(['mutuelle_salarie' => 1, 'mutuelle_salarie_unite' => 'eur']);
    }
}
