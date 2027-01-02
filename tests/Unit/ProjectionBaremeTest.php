<?php

namespace Tests\Unit;

use App\Services\PayrollCalculatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProjectionBaremeTest extends TestCase
{
    /**
     * Cas synthétiques calculés par tranche, CGI 247-XXXXVII-1 et 2 et 74-I
     * (LF 60-26, BO n° 7568 bis, p. 9554, 9555 et 9545).
     * RNI annuel, personnes, réduction mensuelle, IR brut annuel et net mensuel
     * de référence, puis IR annuel, IR mensuel et écarts attendus en 2028.
     */
    public static function cas(): array
    {
        return [
            'seuil exonéré' => [60000, 0, 0, 0, 0, 0, 0, 0, 0],
            'fin de la tranche commune' => [80000, 0, 0, 2000, 166.67, 2000, 166.67, 0, 0],
            'écart annuel seul' => [80001, 0, 0, 2000.20, 166.68, 2000.10, 166.68, 0, 0.10],
            'deux arrondis mensuels distincts' => [100000, 2, 116.67, 6000, 383.33, 2600, 216.66, 166.67, 2000],
            'demi-centime au-dessus du seuil' => [100000.02, 0, 0, 6000.01, 500, 4000.01, 333.33, 166.67, 2000],
            'réduction annuelle exacte et plancher' => [91000, 5, 291.67, 4200, 58.33, 0, 0, 58.33, 700],
            'plafond au-delà de six personnes' => [100000, 7, 350, 6000, 150, 0, 0, 150, 1800],
        ];
    }

    #[DataProvider('cas')]
    public function test_les_ecarts_annuel_et_mensuel_sont_independants(
        float $rni,
        int $personnes,
        float $reduction,
        float $brutAnnuel,
        float $irNet,
        float $annuel,
        float $mensuel,
        float $gainMensuel,
        float $gainAnnuel,
    ): void {
        $projection = app(PayrollCalculatorService::class)->projectionIr([
            'exercice' => 2027,
            'rni_annuel_net' => $rni,
            'nb_personnes' => $personnes,
            'charges_famille' => $reduction,
            'ir_annuel_brut' => $brutAnnuel,
            'ir_net' => $irNet,
            'salaire_net' => 9000.0,
        ]);

        $ligne = $projection['lignes'][2028];
        $this->assertSame($annuel, $ligne['ir_annuel']);
        $this->assertSame($mensuel, $ligne['ir_mensuel']);
        $this->assertSame($gainMensuel, $ligne['gain_mensuel']);
        $this->assertSame($gainAnnuel, $ligne['gain_annuel']);
        $this->assertSame(round(9000 + $gainMensuel, 2), $ligne['net_indicatif']);
        $this->assertSame($gainMensuel === 0.0 ? null : 2028, $projection['premier_changement']);
    }

    public function test_le_palier_est_le_dernier_changement_mensuel(): void
    {
        $moteur = app(PayrollCalculatorService::class);
        // Cas témoin de la #526, CGI 247-XXXXVII et 73-I.
        $resultat = $moteur->calculer(['exercice' => 2027, 'salaire_base' => 20000, 'type_frais_pro' => 'commun']);
        $projection = $moteur->projectionIr($resultat);

        $this->assertSame(2030, $projection['dernier_changement']);
        $this->assertSame($projection['lignes'][2030], $projection['lignes'][2031]);
        $this->assertSame(round($resultat['salaire_net'] + 1748.29, 2), $projection['lignes'][2031]['net_indicatif']);
    }
}
