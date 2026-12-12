<?php

namespace Tests\Feature;

use App\Services\PayrollCalculatorService;
use App\Services\SimulationProfileService;
use Tests\TestCase;

class HomePreviewTest extends TestCase
{
    public function test_l_apercu_reproduit_le_profil_du_formulaire_neuf_et_son_statut(): void
    {
        $input = app(SimulationProfileService::class)->find('cadre')['input'];

        foreach ([2027, 2026] as $year) {
            config(['payroll.exercice_nouvelles_simulations' => $year]);
            $result = app(PayrollCalculatorService::class)->calculer($input + ['exercice' => $year]);

            foreach (array_keys(config('app.supported_locales')) as $locale) {
                $response = $this->withSession(['locale' => $locale])->get('/')->assertOk();
                $status = 'ui.trust.matrix_year_status.'.$result['reference_fiscale']['statut'];
                $response->assertSee(trans($status, ['exercice' => $year], $locale))
                    ->assertSee(trans('ui.home.example', [], $locale))
                    ->assertSee(route('calculator.index', ['profil' => 'cadre']))
                    ->assertDontSee('ui.home.')
                    ->assertDontSee('Paramètres à jour');

                foreach (['salaire_brut_total', 'total_sociales', 'ir_net', 'salaire_net', 'cout_total_employeur'] as $key) {
                    $response->assertSee(number_format($result[$key], 2, ',', ' ').' MAD');
                }
            }
        }
    }
}
