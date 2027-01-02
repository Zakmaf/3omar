<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rejet des champs inconnus à la demande du client (#301) : l'en-tête
 * `Prefer: handling=strict` (RFC 7240, section 4.4) fait échouer la simulation
 * en 422. Sans cet en-tête, le contrat v1 ne change pas.
 */
class ModeStrictApiTest extends TestCase
{
    private const STRICT = ['Prefer' => 'handling=strict'];

    private const PREFERENCE = 'Preference-Applied';

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function sensDuCalcul(): array
    {
        return [
            'brut vers net' => ['/api/v1/simuler/brut-vers-net', ['salaire_base' => 9000, 'type_frais_pro' => 'commun'], 'net_cible'],
            'net vers brut' => ['/api/v1/simuler/net-vers-brut', ['net_cible' => 9000, 'type_frais_pro' => 'commun'], 'salaire_base'],
        ];
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function requetesConformes(): array
    {
        return array_map(fn (array $cas): array => array_slice($cas, 0, 2), self::sensDuCalcul());
    }

    #[DataProvider('sensDuCalcul')]
    public function test_sans_en_tete_un_champ_inconnu_reste_ignore(string $url, array $saisie, string $autreSens): void
    {
        $reference = $this->postJson($url, $saisie)->assertOk()->assertHeaderMissing(self::PREFERENCE)->json();

        foreach ([[], ['Prefer' => 'handling=lenient'], ['Prefer' => 'respond-async']] as $enTetes) {
            $reponse = $this->postJson($url, $saisie + ['champ_fictif' => 1, $autreSens => 1], $enTetes)
                ->assertOk()
                ->assertHeaderMissing(self::PREFERENCE);

            $this->assertSame($reference, $reponse->json());
        }
    }

    #[DataProvider('requetesConformes')]
    public function test_une_requete_conforme_donne_le_meme_resultat_en_mode_strict(string $url, array $saisie): void
    {
        $saisie += [
            'heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => 2]],
            'indemnites' => [['type' => 'transport', 'montant' => 500]],
            'autres_retenues' => 10,
            'mutuelle_patronale' => null,
        ];

        $reponse = $this->postJson($url, $saisie, self::STRICT)
            ->assertOk()
            ->assertHeader(self::PREFERENCE, 'handling=strict');

        $this->assertSame($this->postJson($url, $saisie)->json(), $reponse->json());
    }

    #[DataProvider('sensDuCalcul')]
    public function test_chaque_champ_inconnu_est_designe_par_son_chemin(string $url, array $saisie, string $autreSens): void
    {
        $reponse = $this->postJson($url, $saisie + [
            'champ_fictif' => 'valeur-fictive-racine',
            $autreSens => 8000,
            'mode' => 'gross_to_net',
            'heures_sup' => [
                ['type' => 'semaine_diurne', 'nb_heures' => 2],
                ['type' => 'semaine_diurne', 'nb_heures' => 1, 'taux' => 'valeur-fictive-ligne'],
            ],
            'indemnites' => [['type' => 'transport', 'montant' => 500, 'plafond' => 1]],
        ], self::STRICT);

        $this->assertRefus($reponse, ['champ_fictif', $autreSens, 'mode', 'heures_sup.1.taux', 'indemnites.0.plafond']);
        $this->assertSame('The champ_fictif field is not accepted by this endpoint.', $reponse->json('detail'));
        $this->assertStringNotContainsString('valeur-fictive', $reponse->getContent());
    }

    /**
     * Des lignes mal formées sont ignorées sans en-tête. En mode strict, un objet
     * envoyé à la place de la liste ou une ligne scalaire est un refus.
     */
    #[DataProvider('requetesConformes')]
    public function test_une_ligne_qui_n_est_pas_un_objet_est_refusee(string $url, array $saisie): void
    {
        $objet = $saisie + ['indemnites' => ['type' => 'transport', 'montant' => 600]];
        $scalaire = $saisie + ['heures_sup' => [['type' => 'semaine_diurne', 'nb_heures' => 1], 5]];

        $this->postJson($url, $objet)->assertOk();
        $this->postJson($url, $scalaire)->assertOk();

        $this->assertRefus($this->postJson($url, $objet, self::STRICT), ['indemnites.type', 'indemnites.montant']);
        $this->assertRefus($this->postJson($url, $scalaire, self::STRICT), ['heures_sup.1']);
    }

    /** @return iterable<string, array{string, array<string, mixed>, string, list<string>}> */
    public static function lignesJsonRefusees(): iterable
    {
        $cas = [
            'deux tableaux vides' => ['"heures_sup":[[]],"indemnites":[[]]', ['heures_sup.0', 'indemnites.0']],
            'heures seules' => ['"heures_sup":[[]]', ['heures_sup.0']],
            'indemnités seules' => ['"indemnites":[[]]', ['indemnites.0']],
            'clés nommées' => [
                '"heures_sup":{"lundi":{},"mardi":[]},"indemnites":{"trajet":[]}',
                ['heures_sup.mardi', 'indemnites.trajet'],
            ],
            'après des objets valides' => [
                '"heures_sup":[{"type":"semaine_diurne","nb_heures":2},[]],"indemnites":[{},{"type":"transport","montant":500},[]]',
                ['heures_sup.1', 'indemnites.2'],
            ],
            'erreurs cumulées' => [
                '"heures_sup":[{"nb_heures":0},[]],"indemnites":[[],{"montant":0,"plafond":"valeur-fictive"}],"champ_fictif":"valeur-fictive"',
                ['heures_sup.0.type', 'heures_sup.1', 'indemnites.0', 'indemnites.1.type', 'indemnites.1.plafond', 'champ_fictif'],
            ],
            'scalaires' => ['"heures_sup":[5],"indemnites":[5]', ['heures_sup.0', 'indemnites.0']],
            'tableaux non vides' => ['"heures_sup":[[1]],"indemnites":[[1]]', ['heures_sup.0.0', 'indemnites.0.0']],
            'tableaux vides et non vides' => [
                '"heures_sup":[[1],[]],"indemnites":[[],[1]]',
                ['heures_sup.0.0', 'heures_sup.1', 'indemnites.0', 'indemnites.1.0'],
            ],
            'zéro sans type' => ['"heures_sup":[{"nb_heures":0}],"indemnites":[{"montant":0}]', ['heures_sup.0.type', 'indemnites.0.type']],
            'champ inconnu' => ['"heures_sup":[{"taux":"valeur-fictive"}]', ['heures_sup.0.taux']],
            'clé JSON interdite comme propriété PHP' => [
                '"heures_sup":[{},[]],"champ_fictif":{"\u0000cle":"valeur-fictive"}',
                ['heures_sup.1', 'champ_fictif'],
            ],
            'clés de ligne distinctes' => [
                '"indemnites":{"\u0000cle":[],"\u0001\u0000cle":{}}',
                ["indemnites.\0cle"],
            ],
        ];

        foreach (self::requetesConformes() as $sens => [$url, $saisie]) {
            foreach ($cas as $nom => [$lignes, $chemins]) {
                yield "$sens, $nom" => [$url, $saisie, $lignes, $chemins];
            }
        }
    }

    #[DataProvider('lignesJsonRefusees')]
    public function test_le_mode_strict_signale_les_chemins_exacts_des_lignes_json(string $url, array $saisie, string $lignes, array $chemins): void
    {
        $reponse = $this->envoyerLignesJson($url, $saisie, $lignes);

        $this->assertRefus($reponse, $chemins);
        $reponse->assertJsonMissingPath('resolution_net')->assertJsonMissingPath('salaire_brut_total');
        $this->assertStringNotContainsString('9000', $reponse->getContent());
        $this->assertStringNotContainsString('valeur-fictive', $reponse->getContent());
    }

    /** @return iterable<string, array{string, array<string, mixed>, string, ?string}> */
    public static function lignesJsonSansEffet(): iterable
    {
        foreach (self::requetesConformes() as $sens => [$url, $saisie]) {
            yield "$sens, objets vides" => [$url, $saisie, '"heures_sup":[{}],"indemnites":[{}]', 'handling=strict'];
            yield "$sens, collections vides" => [$url, $saisie, '"heures_sup":[],"indemnites":[]', 'handling=strict'];
            yield "$sens, quantités nulles" => [$url, $saisie, '"heures_sup":[{"nb_heures":null}],"indemnites":[{"montant":null}]', 'handling=strict'];
            yield "$sens, sans préférence" => [$url, $saisie, '"heures_sup":[[]],"indemnites":[[]]', null];
            yield "$sens, mode souple" => [$url, $saisie, '"heures_sup":[[]],"indemnites":[[]]', 'handling=lenient'];
        }
    }

    #[DataProvider('lignesJsonSansEffet')]
    public function test_les_lignes_json_sans_effet_preservent_la_simulation(string $url, array $saisie, string $lignes, ?string $prefer): void
    {
        $reference = $this->postJson($url, $saisie + ['exercice' => 2027])->assertOk()->assertJsonStructure(['salaire_net']);
        $reponse = $this->envoyerLignesJson($url, $saisie, $lignes, $prefer)->assertOk();

        if ($prefer === 'handling=strict') {
            $reponse->assertHeader(self::PREFERENCE, 'handling=strict');
        } else {
            $reponse->assertHeaderMissing(self::PREFERENCE);
        }

        $this->assertSame(
            $this->simulationSansLignesSaisies($reference),
            $this->simulationSansLignesSaisies($reponse, $lignes),
        );
    }

    #[DataProvider('requetesConformes')]
    public function test_le_mode_strict_accepte_les_lignes_valides_avec_des_cles_nommees_ou_numeriques(string $url, array $saisie): void
    {
        $heures = '{"type":"semaine_diurne","nb_heures":2}';
        $indemnite = '{"type":"transport","montant":500}';
        $numeriques = '"heures_sup":['.$heures.'],"indemnites":['.$indemnite.']';
        $nommees = '"heures_sup":{"lundi":'.$heures.'},"indemnites":{"trajet":'.$indemnite.'}';
        $listes = $this->envoyerLignesJson($url, $saisie, $numeriques)
            ->assertOk()
            ->assertHeader(self::PREFERENCE, 'handling=strict')
            ->assertJsonPath('detail_hs.0.nb_heures', 2)
            ->assertJsonPath('total_indemnites', 500);
        $objets = $this->envoyerLignesJson($url, $saisie, $nommees)
            ->assertOk()
            ->assertHeader(self::PREFERENCE, 'handling=strict');

        $this->assertSame(
            $this->simulationSansLignesSaisies($listes, $numeriques),
            $this->simulationSansLignesSaisies($objets, $nommees),
        );
    }

    /** Seules les deux collections varient dans input. On vérifie leur écho séparément. */
    private function simulationSansLignesSaisies(TestResponse $reponse, string $lignes = ''): array
    {
        $resultat = $reponse->json();
        $this->assertSame(
            json_decode('{'.$lignes.'}', true, flags: JSON_THROW_ON_ERROR),
            Arr::only($resultat['input'], ['heures_sup', 'indemnites']),
        );
        unset($resultat['input']['heures_sup'], $resultat['input']['indemnites']);

        return $resultat;
    }

    #[DataProvider('requetesConformes')]
    public function test_un_json_illisible_reste_un_400_en_mode_strict(string $url, array $saisie): void
    {
        $this->envoyerLignesJson($url, $saisie, '"heures_sup":[[]],"champ_fictif":"valeur-fictive",')
            ->assertStatus(400)
            ->assertHeaderMissing(self::PREFERENCE)
            ->assertExactJson([
                'type' => 'about:blank',
                'title' => 'Bad Request',
                'status' => 400,
                'detail' => 'The request body is not valid JSON.',
            ]);
    }

    /** Les lignes restent en JSON brut pour distinguer [] de {} à la réception (#511). */
    private function envoyerLignesJson(string $url, array $saisie, string $lignes, ?string $prefer = 'handling=strict'): TestResponse
    {
        $base = json_encode($saisie + ['exercice' => 2027], JSON_THROW_ON_ERROR);
        $corps = substr($base, 0, -1).','.$lignes.'}';
        $serveur = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($prefer !== null) {
            $serveur['HTTP_PREFER'] = $prefer;
        }

        return $this->call('POST', $url, server: $serveur, content: $corps);
    }

    public function test_les_autres_erreurs_de_validation_restent_listees(): void
    {
        $reponse = $this->postJson('/api/v1/simuler/brut-vers-net', ['type_frais_pro' => 'commun', 'champ_fictif' => 1], self::STRICT);

        $this->assertRefus($reponse, ['salaire_base', 'champ_fictif']);
        $this->assertSame('The salaire_base field is required.', $reponse->json('detail'));
    }

    /** @return array<string, array{string, bool}> */
    public static function ecrituresDeLaPreference(): array
    {
        return [
            'casse et espaces' => ['Handling = STRICT', true],
            'valeur entre guillemets' => ['handling="strict"', true],
            'liste de préférences' => ['respond-async, handling=strict; foo=bar, wait=10', true],
            'première occurrence retenue, stricte' => ['handling=strict, handling=lenient', true],
            'première occurrence retenue, souple' => ['handling=lenient, handling=strict', false],
            'valeur absente' => ['handling', false],
            'autre préférence' => ['return=minimal', false],
            'en-tête vide' => ['', false],
        ];
    }

    #[DataProvider('ecrituresDeLaPreference')]
    public function test_la_preference_est_lue_selon_la_rfc_7240(string $prefer, bool $strict): void
    {
        $reponse = $this->postJson('/api/v1/simuler/brut-vers-net', [
            'salaire_base' => 9000, 'type_frais_pro' => 'commun', 'champ_fictif' => 1,
        ], ['Prefer' => $prefer]);

        $strict ? $this->assertRefus($reponse, ['champ_fictif']) : $reponse->assertOk()->assertHeaderMissing(self::PREFERENCE);
    }

    /** Une clé qui n'est pas de l'UTF-8 valide ne doit pas empêcher d'écrire la réponse JSON. */
    public function test_une_cle_illisible_reste_un_refus(): void
    {
        $this->post('/api/v1/simuler/brut-vers-net', ['salaire_base' => 9000, 'type_frais_pro' => 'commun', "cle\xFF" => 1], self::STRICT)
            ->assertStatus(422)
            ->assertJsonPath('errors.cle?.0', 'The cle? field is not accepted by this endpoint.');
    }

    public function test_un_navigateur_peut_envoyer_la_preference_et_lire_la_reponse(): void
    {
        $this->options('/api/v1/simuler/brut-vers-net', [], [
            'Origin' => 'https://example.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type,prefer',
        ])->assertHeader('Access-Control-Allow-Headers', 'content-type, accept, x-requested-with, prefer');

        $this->postJson('/api/v1/simuler/brut-vers-net', ['salaire_base' => 9000, 'type_frais_pro' => 'commun'], self::STRICT + ['Origin' => 'https://example.com'])
            ->assertOk()
            ->assertHeader('Access-Control-Expose-Headers', self::PREFERENCE);
    }

    public function test_openapi_decrit_la_preference_sur_les_deux_routes(): void
    {
        $spec = json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        foreach (['/simuler/brut-vers-net', '/simuler/net-vers-brut'] as $route) {
            $operation = $spec['paths'][$route]['post'];

            $this->assertContains(['$ref' => '#/components/parameters/Prefer'], $operation['parameters'] ?? [], $route);
            $this->assertArrayHasKey(self::PREFERENCE, $operation['responses']['200']['headers'] ?? [], $route);
        }

        $parametre = $spec['components']['parameters']['Prefer'];
        $this->assertSame(['Prefer', 'header', false], [$parametre['name'], $parametre['in'], $parametre['required']]);
        $this->assertSame('handling=strict', $parametre['example']);
        $this->assertArrayHasKey(self::PREFERENCE, $spec['paths']['/simuler/brut-vers-net']['post']['responses']['422']['headers'] ?? []);
    }

    /** @param  list<string>  $champs */
    private function assertRefus(TestResponse $reponse, array $champs): void
    {
        $reponse->assertStatus(422)
            ->assertHeader(self::PREFERENCE, 'handling=strict')
            ->assertJsonPath('title', 'Unprocessable Content')
            ->assertJsonMissingPath('salaire_net');

        $this->assertEqualsCanonicalizing($champs, array_keys($reponse->json('errors')));
    }
}
