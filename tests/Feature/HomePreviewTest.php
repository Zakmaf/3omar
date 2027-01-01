<?php

namespace Tests\Feature;

use App\Services\PayrollCalculatorService;
use App\Services\SimulationProfileService;
use Dom\HTMLDocument;
use Tests\TestCase;

class HomePreviewTest extends TestCase
{
    public function test_l_apercu_reproduit_le_profil_du_formulaire_neuf_et_son_statut(): void
    {
        $input = app(SimulationProfileService::class)->find('cadre')['input'];

        foreach ([config('payroll.exercice_defaut')] as $year) {
            $result = app(PayrollCalculatorService::class)->calculer($input + ['exercice' => $year]);

            foreach (array_keys(config('app.supported_locales')) as $locale) {
                $response = $this->withSession(['locale' => $locale])->get('/')->assertOk();
                $status = 'ui.fiscal_year.law_status.'.$result['reference_fiscale']['statut'];
                $response->assertSee(trans($status, ['exercice' => $year], $locale))
                    ->assertSee(trans('ui.home.example', [], $locale))
                    ->assertSee(trans('ui.home.access', ['exercice' => $year], $locale))
                    ->assertSee(route('calculator.index', ['profil' => 'cadre']))
                    ->assertDontSee('ui.home.')
                    ->assertDontSee('Paramètres à jour');

                foreach (['salaire_brut_total', 'total_sociales', 'ir_net', 'salaire_net', 'cout_total_employeur'] as $key) {
                    $response->assertSee(number_format($result[$key], 2, ',', ' ').' MAD');
                }
            }
        }
    }

    public function test_les_textes_citent_le_libelle_exact_des_boutons(): void
    {
        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $this->assertStringContainsString(trans('ui.calculator.mode_net_to_gross', [], $locale), trans('ui.home.personas', [], $locale)[1]['text'], $locale);
            $this->assertStringContainsString(trans('ui.result.try_raise', [], $locale), trans('ui.home.free', [], $locale), $locale);
        }
    }

    public function test_le_resultat_propose_l_action_citee_par_l_accueil_en_partant_du_brut(): void
    {
        $saisies = [
            'try_raise' => ['mode' => 'gross_to_net', 'salaire_base' => 15000],
            'try_another_net' => ['mode' => 'net_to_gross', 'net_cible' => 12000],
        ];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            foreach ($saisies as $action => $saisie) {
                $html = $this->withSession(['locale' => $locale])
                    ->post(route('calculator.calculer'), $saisie + ['type_frais_pro' => 'commun', 'exercice' => config('payroll.exercice_defaut')])
                    ->assertOk()
                    ->getContent();
                $lien = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('[data-compare-pay]');

                $this->assertSame(trans('ui.result.'.$action, [], $locale), trim((string) $lien?->textContent), $locale.' '.$action);
            }
        }
    }

    public function test_le_recit_compare_les_deux_tranches_sur_le_meme_exercice(): void
    {
        $input = app(SimulationProfileService::class)->find('cadre')['input'];
        $calculator = app(PayrollCalculatorService::class);
        // Une prime différente dans ce test empêche un récit chiffré en dur.
        config(['payroll.anciennete.tranches.0.taux' => 0.047]);

        foreach ([config('payroll.exercice_defaut')] as $year) {
            $after = $calculator->calculer($input + ['exercice' => $year]);
            $before = $calculator->calculer(array_replace($input, [
                'exercice' => $year,
                'nb_annees_anciennete' => config('payroll.anciennete.tranches.0.min_annees'),
            ]));

            foreach (array_keys(config('app.supported_locales')) as $locale) {
                $html = $this->withSession(['locale' => $locale])->get('/')->assertOk()->getContent();
                $pitch = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('.home-pitch');
                $show = fn ($v) => number_format($v, floor($v) == $v ? 0 : 2, ',', "\u{00A0}");
                $this->assertStringContainsString($show($after['prime_anciennete'] - $before['prime_anciennete']), $pitch->querySelector('.home-intro')->textContent);
                $this->assertStringContainsString($show($after['salaire_net'] - $before['salaire_net']), $pitch->querySelector('.home-answer')->textContent);
                $explanation = $pitch->querySelector('details')->textContent;
                foreach (['total_sociales', 'ir_net'] as $key) {
                    $this->assertStringContainsString($show($after[$key] - $before[$key]), $explanation);
                }
                $this->assertStringContainsString($show($before['salaire_net']), $explanation);
                $this->assertStringContainsString($show($after['salaire_net']), $explanation);
                $this->assertDoesNotMatchRegularExpression('/:(years|gross|net|social|tax|before|after|amount)\b/', $pitch->textContent);
            }
        }
    }
}
