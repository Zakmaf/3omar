<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class AmoBulletinTest extends TestCase
{
    private const CAS = ['salaire_base' => 10000, 'type_frais_pro' => 'commun'];

    public function test_le_detail_employeur_affiche_la_base_reellement_utilisee(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $page = $this->withSession(['locale' => 'fr'])
            ->post('/calculateur/calculer', self::CAS + ['avantages_cnss' => 500])->assertOk();

        $this->assertSame(10500.0, $page->viewData('r')['sbi']);
        $this->assertSame(411.0, $page->viewData('r')['cout_amo_patronal']);
        preg_match_all('~<tr class="row-patron"[^>]*>(.*?)</tr>~s', $page->getContent(), $lignes);
        foreach (['amo_employer', 'family_allowances', 'tfp'] as $cle) {
            $ligne = collect($lignes[1])->first(fn ($html) => str_contains($html, e(__('ui.result.'.$cle))));
            $this->assertNotNull($ligne);
            $this->assertStringContainsString('10 000,00', $ligne);
            $this->assertStringNotContainsString('10 500,00', $ligne);
        }
    }

    public function test_les_deux_routes_exposent_le_mode_et_les_parts(): void
    {
        $api = '/api/v1/simuler/';
        $input = ['amo_mode' => 'sans_prelevement', 'type_frais_pro' => 'commun'];
        $brut = $this->postJson($api.'brut-vers-net', $input + self::CAS)
            ->assertOk()->assertJsonPath('amo_mode', 'sans_prelevement')
            ->assertJsonPath('cotisation_amo', 0)->assertJsonPath('cout_amo_patronal', 411)
            ->assertJsonPath('amo_taux_patronal', 0.0411)->assertJsonCount(1, 'avertissements');
        $this->postJson($api.'net-vers-brut', $input + ['net_cible' => $brut->json('salaire_net')])
            ->assertOk()->assertJsonPath('amo_mode', 'sans_prelevement')
            ->assertJsonPath('resolution_net.converge', true)->assertJsonPath('cotisation_amo', 0)
            ->assertJsonPath('cout_amo_patronal', 411);

        $this->postJson($api.'brut-vers-net', self::CAS + ['amo_mode' => 'personnalise', 'amo_taux_salarie' => 1.5])
            ->assertOk()->assertJsonPath('cotisation_amo', 150)->assertJsonPath('cout_amo_patronal', 411);
    }

    public function test_les_liens_et_la_validation_distinguent_un_taux_omis_et_un_zero_declare(): void
    {
        $codec = app(SimulationCodec::class);
        foreach ([
            ['amo_mode' => 'exonere'],
            ['amo_mode' => 'personnalise'],
            ['amo_mode' => 'personnalise', 'amo_taux_salarie' => null],
        ] as $invalide) {
            $champ = $invalide['amo_mode'] === 'personnalise' ? 'amo_taux_salarie' : 'amo_mode';
            $this->postJson('/api/v1/simuler/brut-vers-net', self::CAS + $invalide)
                ->assertUnprocessable()->assertJsonValidationErrors($champ);
            $this->assertNull($codec->decode($codec->encode(self::CAS + $invalide)));
        }
        $ancien = self::CAS + ['amo_taux_salarie_personnalise' => true, 'amo_taux_salarie' => 0];
        $this->get('/calculateur?s='.$codec->encode($ancien))
            ->assertOk()->assertViewHas('simulation_restored', true)
            ->assertSee('value="sans_prelevement" selected', false);
    }

    public function test_l_exoneration_partielle_suit_l_api_le_lien_et_le_resultat(): void
    {
        $saisie = self::CAS + ['amo_mode' => 'sans_prelevement', 'amo_exoneration_partielle' => true];

        $this->postJson('/api/v1/simuler/brut-vers-net', $saisie)->assertOk()
            ->assertJsonPath('amo_exoneration_partielle', true)
            ->assertJsonPath('amo_taux_patronal', 0.0185)
            ->assertJsonPath('cout_amo_patronal', 185);
        $this->postJson('/api/v1/simuler/brut-vers-net', ['amo_exoneration_partielle' => 'peut-être'] + $saisie)
            ->assertUnprocessable()->assertJsonValidationErrors('amo_exoneration_partielle');

        $lien = app(SimulationCodec::class)->encode($saisie);
        $this->assertTrue((bool) app(SimulationCodec::class)->decode($lien)['amo_exoneration_partielle']);
        $this->get('/calculateur?s='.$lien)->assertOk()
            ->assertSee('<option value="1" selected>'.e(__('ui.calculator.amo_exemption_yes')), false);

        $this->withoutMiddleware(ValidateCsrfToken::class);
        foreach (['fr', 'en', 'ar', 'es'] as $langue) {
            $this->withSession(['locale' => $langue])->post('/calculateur/calculer', $saisie)->assertOk()
                ->assertSee(__('ui.result.amo_partial_exemption', [], $langue))
                ->assertDontSee(__('ui.result.amo_standard_assumed', [], $langue));
        }
    }
}
