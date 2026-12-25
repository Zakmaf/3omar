<?php

namespace Tests\Feature;

use App\Services\PresentationIndemnites;
use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Indemnités et avantages dans l'API, le formulaire, le résultat et la documentation (#158, #17, #57). */
class IndemnitesTraitementsWebTest extends TestCase
{
    private const SAISIE = ['type_frais_pro' => 'commun', 'salaire_base' => 8000];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    public function test_deux_indemnites_incompatibles_sont_refusees_sur_la_seconde_ligne(): void
    {
        foreach ([['transport', 'transport_hors_urbain'], ['titres_restaurant', 'panier']] as [$a, $b]) {
            $saisie = self::SAISIE + ['indemnites' => [['type' => $a, 'montant' => 100], ['type' => $b, 'montant' => 100]]];

            $this->postJson('/api/v1/simuler/brut-vers-net', $saisie)->assertUnprocessable()
                ->assertJsonValidationErrors('indemnites.1.type')->assertJsonMissingValidationErrors('indemnites.0.type');
            $this->from('/calculateur')->post('/calculateur/calculer', $saisie)->assertSessionHasErrors('indemnites.1.type')
                ->assertSessionDoesntHaveErrors('indemnites.0.type');
        }

        $this->postJson('/api/v1/simuler/brut-vers-net', self::SAISIE + ['indemnites' => [
            ['type' => 'transport', 'montant' => 100], ['type' => 'panier', 'montant' => 100],
        ]])->assertOk();
    }

    public function test_l_api_distingue_l_ir_le_social_et_la_nature(): void
    {
        $this->postJson('/api/v1/simuler/brut-vers-net', self::SAISIE + ['jours_travailles' => 20, 'indemnites' => [['type' => 'titres_restaurant', 'montant' => 800]]])
            ->assertOk()
            ->assertJsonPath('detail_indemnites.0.nature', true)
            ->assertJsonPath('detail_indemnites.0.excedent', 0)
            ->assertJsonPath('detail_indemnites.0.excedent_social', 83.2)
            ->assertJsonPath('total_avantages_nature', 800);

        $this->postJson('/api/v1/simuler/brut-vers-net', self::SAISIE + ['aides_sociales_deja_versees' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors('aides_sociales_deja_versees');
    }

    #[DataProvider('langues')]
    public function test_chaque_type_a_un_nom_et_une_aide_dans_la_langue_active(string $langue): void
    {
        app()->setLocale($langue);
        $types = app(PresentationIndemnites::class)->toutes();
        $this->assertSame(array_keys(config('payroll.indemnites')), array_keys($types));

        foreach ($types as $type => $texte) {
            foreach (['label', 'ir', 'social', 'aide'] as $cle) {
                $this->assertStringNotContainsString('ui.', $texte[$cle], "{$langue} {$type} {$cle}");
                $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $texte[$cle], "{$langue} {$type} {$cle}");
            }
            if ($langue !== 'fr') {
                $this->assertNotSame(trans("ui.allowances.types.{$type}.label", [], 'fr'), $texte['label'], "{$langue} {$type}");
            }
        }

        $documentation = $this->withSession(['locale' => $langue])->get('/documentation')->assertOk();
        foreach ($types as $texte) {
            $documentation->assertSee($texte['label'])->assertSee($texte['ir']);
        }
    }

    #[DataProvider('langues')]
    public function test_le_bulletin_montre_les_deux_regimes_et_reprend_la_nature(string $langue): void
    {
        $page = $this->withSession(['locale' => $langue])->post('/calculateur/calculer', self::SAISIE + ['indemnites' => [
            ['type' => 'voiture_fonction', 'montant' => 900], ['type' => 'outillage', 'montant' => 200],
        ]])->assertOk();

        $page->assertSee('data-avantages-nature', false)
            ->assertSee('data-indemnite="voiture_fonction"', false)
            ->assertSee(trans('ui.allowances.types.outillage.label', [], $langue))
            ->assertSee(trans('ui.result.in_kind_line', [], $langue));

        $this->post('/calculateur/calculer', self::SAISIE)->assertOk()->assertDontSee('data-avantages-nature', false);
    }

    public function test_un_lien_restitue_les_lignes_leur_aide_et_le_cumul(): void
    {
        $lien = app(SimulationCodec::class)->encode(self::SAISIE + [
            'indemnites' => [['type' => 'aide_sociale', 'montant' => 2000]], 'aides_sociales_deja_versees' => 2000, 'avantages_cnss' => 300,
        ]);

        $this->get('/calculateur?s='.$lien)->assertOk()
            ->assertSee(app(PresentationIndemnites::class)->toutes()['aide_sociale']['aide'])
            ->assertSee('name="aides_sociales_deja_versees"', false)
            ->assertSee('value="2000"', false)
            ->assertSee('id="step-avantages-cnss"', false);
    }
}
