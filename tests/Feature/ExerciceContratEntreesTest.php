<?php

namespace Tests\Feature;

use App\Services\PayrollCalculatorService;
use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contrat d'entrée du champ exercice (issue #281) aux quatre portes : API,
 * formulaire web, lien partagé (codec) et moteur direct (#297) :
 * - absent, null ou blanc : exercice par défaut, 2027, partout ;
 * - exercice retiré (2026) : refusé par l'API, le formulaire et le moteur,
 *   recalculé en 2027 pour un lien déjà partagé ;
 * - refus explicite des exercices inconnus, invalides ou non calculables,
 *   provenance exacte.
 */
class ExerciceContratEntreesTest extends TestCase
{
    private const METADONNEES = ['statut', 'source', 'reference_ir', 'periode', 'date_effet_projetee', 'validation_legale'];

    private const BRUT = ['salaire_base' => 20000, 'type_frais_pro' => 'commun'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    /**
     * Corps JSON envoyé tel quel, pour les littéraux que postJson réécrirait.
     */
    private function posterJsonBrut(string $uri, string $corps)
    {
        return $this->call('POST', $uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $corps);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function exercicesInvalides(): array
    {
        return [
            'texte' => ['abc'],
            'exercice retiré, entier' => [2026],
            'exercice retiré, chaîne' => ['2026'],
            'avant le premier exercice' => [1999],
            'après le dernier exercice' => [2032],
            'trajectoire du barème seule' => [2028],
            'tableau' => [[2027]],
            'booléen' => [true],
        ];
    }

    public function test_api_sans_exercice_ou_avec_une_valeur_absente_applique_2027_dans_les_deux_sens(): void
    {
        foreach (['/api/v1/simuler/brut-vers-net' => self::BRUT, '/api/v1/simuler/net-vers-brut' => ['net_cible' => 15000, 'type_frais_pro' => 'commun']] as $uri => $corps) {
            $explicite = $this->postJson($uri, $corps + ['exercice' => 2027])->assertOk();

            foreach ([[], ['exercice' => null], ['exercice' => ''], ['exercice' => '   ']] as $variante) {
                $reponse = $this->postJson($uri, $corps + $variante)
                    ->assertOk()
                    ->assertJsonPath('exercice', 2027)
                    ->assertJsonPath('reference_fiscale.statut', 'publie');

                foreach (['sbi', 'salaire_net', 'ir_net', 'regime_fp', 'reference_fiscale'] as $champ) {
                    $this->assertSame($explicite->json($champ), $reponse->json($champ), "{$uri} : {$champ}");
                }
            }
        }
    }

    #[DataProvider('exercicesInvalides')]
    public function test_api_refuse_un_exercice_invalide_sur_le_seul_champ_exercice(mixed $exercice): void
    {
        $response = $this->postJson('/api/v1/simuler/brut-vers-net', self::BRUT + ['exercice' => $exercice]);

        $response->assertStatus(422);
        $this->assertSame(['exercice'], array_keys($response->json('errors') ?? []));
    }

    public function test_api_refuse_un_exercice_decimal_envoye_en_json_brut(): void
    {
        $response = $this->posterJsonBrut(
            '/api/v1/simuler/brut-vers-net',
            '{"salaire_base":20000,"type_frais_pro":"commun","exercice":2027.5}',
        );

        $response->assertStatus(422);
        $this->assertSame(['exercice'], array_keys($response->json('errors') ?? []));
    }

    /**
     * postJson réécrirait 2027.0 en entier : le littéral décimal est envoyé tel
     * quel. Le contrat d'entrée strict, déjà implémenté, exige un entier.
     */
    public function test_api_refuse_le_litteral_decimal_2027_0_envoye_en_json_brut(): void
    {
        $corps = json_encode(self::BRUT + ['exercice' => 2027.0], JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('"exercice":2027.0', $corps, 'Le corps porte bien le littéral décimal.');

        foreach (['/api/v1/simuler/brut-vers-net', '/api/v1/simuler/net-vers-brut'] as $uri) {
            $response = $this->posterJsonBrut($uri, $corps);

            $response->assertStatus(422);
            $this->assertArrayHasKey('exercice', $response->json('errors') ?? [], "{$uri} : refus porté par le champ exercice");
        }
    }

    public function test_web_refuse_un_projet_et_accepte_un_exercice_vide(): void
    {
        $this->from('/calculateur')
            ->post('/calculateur/calculer', self::BRUT + ['mode' => 'gross_to_net', 'exercice' => '2028'])
            ->assertRedirect('/calculateur')
            ->assertSessionHasErrors('exercice');

        $response = $this->post('/calculateur/calculer', self::BRUT + ['mode' => 'gross_to_net', 'exercice' => ''])
            ->assertOk()
            ->assertSessionHasNoErrors();
        $this->assertSame(2027, $response->viewData('r')['exercice'], 'Exercice vide au POST : 2027.');
    }

    public function test_le_decodage_d_un_ancien_lien_applique_l_exercice_par_defaut(): void
    {
        $codec = app(SimulationCodec::class);
        $scenario = self::BRUT + ['mode' => 'gross_to_net'];

        foreach ([[], ['exercice' => null], ['exercice' => '  '], ['exercice' => 2026], ['exercice' => '2026']] as $exercice) {
            $payload = $codec->encode($scenario + $exercice);
            $decode = $codec->decode($payload);

            $this->assertNotNull($decode, json_encode($exercice));
            $this->assertSame(2027, $decode['exercice'], json_encode($exercice));
            $this->assertEquals(20000, $decode['salaire_base'], 'Même saisie.');
            $this->assertTrue($codec->estRecalcule($payload), 'Recalcul signalé.');
        }
    }

    public function test_le_lien_partage_conserve_2027_et_refuse_les_invalides(): void
    {
        $codec = app(SimulationCodec::class);
        $scenario = self::BRUT + ['mode' => 'gross_to_net'];

        $actuel = $codec->encode($scenario + ['exercice' => 2027]);
        $this->assertEquals(2027, $codec->decode($actuel)['exercice'] ?? null);
        $this->assertFalse($codec->estRecalcule($actuel));

        foreach ([2028, 2099, 'abc'] as $refuse) {
            $payload = $codec->encode($scenario + ['exercice' => $refuse]);
            $this->assertNull($codec->decode($payload), "{$refuse} : refusé");
            $this->assertFalse($codec->estRecalcule($payload), "{$refuse} : jamais recalculé");
        }
        $this->assertFalse($codec->estRecalcule('illisible'));
        $this->assertFalse($codec->estRecalcule(null));
    }

    public function test_le_moteur_direct_refuse_un_projet_ou_un_exercice_inconnu_avant_tout_calcul(): void
    {
        $moteur = app(PayrollCalculatorService::class);

        foreach ([
            2028 => __('ui.validation.exercise_not_calculable', ['exercice' => 2028]),
            2026 => __('ui.validation.exercise_unknown', ['exercice' => 2026]),
            1999 => __('ui.validation.exercise_unknown', ['exercice' => 1999]),
        ] as $exercice => $message) {
            try {
                $moteur->calculer(self::BRUT + ['exercice' => $exercice]);
                $this->fail("calculer() doit refuser l'exercice {$exercice}.");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($message, $e->getMessage());
            }

            try {
                $moteur->resoudreDepuisNet(['net_cible' => 15000, 'type_frais_pro' => 'commun', 'exercice' => $exercice]);
                $this->fail("resoudreDepuisNet() doit refuser l'exercice {$exercice}.");
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }
    }

    public function test_le_moteur_expose_exactement_les_six_metadonnees_du_profil(): void
    {
        $profil = config('payroll.exercices.2027');

        foreach ([[], ['exercice' => null], ['exercice' => 2027]] as $variante) {
            $resultat = app(PayrollCalculatorService::class)->calculer(self::BRUT + $variante);

            $this->assertSame(2027, $resultat['exercice']);
            $this->assertSame(self::METADONNEES, array_keys($resultat['reference_fiscale']));
            foreach (self::METADONNEES as $cle) {
                $this->assertSame($profil[$cle], $resultat['reference_fiscale'][$cle], $cle);
            }
        }
    }

    public function test_le_schema_openapi_declare_la_provenance_reelle(): void
    {
        $spec = json_decode(file_get_contents(public_path('api/docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $resultat = $spec['components']['schemas']['SimulationResult']['properties'];

        $this->assertSame('integer', $resultat['exercice']['type']);

        $declarees = array_keys($resultat['reference_fiscale']['properties']);
        $reelles = array_keys($this->postJson('/api/v1/simuler/brut-vers-net', self::BRUT)->json('reference_fiscale'));
        sort($declarees);
        sort($reelles);

        $this->assertSame($reelles, $declarees);
    }
}
