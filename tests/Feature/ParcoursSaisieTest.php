<?php

namespace Tests\Feature;

use App\Services\ParcoursSaisie;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

/** Parcours de saisie par public (#212, #48) : affichage seul, sans effet sur le calcul. */
class ParcoursSaisieTest extends TestCase
{
    public function test_chaque_public_classe_toutes_les_rubriques_du_formulaire(): void
    {
        preg_match_all('/id="(step-[a-z-]+)"(?: open)? data-step-section/', $this->get('/calculateur')->assertOk()->getContent(), $rubriques);

        foreach (ParcoursSaisie::NIVEAUX as $public => $niveaux) {
            $this->assertEqualsCanonicalizing($rubriques[1], array_keys($niveaux), $public);
            $this->assertSame([], array_diff($niveaux, ['direct', 'question', 'autres']), $public);
        }
    }

    public function test_un_public_inconnu_ou_mal_forme_vaut_salarie(): void
    {
        foreach (['/calculateur', '/calculateur?public=pirate', '/calculateur?public[]=employeur'] as $url) {
            $this->assertMatchesRegularExpression('/id="public_salarie"[^>]*checked/', $this->get($url)->assertOk()->getContent(), $url);
        }
        $this->assertMatchesRegularExpression('/id="public_employeur"[^>]*checked/', $this->get('/calculateur?public=employeur')->getContent());
    }

    public function test_le_public_ne_change_ni_le_calcul_ni_le_lien_partage(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $liens = [];

        foreach ([[], ['public' => 'salarie'], ['public' => 'paie'], ['public' => 'employeur'], ['public' => ['x']]] as $choix) {
            $reponse = $this->post('/calculateur/calculer', ['salaire_base' => 10000, 'type_frais_pro' => 'commun', 'mutuelle_patronale' => 300] + $choix)->assertOk();
            $liens[] = $reponse->viewData('share_payload');
            $resultats[] = $reponse->viewData('r');
        }

        $this->assertCount(1, array_unique($liens));
        $this->assertCount(1, array_unique(array_map('serialize', $resultats)));
    }

    public function test_les_charges_employeur_sont_inconnues_sur_un_formulaire_neuf_seulement(): void
    {
        $inconnus = fn (string $html): int => preg_match_all('/name="[a-z_]+_inconnu" id="[a-z_]+" value="1"/', $html);
        $this->assertSame(5, $inconnus($this->get('/calculateur')->getContent()));

        // Un ancien lien qui ne dit rien des charges garde son sens : zéro, pas inconnu.
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $lien = $this->post('/calculateur/calculer', ['salaire_base' => 9000, 'type_frais_pro' => 'commun'])->viewData('share_payload');
        $this->assertSame(0, $inconnus($this->get('/calculateur?s='.$lien)->assertOk()->getContent()));
    }
}
