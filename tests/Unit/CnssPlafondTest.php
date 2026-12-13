<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CnssPlafondTest extends TestCase
{
    /** @return array<string, array{int, int}> */
    public static function voisinsDuPlafond(): array
    {
        // Écarts en centimes : un centime révèle la base, un dirham les cotisations arrondies.
        return [
            'un dirham sous le plafond' => [-100, -100],
            'un centime sous le plafond' => [-1, -1],
            'au plafond' => [0, 0],
            'un centime au-dessus du plafond' => [1, 0],
            'un dirham au-dessus du plafond' => [100, 0],
        ];
    }

    #[DataProvider('voisinsDuPlafond')]
    public function test_seules_les_deux_cotisations_cnss_sont_plafonnees(int $ecartSocial, int $ecartCnss): void
    {
        $plafond = (float) config('payroll.cnss.plafond');
        $assietteSociale = round($plafond + $ecartSocial / 100, 2);
        $assietteCnss = round($plafond + $ecartCnss / 100, 2);
        $salarie = round($assietteCnss * config('payroll.cnss.taux'), 2);
        $patronal = round($assietteCnss * config('payroll.cnss.taux_patronal'), 2);

        $resultat = app(PayrollCalculatorService::class)->calculer([
            'salaire_base' => $assietteSociale,
            'type_frais_pro' => 'commun',
        ]);

        self::assertSame($assietteSociale, $resultat['assiette_sociale'], 'Assiette sociale');
        self::assertSame($assietteCnss, (float) $resultat['assiette_cnss'], 'Assiette CNSS salarié');
        self::assertSame($salarie, $resultat['cotisation_cnss'], 'Cotisation CNSS salarié');
        self::assertSame($patronal, $resultat['cout_cnss_patronal'], 'Cotisation CNSS employeur');
        self::assertSame(round($assietteSociale * config('payroll.amo.taux'), 2), $resultat['cotisation_amo'], 'AMO salarié non plafonnée');
        self::assertSame(round($assietteSociale * config('payroll.allocations_familiales.taux_patronal'), 2), $resultat['cout_af_patronal'], 'Allocations familiales non plafonnées');
    }
}
