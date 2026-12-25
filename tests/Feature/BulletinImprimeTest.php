<?php

namespace Tests\Feature;

use App\Services\BulletinImprime;
use App\Services\PayrollCalculatorService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Gabarit d'impression (#211, #49) : lignes complètes, montants inconnus et provenance. */
class BulletinImprimeTest extends TestCase
{
    private const CHARGE = [
        'type_frais_pro' => 'commun', 'salaire_base' => 14000, 'nb_annees_anciennete' => 12, 'prime_bilan' => 1000, 'prime_rendement' => 500.55, 'autres_primes' => 250,
        'nb_enfants' => 2, 'conjoint_charge' => 1, 'cimr_taux' => 6, 'cimr_taux_employeur' => 6, 'rc_mode' => 'paie', 'retraite_complementaire_mensuel' => 400,
        'mutuelle_salarie' => 2, 'mutuelle_salarie_unite' => 'pct', 'prevoyance_salarie' => 0.3, 'mutuelle_patronale' => 300, 'retenues_exonerees_ir' => 80, 'retenues_imposees_ir' => 120,
        'avantages_cnss' => 200, 'assurance_at_taux' => 1.2, 'assurance_rc_pro' => 90,
        'heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => 6.5], ['type' => 'repos_nocturne', 'nb_heures' => 3]],
        'indemnites' => [['type' => 'transport', 'montant' => 700], ['type' => 'titres_restaurant', 'montant' => 900], ['type' => 'voiture_fonction', 'montant' => 1100], ['type' => 'outillage', 'montant' => 150]],
    ];

    private function lignes(array $saisie): array
    {
        $r = app(PayrollCalculatorService::class)->calculer($saisie);

        return [$r, app(BulletinImprime::class)->lignes($r)];
    }

    public function test_les_lignes_donnent_exactement_le_net_et_le_cout_employeur(): void
    {
        foreach ([self::CHARGE, ['type_frais_pro' => 'commun', 'salaire_base' => 5000], ['type_frais_pro' => 'commun', 'salaire_base' => 9000, 'amo_mode' => 'sans_prelevement', 'amo_exoneration_partielle' => true]] as $saisie) {
            [$r, $lignes] = $this->lignes($saisie);
            $total = fn (string $groupe): float => array_sum(array_column($lignes[$groupe], 'montant'));

            $this->assertSame($r['salaire_brut_total'], round($total('gains'), 2));
            $this->assertSame($r['salaire_net'], round($total('gains') - $total('cotisations') - $total('impot') - $total('retenues'), 2));
            $this->assertSame($r['cout_total_employeur'], round($total('gains') + $total('employeur'), 2));
        }
    }

    public function test_un_montant_inconnu_n_est_jamais_un_zero(): void
    {
        [, $lignes] = $this->lignes(['type_frais_pro' => 'commun', 'salaire_base' => 9000, 'mutuelle_patronale' => null, 'assurance_at_taux_inconnu' => 1]);
        $montants = array_column($lignes['employeur'], 'montant', 'label');

        $this->assertNull($montants[__('ui.result.mutual_employer')]);
        $this->assertNull($montants[__('ui.result.assurance_at_line')]);
        $this->assertArrayNotHasKey(__('ui.result.rc_employer'), $montants, 'Une charge omise vaut zéro et ne figure pas.');
    }

    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_le_gabarit_porte_sa_provenance_et_aucun_lien_de_simulation(string $langue): void
    {
        $this->travelTo('2027-03-09');
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $html = $this->withSession(['locale' => $langue])->post('/calculateur/calculer', ['mutuelle_patronale_inconnu' => 1] + self::CHARGE)->assertOk()->getContent();
        $gabarit = substr($html, strpos($html, 'data-impression>'));
        $gabarit = substr($gabarit, 0, strpos($gabarit, '<footer'));

        foreach (['ui.print.disclaimer', 'ui.print.title', 'ui.fiscal_year.status_publie', 'ui.result.employer_cost_at_least', 'ui.result.employer_cost_incomplete_badge', 'ui.result.not_provided'] as $cle) {
            $this->assertStringContainsString(e(trans($cle, [], $langue)), $gabarit, "{$langue} {$cle}");
        }
        $this->assertStringContainsString('2027', $gabarit);
        $this->assertStringContainsString('3omar.ma', $gabarit);
        $this->assertStringContainsString(e(config('payroll.exercices.2027.source.texte')), $gabarit);
        $this->assertStringNotContainsString('?s=', $gabarit);
        $this->assertStringNotContainsString('<a ', $gabarit);
        $this->assertDoesNotMatchRegularExpression('/ui\\.[a-z_]+\\./', $gabarit);
    }
}
