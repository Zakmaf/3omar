<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class RetraitePaiementTest extends TestCase
{
    private const CAS = [
        'type_frais_pro' => 'commun',
        'retraite_complementaire_mensuel' => 1000,
    ];

    public function test_les_deux_routes_api_distinguent_prelevement_et_deduction(): void
    {
        foreach ([
            ['paie', 1000, 12000, 14878.40],
            ['hors_paie', 0, 0, 15508.40],
            ['paie_sans_deduction', 1000, 0, 14508.40],
        ] as [$mode, $retenue, $deduction, $net]) {
            $input = self::CAS + ['rc_mode' => $mode, 'exercice' => 2026];
            $this->postJson('/api/v1/simuler/brut-vers-net', $input + ['salaire_base' => 20000])
                ->assertOk()
                ->assertJsonPath('rc_prelevee', $retenue)
                ->assertJsonPath('rc_deduite', $deduction)
                ->assertJsonPath('total_retenues', $retenue)
                ->assertJsonPath('salaire_net', $net);

            $inverse = $this->postJson('/api/v1/simuler/net-vers-brut', $input + ['net_cible' => $net])
                ->assertOk()
                ->assertJsonPath('rc_prelevee', $retenue)
                ->assertJsonPath('resolution_net.converge', true);
            $this->assertEqualsWithDelta(20000, $inverse->json('sbi'), 0.03);
        }
    }

    public function test_anciens_clients_et_liens_conservent_le_net_et_signalent_le_mode_manquant(): void
    {
        $input = self::CAS + ['salaire_base' => 20000];
        foreach ([$input, $input + ['rc_mode' => null]] as $archive) {
            $reponse = $this->postJson('/api/v1/simuler/brut-vers-net', $archive)
                ->assertOk()
                ->assertJsonPath('exercice', 2026)
                ->assertJsonPath('salaire_net', 15878.4)
                ->assertJsonPath('rc_prelevee', 0);
            $this->assertContains(__('ui.result.warning_rc_legacy', [], 'en'), $reponse->json('avertissements'));
        }

        $codec = app(SimulationCodec::class);
        $this->withSession(['locale' => 'fr'])->get('/calculateur?s='.$codec->encode($input))
            ->assertOk()
            ->assertViewHas('simulation_restored', true)
            ->assertSee('<option value="" selected>', false)
            ->assertSee(__('ui.calculator.rc_legacy'));
    }

    public function test_un_mode_inconnu_est_refuse_par_la_validation_et_les_liens(): void
    {
        $codec = app(SimulationCodec::class);
        foreach (['autre', ['paie'], true, 0] as $mode) {
            $saisie = self::CAS + ['rc_mode' => $mode, 'salaire_base' => 20000];
            $this->postJson('/api/v1/simuler/brut-vers-net', $saisie)
                ->assertUnprocessable()->assertJsonValidationErrors('rc_mode');
            $this->assertNull($codec->decode($codec->encode($saisie)));
        }
    }

    public function test_le_bulletin_le_partage_et_la_comparaison_rejouent_le_mode_choisi(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->withSession(['locale' => 'fr']);
        $codec = app(SimulationCodec::class);
        $liens = [];
        foreach (['paie' => 14878.40, 'hors_paie' => 15508.40, 'paie_sans_deduction' => 14508.40] as $mode => $net) {
            $saisie = self::CAS + ['salaire_base' => 20000, 'rc_mode' => $mode, 'exercice' => 2026];
            $page = $this->post('/calculateur/calculer', $saisie)->assertOk();
            $this->assertSame($net, $page->viewData('r')['salaire_net']);
            $this->assertSame($mode !== 'hors_paie', str_contains($page->getContent(), 'data-rc-prelevee'));
            $this->assertSame($mode === 'hors_paie', str_contains($page->getContent(), 'data-rc-hors-paie'));
            $liens[$mode] = $page->viewData('share_payload');
            $this->assertSame($mode, $codec->decode($liens[$mode])['rc_mode']);
        }

        $this->get('/calculateur/comparer?a='.$liens['paie'].'&b='.$liens['hors_paie'])
            ->assertOk()->assertSee(__('ui.calculator.rc_paie'))->assertSee(__('ui.calculator.rc_hors_paie'));
    }
}
