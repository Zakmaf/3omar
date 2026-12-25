<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_public_pages_are_available(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Le bulletin de paie Marocain open source')
            ->assertSee('Version '.config('app.version'));
        $this->get('/calculateur')->assertOk()->assertSee('Simuler mon bulletin');
        $this->get('/documentation')->assertOk()
            ->assertSee('Documentation des règles')
            ->assertSee('Hypothèses de simulation')
            ->assertDontSee('Taux à jour');
    }

    public function test_language_switcher_is_visible_for_v11(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('bi-translate', false)
            ->assertSee(route('locale.update', 'en'), false)
            ->assertSee(route('locale.update', 'ar'), false)
            ->assertSee('title="Français"', false)
            ->assertSee('title="English"', false)
            ->assertSee('title="العربية"', false)
            ->assertSee('title="Español"', false);
    }

    public function test_result_uses_accurate_non_storage_message(): void
    {
        $this->post('/calculateur/calculer', [
            'salaire_base' => 5000,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('Votre bulletin de paie')
            ->assertSee('Toutes les lignes du calcul')
            ->assertSeeText("Cette simulation est calculée à la demande et n'est pas enregistrée dans une base de données.");
    }

    public function test_direct_result_url_redirects_to_calculator_with_friendly_notice(): void
    {
        $this->get('/calculateur/calculer')
            ->assertRedirect('/calculateur');

        $this->followRedirects($this->get('/calculateur/calculer'))
            ->assertOk()
            ->assertSee('Aucun résultat à afficher pour le moment');
    }

    public function test_unknown_allowance_type_is_rejected(): void
    {
        $this->from('/calculateur')->post('/calculateur/calculer', [
            'salaire_base' => 5000,
            'type_frais_pro' => 'commun',
            'indemnites' => [['type' => 'inconnue', 'montant' => 100]],
        ])->assertRedirect('/calculateur')
            ->assertSessionHasErrors('indemnites.0.type');
    }

    public function test_duplicate_allowance_type_is_rejected(): void
    {
        $this->from('/calculateur')->post('/calculateur/calculer', [
            'salaire_base' => 5000,
            'type_frais_pro' => 'commun',
            'indemnites' => [
                ['type' => 'transport', 'montant' => 300],
                ['type' => 'transport', 'montant' => 200],
            ],
        ])->assertRedirect('/calculateur')
            ->assertSessionHasErrors('indemnites.0.type');
    }

    public function test_calculator_has_ten_step_sections_with_auto_numbering(): void
    {
        $response = $this->get('/calculateur')->assertOk();
        $html = $response->getContent();

        preg_match_all('/<details[^>]*data-step-section/', $html, $matches);
        $this->assertCount(10, $matches[0], "Le formulaire doit contenir exactement 10 sections d'étape");

        $this->assertStringContainsString('class="step-label"', $html);
        $this->assertStringContainsString('counter-reset: step', $html);
    }

    public function test_calculator_prioritizes_simple_path_and_exposes_advanced_options(): void
    {
        $this->get('/calculateur')->assertOk()
            ->assertSee('Simulation guidée étape par étape')
            ->assertSee('Je connais le net')
            ->assertSee('Calculer ma paie')
            ->assertSee('Si vous négociez une offre')
            ->assertSee('quick-submit-panel', false)
            ->assertSee('Passer cette rubrique')
            ->assertSee('Paie mensuelle au Maroc');
    }

    public function test_calculator_uses_constrained_inputs_for_common_bounded_choices(): void
    {
        $this->get('/calculateur')->assertOk()
            ->assertSee('Tranche d', false)
            ->assertSee('name="nb_annees_anciennete"', false)
            ->assertSee('2 à 4 ans · 5%')
            ->assertSee('Primes imposables')
            ->assertSee('name="prime_bilan" value="0"', false)
            ->assertSee('name="prime_rendement" value="0"', false)
            ->assertSee('name="cimr_taux"', false)
            ->assertSee('name="cimr_taux_employeur"', false)
            ->assertSee('name="nb_enfants"', false)
            ->assertSee('data-max-personnes="6"', false)
            ->assertSee('6 ou plus')
            ->assertSee('Conjoint à charge')
            ->assertSee('name="rc_mode"', false)
            ->assertSee('Sur ma paie, avec déduction fiscale')
            ->assertSee('Sur ma paie, sans déduction fiscale')
            ->assertSee('Je la verse moi-même hors paie');
    }

    public function test_net_to_gross_mode_returns_reconstructed_salary_and_employer_cost(): void
    {
        $this->post('/calculateur/calculer', [
            'mode' => 'net_to_gross',
            'net_cible' => 8000,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('Reconstitution depuis le net')
            ->assertSee('Base reconstituée')
            ->assertSee('Coût total employeur');
    }

    public function test_net_to_gross_mode_requires_target_net(): void
    {
        $this->from('/calculateur')->post('/calculateur/calculer', [
            'mode' => 'net_to_gross',
            'type_frais_pro' => 'commun',
        ])->assertRedirect('/calculateur')
            ->assertSessionHasErrors(['net_cible' => 'Le net à payer cible est obligatoire.']);
    }

    public function test_locale_switch_persists_and_arabic_enables_rtl(): void
    {
        $this->get('/lang/ar')->assertRedirect('/');

        $this->withHeader('referer', url('/documentation'))
            ->get('/lang/ar')
            ->assertRedirect('/documentation');

        $this->get('/')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl" data-bs-theme="light">', false)
            ->assertSee('كشف الأجر المغربي، مفتوح المصدر');

        $this->get('/calculateur')->assertOk()
            ->assertSee('محاكاة كشف أجري')
            ->assertSee('aria-current="true"', false);
    }

    public function test_supported_latin_locales_render_translated_navigation(): void
    {
        $this->withSession(['locale' => 'en'])->get('/')->assertOk()->assertSee('Simulate my payslip');
        $this->withSession(['locale' => 'es'])->get('/')->assertOk()->assertSee('Simular mi nómina');
    }

    public function test_trust_page_is_available_and_shows_reliability_matrix(): void
    {
        $this->get('/fiabilite')
            ->assertOk()
            ->assertSee('Fiabilité, limites et confidentialité')
            ->assertSee('Confidentialité et données')
            ->assertSee('CNSS salarié')
            ->assertSee('IR - Barème progressif')
            ->assertSee('Dahir 1-72-184')
            // Matrice IR des nouvelles simulations lue dans le profil 2027 (#349).
            ->assertSee(config('payroll.exercices.2027.reference_ir'))
            ->assertSee(config('payroll.exercices.2027.charges_famille.reference'))
            ->assertSee('id="trajectoire-ir"', false);
    }

    public function test_trust_page_renders_supported_locales(): void
    {
        $this->withSession(['locale' => 'en'])->get('/fiabilite')
            ->assertOk()
            ->assertSee('Reliability, limits and privacy')
            ->assertSee('Employee CNSS')
            ->assertDontSee('CNSS salarié');

        $this->withSession(['locale' => 'es'])->get('/fiabilite')
            ->assertOk()
            ->assertSee('Fiabilidad, límites y privacidad')
            ->assertSee('CNSS empleado');

        $this->withSession(['locale' => 'ar'])->get('/fiabilite')
            ->assertOk()
            ->assertSee('الموثوقية والحدود والخصوصية')
            ->assertSee('CNSS حصة الأجير');
    }

    public function test_trust_page_links_back_to_calculator_and_documentation(): void
    {
        $response = $this->get('/fiabilite')->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString(route('calculator.index'), $html);
        $this->assertStringContainsString(route('documentation'), $html);
    }

    public function test_trust_page_explains_data_handling_and_links_security_and_error_reporting(): void
    {
        $response = $this->get('/fiabilite')->assertOk()
            ->assertSee('chemin (sans chaîne de requête)')
            ->assertSee('encodés, pas chiffrés')
            ->assertSee('pas votre bulletin de paie officiel')
            ->assertSee('Signalez-la sur GitHub');

        $html = $response->getContent();
        $this->assertStringContainsString('SECURITY.md', $html);
        $this->assertStringContainsString('github.com/Zakmaf/3omar/issues', $html);
    }

    public function test_home_page_shows_persona_cards(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Qu’aimeriez-vous vérifier')
            ->assertSee('Salarié')
            ->assertSee('RH / Paie')
            ->assertSee('Développeur / Intégrateur')
            ->assertSee('Employeur / Décideur');
    }

    public function test_home_page_links_to_trust_page(): void
    {
        $response = $this->get('/')->assertOk();
        $this->assertStringContainsString(route('trust'), $response->getContent());
    }

    public function test_result_page_shows_trust_banner_and_verdict_cards(): void
    {
        $this->post('/calculateur/calculer', [
            'salaire_base' => 8000,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('n\'est pas enregistrée dans une base de données')
            ->assertSee('Diagnostic')
            ->assertSee('Net / Brut')
            ->assertSee('Que faire ensuite ?')
            ->assertSee('Fiabilité et limites du simulateur');
    }

    public function test_calculator_page_shows_pre_simulation_panel(): void
    {
        $this->get('/calculateur')->assertOk()
            ->assertSee('Ce que couvre 3omar')
            ->assertSee('Simulations non enregistrées dans une base de données.')
            ->assertSee('Confidentialité, limites et open source');
    }

    public function test_result_page_shows_key_takeaways_for_high_salary(): void
    {
        $this->post('/calculateur/calculer', [
            'salaire_base' => 25000,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('Points clés')
            ->assertSee('Taux marginal IR');
    }

    public function test_result_page_shows_no_ir_takeaway_for_very_low_salary(): void
    {
        $this->post('/calculateur/calculer', [
            'salaire_base' => 2500,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('Points clés')
            ->assertSee('Aucun IR');
    }

    public function test_result_page_next_actions_includes_print(): void
    {
        $this->post('/calculateur/calculer', [
            'salaire_base' => 5000,
            'type_frais_pro' => 'commun',
        ])->assertOk()
            ->assertSee('Imprimer / Exporter');
    }

    public function test_calculator_step_sections_expose_deep_link_anchors(): void
    {
        $response = $this->get('/calculateur')->assertOk();
        $html = $response->getContent();

        foreach ([
            'step-remuneration', 'step-primes', 'step-heures-sup', 'step-indemnites',
            'step-avantages-cnss', 'step-cimr', 'step-mutuelle', 'step-employeur', 'step-charges-famille', 'step-retenues',
        ] as $anchor) {
            $this->assertStringContainsString('id="'.$anchor.'"', $html);
        }
    }

    public function test_documentation_cards_link_back_to_calculator_steps(): void
    {
        $response = $this->get('/documentation')->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString(route('calculator.index').'#step-remuneration', $html);
        $this->assertStringContainsString(route('calculator.index').'#step-cimr', $html);
        $this->assertStringContainsString(route('calculator.index').'#step-primes', $html);
        $this->assertStringContainsString(route('calculator.index').'#step-indemnites', $html);
        $this->assertStringContainsString(route('calculator.index').'#step-heures-sup', $html);
        $this->assertGreaterThanOrEqual(10, substr_count($html, 'Utiliser dans une simulation'));
    }

    public function test_result_page_formula_cards_link_to_documentation_and_calculator_rules(): void
    {
        $response = $this->post('/calculateur/calculer', [
            'salaire_base' => 10000,
            'type_frais_pro' => 'commun',
        ])->assertOk();
        $html = $response->getContent();

        // Retour au salaire avec la saisie d'origine, jamais vers un formulaire vide.
        $this->assertMatchesRegularExpression('/href="[^"]*\?s=[A-Za-z0-9_-]+#step-remuneration"/', $html);
        $this->assertStringContainsString(route('documentation').'#cotisations', $html);
        $this->assertStringContainsString(route('documentation').'#impot', $html);
        $this->assertStringContainsString(route('documentation').'#charges-patronales', $html);
    }

    public function test_result_page_takeaways_include_contextual_cta_links(): void
    {
        $response = $this->post('/calculateur/calculer', [
            'salaire_base' => 25000,
            'type_frais_pro' => 'commun',
        ])->assertOk();
        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/href="[^"]*\?s=[A-Za-z0-9_-]+#step-cimr"/', $html);
        $this->assertStringContainsString('Simuler une cotisation CIMR', $html);
    }

    public function test_unknown_locale_is_rejected(): void
    {
        $this->get('/lang/de')->assertNotFound();
    }

    public function test_validation_messages_use_active_locale(): void
    {
        $this->withSession(['locale' => 'en'])
            ->from('/calculateur')
            ->post('/calculateur/calculer', ['type_frais_pro' => 'commun'])
            ->assertRedirect('/calculateur')
            ->assertSessionHasErrors(['salaire_base' => 'The base salary is required.']);
    }

    #[DataProvider('provideIconGlyphPages')]
    public function test_bootstrap_icon_glyphs_are_hidden_from_assistive_tech(string $method, string $uri, array $payload = []): void
    {
        $response = $method === 'GET'
            ? $this->get($uri)
            : $this->post($uri, $payload);

        $html = $response->assertOk()->getContent();

        preg_match_all('/<i\s+class="bi\b[^"]*"[^>]*>/', $html, $matches);
        $this->assertNotEmpty($matches[0], "Aucune icone bi- trouvee sur {$uri}, le test n'est plus pertinent");

        foreach ($matches[0] as $tag) {
            $isDecorativelyHidden = str_contains($tag, 'aria-hidden="true"');
            $isMeaningfullyLabeled = str_contains($tag, 'role="img"') && str_contains($tag, 'aria-label=');

            $this->assertTrue(
                $isDecorativelyHidden || $isMeaningfullyLabeled,
                "Icone sans aria-hidden ni role=img/aria-label sur {$uri} : {$tag}"
            );
        }
    }

    public static function provideIconGlyphPages(): array
    {
        return [
            'accueil' => ['GET', '/'],
            'calculateur' => ['GET', '/calculateur'],
            'documentation' => ['GET', '/documentation'],
            'api-documentation' => ['GET', '/api-documentation'],
            'fiabilite' => ['GET', '/fiabilite'],
            'guide-salaire-net' => ['GET', '/calcul-salaire-net-maroc'],
            'guide-prime-anciennete' => ['GET', '/prime-anciennete-maroc'],
            'resultat' => ['POST', '/calculateur/calculer', ['salaire_base' => 5000, 'type_frais_pro' => 'commun']],
        ];
    }
}
