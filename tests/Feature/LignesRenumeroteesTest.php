<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

/**
 * Après une suppression, le formulaire envoie des lignes répétables trouées,
 * par exemple les clés 0 et 2. Elles sont renumérotées dans l'ordre reçu avant
 * la validation (#57) : l'erreur nomme la ligne affichée et les lignes
 * restituées repartent de 0, comme celles d'un lien de partage.
 */
class LignesRenumeroteesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $heures
     * @param  array<int|string, array<string, mixed>>  $indemnites
     */
    private function saisie(array $heures, array $indemnites): array
    {
        return [
            'mode' => 'gross_to_net',
            'salaire_base' => 10000,
            'type_frais_pro' => 'commun',
            'heures_sup' => $heures,
            'indemnites' => $indemnites,
        ];
    }

    public function test_un_refus_nomme_la_ligne_affichee_et_restitue_des_cles_sans_trou(): void
    {
        $this->withSession(['locale' => 'fr'])
            ->from('/calculateur')
            ->post('/calculateur/calculer', $this->saisie(
                [0 => ['type' => 'semaine_diurne', 'nb_heures' => 2], 2 => ['type' => 'repos_diurne', 'nb_heures' => 745]],
                [0 => ['type' => 'transport', 'montant' => 100], 2 => ['type' => 'outillage', 'montant' => 60]],
            ))
            ->assertRedirect('/calculateur')
            ->assertSessionHasErrors(['heures_sup.1.nb_heures'])
            ->assertSessionDoesntHaveErrors(['heures_sup.2.nb_heures']);

        $this->assertStringContainsString('(ligne 2)', session('errors')->first('heures_sup.1.nb_heures'));
        $this->assertEquals(
            [['type' => 'semaine_diurne', 'nb_heures' => 2], ['type' => 'repos_diurne', 'nb_heures' => 745]],
            session()->getOldInput('heures_sup'),
        );
        $this->assertEquals(
            [['type' => 'transport', 'montant' => 100], ['type' => 'outillage', 'montant' => 60]],
            session()->getOldInput('indemnites'),
        );
    }

    public function test_une_saisie_trouee_donne_le_meme_calcul_et_le_meme_lien_que_sans_trou(): void
    {
        $heures = [['type' => 'semaine_diurne', 'nb_heures' => 2], ['type' => 'repos_diurne', 'nb_heures' => 4]];
        $indemnites = [['type' => 'transport', 'montant' => 100], ['type' => 'outillage', 'montant' => 60]];

        $continue = $this->post('/calculateur/calculer', $this->saisie($heures, $indemnites))->assertOk();
        $trouee = $this->post('/calculateur/calculer', $this->saisie(
            [0 => $heures[0], 3 => $heures[1]],
            [1 => $indemnites[0], 4 => $indemnites[1]],
        ))->assertOk();

        $this->assertEquals($continue->viewData('r'), $trouee->viewData('r'));
        $this->assertSame($continue->viewData('share_payload'), $trouee->viewData('share_payload'));
    }
}
