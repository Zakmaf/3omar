<?php

namespace Tests\Feature;

use Tests\TestCase;

class CalculatorHelpRendersConfigurationTest extends TestCase
{
    public function test_calculator_help_texts_follow_the_payroll_configuration_in_every_locale(): void
    {
        config(['payroll.amo.taux' => 0.03, 'payroll.amo.taux_patronal' => 0.0425, 'payroll.smig.heures_legales' => 190]);

        $expectedRates = [
            'fr' => '3,00',
            'en' => '3.00',
            'es' => '3,00',
            'ar' => '3.00',
        ];
        $expectedHours = [
            'fr' => '/ 190 h',
            'en' => '/ 190 h',
            'es' => '/ 190 h',
            'ar' => '/ 190 ساعة',
        ];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $response = $this->withSession(['locale' => $locale])->get('/calculateur');

            $response->assertOk();
            $response->assertSee(__('ui.calculator.amo_override_help', [
                'rate' => $expectedRates[$locale],
                'employer' => in_array($locale, ['en', 'ar'], true) ? '4.25' : '4,25',
            ], $locale));
            $response->assertSee($expectedHours[$locale], false);
        }
    }

    public function test_calculator_shows_both_amo_rates_at_default_configuration(): void
    {
        $expected = [
            'fr' => ['Le taux salarié standard est de 2,26 %', 'conserve 4,11 % pour l’employeur'],
            'en' => ['standard employee rate is 2.26%', 'employer rate at 4.11%'],
            'es' => ['tasa estándar del empleado es del 2,26 %', 'un 4,11 % para el empleador'],
            'ar' => ['النسبة العادية للأجير هي 2.26%', 'نسبة 4.11% للمشغّل'],
        ];
        $expectedHours = [
            'fr' => 'Salaire base / 191 h',
            'en' => 'Base salary / 191 h',
            'es' => 'Salario base / 191 h',
            'ar' => 'الأجر الأساسي / 191 ساعة',
        ];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $response = $this->withSession(['locale' => $locale])->get('/calculateur');

            $response->assertOk();
            $response->assertSee($expected[$locale], false);
            $response->assertSee($expectedHours[$locale], false);
        }
    }
}
