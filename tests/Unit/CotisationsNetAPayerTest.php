<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Signalement du 14 décembre 2026 sur #210 : une cotisation d'assurance
 * semblait ne pas être retranchée du net à payer.
 *
 * Chaque cas compare deux simulations fictives identiques, avec et sans la
 * cotisation, dans les deux sens du calcul. Une part salariale prélevée sur la
 * paie est retranchée une fois, quel que soit son traitement fiscal. Une charge
 * strictement patronale ne change pas le net. Une assurance retraite payée hors
 * paie n'est pas prélevée. Le cas d'un lien ou d'un client API sans mode de
 * retraite est couvert par Tests\Feature\RetraitePaiementTest.
 */
class CotisationsNetAPayerTest extends TestCase
{
    private const COTISATION = 300.0;

    private PayrollCalculatorService $calculateur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculateur = app(PayrollCalculatorService::class);
    }

    public static function partsSalarialesPrelevees(): iterable
    {
        $cas = [
            'mutuelle salarié' => ['mutuelle_salarie' => self::COTISATION],
            'retenue exonérée d’IR' => ['retenues_exonerees_ir' => self::COTISATION],
            'retenue imposée à l’IR' => ['retenues_imposees_ir' => self::COTISATION],
            'assurance retraite prélevée et déduite' => ['retraite_complementaire_mensuel' => self::COTISATION, 'rc_mode' => 'paie'],
            'assurance retraite prélevée sans déduction' => ['retraite_complementaire_mensuel' => self::COTISATION, 'rc_mode' => 'paie_sans_deduction'],
        ];
        foreach ([2026, 2027] as $exercice) {
            foreach ($cas as $nom => $cotisation) {
                yield "{$nom}, {$exercice}" => [$exercice, $cotisation];
            }
        }
    }

    public static function chargesPatronales(): iterable
    {
        $cas = [
            'mutuelle employeur' => ['mutuelle_patronale' => self::COTISATION],
            'assurance accident du travail' => ['assurance_at_taux' => 1],
            'assurance RC professionnelle' => ['assurance_rc_pro' => self::COTISATION],
            'assurance retraite employeur' => ['rc_part_employeur' => self::COTISATION],
        ];
        foreach ([2026, 2027] as $exercice) {
            foreach ($cas as $nom => $charge) {
                yield "{$nom}, {$exercice}" => [$exercice, $charge];
            }
        }
    }

    #[DataProvider('partsSalarialesPrelevees')]
    public function test_une_part_salariale_prelevee_est_retranchee_une_fois_du_net(int $exercice, array $cotisation): void
    {
        $sans = $this->calculateur->calculer($this->saisie($exercice, ['salaire_base' => 12000]));
        $avec = $this->calculateur->calculer($this->saisie($exercice, ['salaire_base' => 12000] + $cotisation));

        $this->assertSame(round($sans['total_retenues'] + self::COTISATION, 2), $avec['total_retenues']);
        // Le net baisse du montant prélevé, atténué de la seule économie d'IR.
        $economieIr = round($sans['ir_net'] - $avec['ir_net'], 2);
        $this->assertGreaterThanOrEqual(0.0, $economieIr);
        $this->assertSame(round($sans['salaire_net'] - self::COTISATION + $economieIr, 2), $avec['salaire_net']);
        $this->assertSame($sans['cout_total_employeur'], $avec['cout_total_employeur']);
        $this->assertNetRapprocheDuBulletin($avec);
    }

    #[DataProvider('partsSalarialesPrelevees')]
    public function test_le_calcul_inverse_preleve_la_part_une_fois_pour_le_meme_net(int $exercice, array $cotisation): void
    {
        $sans = $this->calculateur->resoudreDepuisNet($this->saisie($exercice, ['net_cible' => 8000]));
        $avec = $this->calculateur->resoudreDepuisNet($this->saisie($exercice, ['net_cible' => 8000] + $cotisation));

        $this->assertTrue($sans['resolution_net']['converge']);
        $this->assertTrue($avec['resolution_net']['converge']);
        // Le même net demande un brut plus élevé. La part n'est retenue qu'une fois.
        $this->assertGreaterThan((float) $sans['input']['salaire_base'], (float) $avec['input']['salaire_base']);
        $this->assertSame(round($sans['total_retenues'] + self::COTISATION, 2), $avec['total_retenues']);
        $this->assertNetRapprocheDuBulletin($avec);
    }

    #[DataProvider('chargesPatronales')]
    public function test_une_charge_patronale_ne_change_pas_le_net(int $exercice, array $charge): void
    {
        $sans = $this->calculateur->calculer($this->saisie($exercice, ['salaire_base' => 12000]));
        $avec = $this->calculateur->calculer($this->saisie($exercice, ['salaire_base' => 12000] + $charge));

        $this->assertSame($sans['salaire_net'], $avec['salaire_net']);
        $this->assertSame($sans['total_retenues'], $avec['total_retenues']);
        $this->assertGreaterThan($sans['cout_total_employeur'], $avec['cout_total_employeur']);

        $inverseSans = $this->calculateur->resoudreDepuisNet($this->saisie($exercice, ['net_cible' => 8000]));
        $inverseAvec = $this->calculateur->resoudreDepuisNet($this->saisie($exercice, ['net_cible' => 8000] + $charge));
        $this->assertSame($inverseSans['input']['salaire_base'], $inverseAvec['input']['salaire_base']);
    }

    public function test_une_assurance_retraite_payee_hors_paie_n_est_pas_prelevee(): void
    {
        foreach ([2026, 2027] as $exercice) {
            $horsPaie = ['salaire_base' => 12000, 'retraite_complementaire_mensuel' => self::COTISATION, 'rc_mode' => 'hors_paie'];
            $sans = $this->calculateur->calculer($this->saisie($exercice, ['salaire_base' => 12000]));
            $avec = $this->calculateur->calculer($this->saisie($exercice, $horsPaie));

            $this->assertSame(0.0, $avec['rc_prelevee'], "Exercice {$exercice}.");
            $this->assertSame($sans['total_retenues'], $avec['total_retenues'], "Exercice {$exercice}.");
            $this->assertSame($sans['salaire_net'], $avec['salaire_net'], "Exercice {$exercice}.");
        }
    }

    private function saisie(int $exercice, array $valeurs): array
    {
        return $valeurs + ['type_frais_pro' => 'commun', 'exercice' => $exercice];
    }

    /** Le net se retrouve à partir des lignes du bulletin. */
    private function assertNetRapprocheDuBulletin(array $r): void
    {
        $lignes = $r['sbi'] - $r['cotisation_cnss'] - $r['cotisation_amo'] - $r['cotisation_cimr'] - $r['ir_net'] + $r['total_indemnites'] - $r['total_retenues'];

        $this->assertSame(round($lignes, 2), $r['salaire_net']);
    }
}
