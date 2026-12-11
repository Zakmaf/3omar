<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

/**
 * Coût employeur incomplet (#208), rendu serveur :
 *
 * - page résultat : badge, minimum « Au moins » sur la carte, le ratio, le
 *   rappel et le total du bulletin, charges manquantes nommées, une action
 *   par rubrique vers le formulaire avec le `s` d'origine ;
 * - classification des messages : règles légales sous « Avertissements
 *   réglementaires », hypothèses dans un bloc distinct, vérifications à part ;
 * - comparaison A/B et gain 2027 : la liste agrégée porte un titre neutre.
 *
 * Saisies synthétiques. Les contrôles visuels (RTL, impression, clics) sont
 * dans tests/browser/contracts/cout-employeur-incomplet.spec.js.
 */
class CoutEmployeurIncompletWebTest extends TestCase
{
    private const COMPLETE = [
        'mode' => 'gross_to_net',
        'salaire_base' => 10000,
        'type_frais_pro' => 'commun',
        'cimr_taux' => 6,
        'cimr_taux_employeur' => 6,
        'mutuelle_patronale' => 300,
        'assurance_at_taux' => 1,
    ];

    private const PARTIELLE = [
        'mode' => 'gross_to_net',
        'salaire_base' => 10000,
        'type_frais_pro' => 'commun',
        'cimr_taux' => 6,
        'cimr_taux_employeur_inconnu' => 1,
        'mutuelle_patronale_inconnu' => 1,
        'assurance_at_taux' => 1,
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

    /** Contenu d'un bloc data-result-block, jusqu'à la fin de sa liste. */
    private function bloc(string $html, string $nom): ?string
    {
        return preg_match('/data-result-block="'.$nom.'">(.*?)<\/ul>/s', $html, $m) ? $m[1] : null;
    }

    public function test_partial_cost_is_flagged_as_a_minimum_with_missing_charges_and_section_links(): void
    {
        $html = $this->resultat(self::PARTIELLE);

        $this->assertMatchesRegularExpression('/<span class="badge text-bg-warning">\s*Incomplet\s*<\/span>/', $html);
        // Carte, ratio de surcoût, rappel (sous-total et total), ligne total.
        $this->assertSame(5, substr_count($html, '<span class="result-at-least">Au moins</span>'));

        $this->assertStringContainsString('data-employer-missing', $html);
        $this->assertStringContainsString(e(__('ui.result.cimr_employer')), $html);
        $this->assertStringContainsString(e(__('ui.result.mutual_employer')), $html);

        $this->assertSame(1, preg_match('/id="shareUrl" value="([^"]+)"/', $html, $m));
        $partage = html_entity_decode($m[1]);
        foreach (['step-cimr', 'step-mutuelle'] as $rubrique) {
            $this->assertStringContainsString('href="'.e($partage.'#'.$rubrique).'"', $html, $rubrique);
        }
        $this->assertStringContainsString(e(__('ui.result.employer_complete_cta', ['section' => __('ui.calculator.step4_title')])), $html);
        $this->assertStringContainsString(e(__('ui.result.employer_complete_cta', ['section' => __('ui.calculator.step6_title')])), $html);

        // Plus aucun lien vers un formulaire vide pour compléter les valeurs.
        $this->assertStringNotContainsString('href="'.route('calculator.index').'#step-mutuelle"', $html);
    }

    public function test_partial_cost_message_is_an_assumption_not_a_regulatory_warning(): void
    {
        $html = $this->resultat(self::PARTIELLE);

        $this->assertNull($this->bloc($html, 'warnings'), 'Aucun avertissement reglementaire dans cette saisie.');
        $this->assertStringNotContainsString(e(__('ui.result.warnings_title')), $html);

        $hypotheses = $this->bloc($html, 'assumptions');
        $this->assertNotNull($hypotheses);
        $this->assertStringContainsString(e(__('ui.result.assumptions_title')), $hypotheses);
        $this->assertStringContainsString(e(__('ui.result.warning_partial_employer_cost')), $hypotheses);
    }

    public function test_regulatory_warning_stays_regulatory_while_assumptions_and_checks_move_out(): void
    {
        $html = $this->resultat([
            'salaire_base' => 1000,
            'type_frais_pro' => 'commun',
            'amo_taux_salarie_personnalise' => 1,
            'amo_taux_salarie' => 3,
            'mutuelle_patronale_inconnu' => 1,
            'retenues_imposees_ir' => 5000,
        ]);

        $reglementaire = $this->bloc($html, 'warnings');
        $verifications = $this->bloc($html, 'checks');
        $hypotheses = $this->bloc($html, 'assumptions');
        $this->assertNotNull($reglementaire);
        $this->assertNotNull($verifications);
        $this->assertNotNull($hypotheses);

        $this->assertStringContainsString('SMIG', $reglementaire);
        $this->assertStringNotContainsString('AMO', $reglementaire);
        $this->assertStringNotContainsString(e(__('ui.result.warning_partial_employer_cost')), $reglementaire);

        $this->assertStringContainsString(e(__('ui.result.checks_title')), $verifications);
        $this->assertStringContainsString('Net à payer négatif', $verifications);

        $this->assertStringContainsString('AMO', $hypotheses);
        $this->assertStringContainsString(e(__('ui.result.warning_partial_employer_cost')), $hypotheses);
        $this->assertStringNotContainsString('SMIG', $hypotheses);
    }

    public function test_complete_cost_shows_no_minimum_badge_or_section_link(): void
    {
        $html = $this->resultat(self::COMPLETE);

        // Éléments seulement : la feuille de style inline nomme aussi la classe.
        $this->assertStringNotContainsString('class="result-at-least"', $html);
        $this->assertStringNotContainsString('data-employer-missing', $html);
        $this->assertStringNotContainsString('text-bg-warning">Incomplet', $html);
        $this->assertNull($this->bloc($html, 'assumptions'));
    }

    public function test_comparison_and_gain_pages_never_title_assumptions_as_regulatory(): void
    {
        $codec = app(SimulationCodec::class);
        $partielle = array_merge(self::PARTIELLE, ['amo_taux_salarie_personnalise' => 1, 'amo_taux_salarie' => 3]);

        $pages = [
            'comparaison' => '/calculateur/comparer?a='.$codec->encode($partielle).'&b='.$codec->encode(self::COMPLETE),
            'gain 2027' => '/calculateur/gain-2027?s='.$codec->encode($partielle),
        ];

        foreach ($pages as $nom => $url) {
            $html = $this->withSession(['locale' => 'fr'])->get($url)->assertOk()->getContent();

            $this->assertStringContainsString(e(__('ui.result.warning_partial_employer_cost')), $html, $nom);
            $this->assertStringContainsString(e(__('ui.result.simulation_notes_title')), $html, $nom);
            $this->assertStringNotContainsString(e(__('ui.result.warnings_title')), $html, $nom);
        }
    }
}
