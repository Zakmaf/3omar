<?php

namespace Tests\Feature\Api\V1;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L'API v1 applique l'exercice demandé dans les deux sens. La réduction pour
 * charges de famille varie par exercice, pas par type de client.
 */
class ExercicesApiV1Test extends TestCase
{
    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function modes(): array
    {
        return [
            'brut vers net' => ['/api/v1/simuler/brut-vers-net', ['salaire_base' => 20000, 'type_frais_pro' => 'commun']],
            'net vers brut' => ['/api/v1/simuler/net-vers-brut', ['net_cible' => 15000, 'type_frais_pro' => 'commun']],
        ];
    }

    /**
     * @param  array<string, mixed>  $requete
     */
    #[DataProvider('modes')]
    public function test_une_requete_explicite_en_2027_applique_le_profil_adopte(string $route, array $requete): void
    {
        $profil = config('payroll.exercices.2027');

        $this->postJson($route, $requete + ['exercice' => 2027])
            ->assertOk()
            ->assertJsonPath('exercice', 2027)
            ->assertJsonPath('reference_fiscale.statut', $profil['statut'])
            ->assertJsonPath('reference_fiscale.periode', $profil['periode'])
            ->assertJsonPath('reference_fiscale.reference_ir', $profil['reference_ir']);
    }

    /**
     * @param  array<string, mixed>  $requete
     */
    #[DataProvider('modes')]
    public function test_un_exercice_2026_explicite_reste_reproductible(string $route, array $requete): void
    {
        $this->postJson($route, $requete + ['exercice' => 2026])
            ->assertOk()
            ->assertJsonPath('exercice', 2026)
            ->assertJsonPath('reference_fiscale.statut', 'en_vigueur');
    }

    /**
     * @return array<string, array{int, bool, float, float}>
     */
    public static function personnes(): array
    {
        return [
            '2 personnes' => [1, true, 116.67, 100.0],
            '6 personnes' => [5, true, 350.0, 300.0],
            '7 personnes' => [6, true, 350.0, 300.0],
        ];
    }

    #[DataProvider('personnes')]
    public function test_la_reduction_pour_charges_de_famille_suit_l_exercice(int $enfants, bool $conjoint, float $attendu2027, float $attendu2026): void
    {
        $requete = ['salaire_base' => 20000, 'type_frais_pro' => 'commun', 'nb_enfants' => $enfants, 'conjoint_charge' => $conjoint];

        $this->postJson('/api/v1/simuler/brut-vers-net', $requete + ['exercice' => 2027])
            ->assertOk()
            ->assertJsonPath('exercice', 2027)
            ->assertJsonPath('charges_famille', $this->montant($attendu2027));

        $this->postJson('/api/v1/simuler/brut-vers-net', $requete + ['exercice' => 2026])
            ->assertOk()
            ->assertJsonPath('exercice', 2026)
            ->assertJsonPath('charges_famille', $this->montant($attendu2026));
    }

    /**
     * Le JSON ne conserve pas la partie décimale nulle (350.0 devient 350) :
     * comparaison du montant en MAD, au centime.
     */
    private function montant(float $attendu): \Closure
    {
        return fn ($valeur): bool => is_numeric($valeur) && round((float) $valeur, 2) === $attendu;
    }

    public function test_aller_retour_api_2027_avec_personnes_a_charge(): void
    {
        $commun = ['type_frais_pro' => 'commun', 'nb_enfants' => 1, 'conjoint_charge' => true, 'exercice' => 2027];

        $aller = $this->postJson('/api/v1/simuler/brut-vers-net', $commun + ['salaire_base' => 20000])
            ->assertOk()
            ->assertJsonPath('exercice', 2027)
            ->assertJsonPath('charges_famille', $this->montant(116.67));

        $retour = $this->postJson('/api/v1/simuler/net-vers-brut', $commun + ['net_cible' => $aller->json('salaire_net')])
            ->assertOk()
            ->assertJsonPath('exercice', 2027)
            ->assertJsonPath('resolution_net.converge', true)
            ->assertJsonPath('charges_famille', $this->montant(116.67));

        $this->assertEqualsWithDelta(20000, (float) $retour->json('input.salaire_base'), 1.0, 'Brut retrouvé sous le même exercice.');
    }
}
