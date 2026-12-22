<?php

namespace Tests\Feature\Api\V1;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Un exercice fiscal explicite est une vraie entrée de l'API (issue #281).
 *
 * Les profils 2028 à 2031 ne portent que la trajectoire du barème, sans frais
 * professionnels. Un calcul complet demandé pour un tel exercice est refusé sur
 * le champ `exercice`, jamais servi avec les paramètres d'un autre exercice. Le
 * reste de la requête est valide : seul ce champ doit être en erreur.
 */
class ExerciceIncompletApiTest extends TestCase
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
    public function test_exercice_sans_frais_professionnels_parametres_est_refuse(string $route, array $requete): void
    {
        $this->assertNull(
            config('payroll.exercices.2028.frais_pro'),
            'Prémisse : les frais professionnels du profil 2028 ne sont pas paramétrés.',
        );

        $response = $this->postJson($route, $requete + ['exercice' => 2028]);

        $response->assertStatus(422);
        $this->assertSame(
            ['exercice'],
            array_keys($response->json('errors') ?? []),
            'Seul le champ exercice est en erreur : le reste de la requête est valide.',
        );
    }
}
