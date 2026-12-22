<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

/**
 * Page résultat : tout lien qui propose de modifier la simulation revient au
 * formulaire prérempli avec la saisie d'origine. Seule l'action « nouvelle
 * simulation » ouvre un formulaire vide.
 *
 * Saisie synthétique, choisie pour afficher les deux liens de rubrique : taux
 * marginal d'au moins 30 % pour la CIMR, brut imposable pour le salaire.
 */
class ResultatModifierSaisieTest extends TestCase
{
    private const SAISIE = [
        'mode' => 'gross_to_net',
        'salaire_base' => 30000,
        'autres_primes' => 1234,
        'type_frais_pro' => 'commun',
        'amo_mode' => 'sans_prelevement',
        'retenues_exonerees_ir' => 123.45,
        'exercice' => 2027,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function resultat(array $saisie): string
    {
        return $this->withSession(['locale' => 'fr'])
            ->post('/calculateur/calculer', $saisie)
            ->assertOk()
            ->getContent();
    }

    /** Cible du bouton d'en-tête « Modifier la simulation ». */
    private function lienModifier(string $html): string
    {
        $this->assertSame(1, preg_match('/<a href="([^"]*)"[^>]*>\s*<i class="bi bi-arrow-left[^>]*><\/i>Modifier la simulation/', $html, $m));

        return html_entity_decode($m[1]);
    }

    public function test_edit_button_reopens_the_form_with_the_current_entry(): void
    {
        $lien = $this->lienModifier($this->resultat(self::SAISIE));

        parse_str((string) parse_url($lien, PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('s', $query);

        $saisie = app(SimulationCodec::class)->decode($query['s']);
        $this->assertNotNull($saisie);
        foreach (self::SAISIE as $champ => $valeur) {
            $this->assertEquals($valeur, $saisie[$champ], $champ);
        }

        $formulaire = $this->get($lien)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*name="salaire_base"[^>]*value="30000"/s', $formulaire);
        $this->assertMatchesRegularExpression('/<input[^>]*name="autres_primes"[^>]*value="1234"/s', $formulaire);
        $this->assertMatchesRegularExpression('/<input[^>]*name="retenues_exonerees_ir"[^>]*value="123.45"/s', $formulaire);
        $this->assertMatchesRegularExpression('/<option value="sans_prelevement"[^>]*selected/', $formulaire);
    }

    public function test_edit_button_keeps_the_target_net_mode(): void
    {
        $lien = $this->lienModifier($this->resultat([
            'mode' => 'net_to_gross',
            'net_cible' => 12000,
            'type_frais_pro' => 'commun',
            'exercice' => 2027,
        ]));

        parse_str((string) parse_url($lien, PHP_URL_QUERY), $query);
        $saisie = app(SimulationCodec::class)->decode($query['s'] ?? '');

        $this->assertSame('net_to_gross', $saisie['mode'] ?? null);
        $this->assertEquals(12000, $saisie['net_cible'] ?? null);
    }

    public function test_section_links_keep_the_current_entry(): void
    {
        $html = $this->resultat(self::SAISIE);

        foreach (['step-remuneration' => 1, 'step-cimr' => 1] as $rubrique => $minimum) {
            $liens = preg_match_all('/href="([^"]*)#'.$rubrique.'"/', $html, $m) ? $m[1] : [];

            $this->assertGreaterThanOrEqual($minimum, count($liens), $rubrique);
            foreach ($liens as $lien) {
                $this->assertStringContainsString('?s=', $lien, $rubrique);
            }
        }
    }

    public function test_new_simulation_is_the_only_link_to_an_empty_form(): void
    {
        $html = $this->resultat(self::SAISIE);

        // Le menu et le pied de page communs restent hors du contrôle.
        $this->assertSame(1, preg_match('/<main\b.*?<\/main>/s', $html, $principal));
        preg_match_all('/<a href="'.preg_quote(route('calculator.index'), '/').'(?:#[^"]*)?"[^>]*>(.*?)<\/a>/s', $principal[0], $m);

        $this->assertCount(1, $m[1]);
        $this->assertStringContainsString(e(__('ui.result.action_new_simulation')), $m[1][0]);
    }
}
