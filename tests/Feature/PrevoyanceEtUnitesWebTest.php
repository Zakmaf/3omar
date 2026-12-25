<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prévoyance et unités dans l'API, les liens, le formulaire et la comparaison (#210). */
class PrevoyanceEtUnitesWebTest extends TestCase
{
    private const SAISIE = ['type_frais_pro' => 'commun', 'salaire_base' => 10000];

    private const API = '/api/v1/simuler/brut-vers-net';

    public function test_l_api_accepte_les_deux_unites_et_borne_un_pourcentage(): void
    {
        $this->postJson(self::API, self::SAISIE + ['prevoyance_salarie' => 0.3])->assertOk()
            ->assertJsonPath('prevoyance_salarie', 30)->assertJsonPath('prevoyance_deductible', true);

        foreach (['mutuelle_salarie' => 'mutuelle_salarie_unite', 'prevoyance_salarie' => 'prevoyance_salarie_unite',
            'assurance_at_taux' => 'assurance_at_unite', 'assurance_rc_pro' => 'assurance_rc_pro_unite'] as $champ => $unite) {
            $this->postJson(self::API, self::SAISIE + [$champ => 100, $unite => 'pct'])->assertOk();
            $this->postJson(self::API, self::SAISIE + [$champ => 100.01, $unite => 'pct'])->assertUnprocessable()->assertJsonValidationErrors($champ);
            $this->postJson(self::API, self::SAISIE + [$champ => 150, $unite => 'mad'])->assertOk();
            $this->postJson(self::API, self::SAISIE + [$champ => 1, $unite => 'eur'])->assertUnprocessable()->assertJsonValidationErrors($unite);
        }

        $this->postJson(self::API, self::SAISIE + ['prevoyance_deductible' => 'peut-être'])->assertUnprocessable()->assertJsonValidationErrors('prevoyance_deductible');
    }

    public function test_un_lien_restitue_la_prevoyance_et_les_unites(): void
    {
        $codec = app(SimulationCodec::class);
        $saisie = self::SAISIE + ['mutuelle_salarie' => 2, 'mutuelle_salarie_unite' => 'pct', 'prevoyance_salarie' => 30,
            'prevoyance_salarie_unite' => 'mad', 'prevoyance_deductible' => '0', 'assurance_at_taux' => 90, 'assurance_at_unite' => 'mad'];
        $html = $this->get('/calculateur?s='.$codec->encode($saisie))->assertOk()->getContent();

        $this->assertSame('pct', $this->unite($html, 'mutuelle_salarie_unite'));
        $this->assertSame('mad', $this->unite($html, 'prevoyance_salarie_unite'));
        $this->assertSame('mad', $this->unite($html, 'assurance_at_unite'));
        $this->assertMatchesRegularExpression('/<option value="0" selected>'.preg_quote(e(__('ui.calculator.prevoyance_deductible_no')), '/').'/', $html);
        $this->assertMatchesRegularExpression('/id="step-employeur" data-step-section open/', $html);
    }

    public function test_un_ancien_lien_garde_sa_mutuelle_en_mad_et_un_formulaire_vierge_propose_un_taux(): void
    {
        $lien = app(SimulationCodec::class)->encode(self::SAISIE + ['mutuelle_salarie' => 200]);

        $this->assertSame('mad', $this->unite($this->get('/calculateur?s='.$lien)->getContent(), 'mutuelle_salarie_unite'));

        $vierge = $this->get('/calculateur')->getContent();
        $this->assertSame('pct', $this->unite($vierge, 'mutuelle_salarie_unite'));
        $this->assertSame('mad', $this->unite($vierge, 'assurance_rc_pro_unite'));
        $this->assertMatchesRegularExpression('/id="step-employeur" data-step-section\s*>/', $vierge);
    }

    /** @return array<string, array{string}> */
    public static function langues(): array
    {
        return ['fr' => ['fr'], 'en' => ['en'], 'ar' => ['ar'], 'es' => ['es']];
    }

    #[DataProvider('langues')]
    public function test_le_bulletin_nomme_la_prevoyance_et_son_effet_fiscal(string $langue): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $page = fn (array $saisie) => $this->withSession(['locale' => $langue])->post('/calculateur/calculer', $saisie + self::SAISIE)->assertOk();
        $nonDeduite = __('ui.result.prevoyance_not_deductible', [], $langue);

        $page(['prevoyance_salarie' => 0.3])->assertSee('data-prevoyance', false)->assertSee('59-IV')->assertDontSee($nonDeduite);
        $page(['prevoyance_salarie' => 0.3, 'prevoyance_deductible' => 0])->assertSee('data-prevoyance', false)->assertSee($nonDeduite);
        $page([])->assertDontSee('data-prevoyance', false);
    }

    private function unite(string $html, string $champ): ?string
    {
        preg_match('/<select name="'.$champ.'".*?<\/select>/s', $html, $select);

        return preg_match('/value="(pct|mad)" selected/', $select[0] ?? '', $m) ? $m[1] : null;
    }
}
