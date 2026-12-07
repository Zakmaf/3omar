<?php

namespace Tests\Feature\Api\V1;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Exercice des nouvelles requêtes API sans exercice (décision du propriétaire,
 * issues #349 et #297) et réduction pour charges de famille 2027 exposée par
 * l'API v1.
 *
 * Contrat attendu, sans nouvelle version majeure de l'API :
 * - une nouvelle requête brut vers net ou net vers brut SANS champ exercice
 *   est calculée sous l'exercice 2027 (loi de finances n° 60-26, texte
 *   adopté) : `exercice` vaut 2027 et `reference_fiscale` est celle du profil
 *   2027 ;
 * - `exercice: 2026` explicite reste accepté et reproduit strictement le
 *   calcul historique (100,00 MAD de réduction pour 2 personnes) ;
 * - pour 2 / 6 / 7 personnes à 20 000 MAD, la réduction 2027 vaut
 *   116,67 / 350,00 / 350,00 MAD par mois.
 *
 * Aucune valeur de profil n'est recopiée : la provenance attendue est lue dans
 * config('payroll.exercices.2027'). Données synthétiques uniquement.
 *
 * Statut attendu au prochain run : ROUGE pour le défaut 2027 et toute
 * réduction 2027 ; VERT pour les gardes 2026 explicites.
 */
class Exercice2027DefautApiTest extends TestCase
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
    public function test_une_nouvelle_requete_sans_exercice_est_calculee_en_2027(string $route, array $requete): void
    {
        $profil = config('payroll.exercices.2027');

        $this->postJson($route, $requete)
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

        $this->postJson('/api/v1/simuler/brut-vers-net', $requete)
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
        $commun = ['type_frais_pro' => 'commun', 'nb_enfants' => 1, 'conjoint_charge' => true];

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
