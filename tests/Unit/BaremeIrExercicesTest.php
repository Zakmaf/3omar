<?php

namespace Tests\Unit;

use App\Services\ExercicesFiscaux;
use App\Services\PayrollCalculatorService;
use Tests\TestCase;

/**
 * Barème IR annuel de l'exercice par défaut (issue #281, epic #280).
 *
 * Donnée synthétique : RNI annuel net de 196 350,36 MAD, celui du profil
 * 20 000 MAD de base mensuelle sans autre élément.
 *
 * Montant attendu, calculé à la main depuis l'art. 247-XXXXVII-1 du CGI
 * (BO n° 7568 bis, p. 9554), tranche au-delà de 180 000, déduction dérivée par
 * continuité : 6 000 + 8 000 + 14 000 + 5 400 = 33 400
 *    196 350,36 x 37 % - 33 400 = 39 249,63
 */
class BaremeIrExercicesTest extends TestCase
{
    public function test_le_bareme_2027_s_applique_avec_ou_sans_exercice_explicite(): void
    {
        $calculator = app(PayrollCalculatorService::class);
        $methode = new \ReflectionMethod(PayrollCalculatorService::class, 'appliquerBareme');

        $explicite = $methode->invoke($calculator, 196350.36, app(ExercicesFiscaux::class)->parametre(2027, 'ir_baremes'));

        $this->assertSame(39249.63, $explicite['montant']);
        $this->assertSame($explicite, $methode->invoke($calculator, 196350.36, config('payroll.ir.baremes')));
    }
}
