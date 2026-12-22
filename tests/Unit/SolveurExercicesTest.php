<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use Tests\TestCase;

/**
 * Convergence du solveur net vers brut sur l'exercice demandé (issue #281).
 */
class SolveurExercicesTest extends TestCase
{
    public function test_le_solveur_converge_sur_l_exercice_demande(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        $netCible = 15000.0;

        $r = $moteur->resoudreDepuisNet(['net_cible' => $netCible, 'type_frais_pro' => 'commun', 'exercice' => 2027]);

        $this->assertTrue($r['resolution_net']['converge']);
        $this->assertSame(2027, $r['exercice']);
        $this->assertEqualsWithDelta($netCible, $r['salaire_net'], 0.01);

        $recalcul = $moteur->calculer([
            'salaire_base' => $r['input']['salaire_base'],
            'type_frais_pro' => 'commun',
            'exercice' => 2027,
        ]);
        $this->assertSame($r['salaire_net'], $recalcul['salaire_net']);
    }

    public function test_le_solveur_refuse_un_exercice_retire(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(PayrollCalculatorService::class)->resoudreDepuisNet(['net_cible' => 15000, 'type_frais_pro' => 'commun', 'exercice' => 2026]);
    }
}
