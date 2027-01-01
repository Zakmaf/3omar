<?php

namespace Tests\Feature;

use App\Services\GuideService;
use App\Services\PayrollCalculatorService;
use App\Services\ReglesDePaie;
use App\Services\SimulationCodec;
use App\Services\SimulationProfileService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuidePagesTest extends TestCase
{
    public static function provideGuides(): array
    {
        return array_map(fn (string $slug) => [$slug], array_combine(
            array_keys(GuideService::GUIDES),
            array_keys(GuideService::GUIDES),
        ));
    }

    #[DataProvider('provideGuides')]
    public function test_guide_page_has_dedicated_metadata_and_canonical_url(string $slug): void
    {
        $key = GuideService::GUIDES[$slug]['key'];
        $html = $this->get('/'.$slug)->assertOk()->getContent();

        $this->assertStringContainsString('<title>'.e(__("ui.guides.{$key}.meta_title", ['exercice' => 2027])).'</title>', $html);
        $this->assertStringNotContainsString('content="'.e(__('ui.meta_description')).'"', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{50,170}">/u', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('guides.'.$slug).'">', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
    }

    #[DataProvider('provideGuides')]
    public function test_guide_page_links_to_prefilled_calculator(string $slug): void
    {
        $guide = GuideService::GUIDES[$slug];
        $html = $this->get('/'.$slug)->assertOk()->getContent();

        // Le bouton rouvre l'exemple avec le même exercice, donc les mêmes montants.
        $codec = app(SimulationCodec::class);
        $input = app(SimulationProfileService::class)->find($guide['profil'])['input'] + ['exercice' => 2027];
        $cta = e(route('calculator.index', ['s' => $codec->encode(array_merge(['mode' => 'gross_to_net'], $input))]));
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="'.$cta.'"'));

        $prefill = $this->get(route('calculator.index', ['s' => $codec->encode(array_merge(['mode' => 'gross_to_net'], $input))]))->assertOk()->getContent();
        $this->assertStringContainsString('data-exercice-formulaire="2027"', $prefill);
        $this->assertStringNotContainsString('data-simulation-recalculee', $prefill);

        $this->assertStringContainsString(e(__('ui.footer.estimate')), $html);
    }

    /** Les références d'un guide sont celles du registre des règles (#488). */
    #[DataProvider('provideGuides')]
    public function test_guide_sources_follow_the_rules_registry_in_every_locale(string $slug): void
    {
        foreach (array_keys(config('app.supported_locales')) as $locale) {
            app()->setLocale($locale);
            $regles = app(ReglesDePaie::class)->toutes();
            $html = $this->withSession(['locale' => $locale])->get('/'.$slug)->assertOk()->getContent();
            $attendues = [];

            foreach (GuideService::GUIDES[$slug]['regles'] as $ancre) {
                $this->assertNotSame("ui.guides.docs.{$ancre}", __("ui.guides.docs.{$ancre}"), "{$locale} {$ancre}");
                $attendues[$ancre] = [
                    e(__("ui.guides.docs.{$ancre}")),
                    array_map(fn (array $source): array => [e($source['titre']), $source['url']], $regles[$ancre]['sources']),
                ];
            }

            $this->assertSame($attendues, $this->sourcesAffichees($html), "{$locale} {$slug}");
        }
    }

    public function test_a_source_changed_in_the_registry_changes_the_guide(): void
    {
        config()->set('regles.charges-patronales.sources', [
            ['titre' => 'Décret fictif n° 0-00-000', 'url' => 'https://example.test/decret.pdf'],
        ]);

        $sources = $this->sourcesAffichees($this->get('/cout-employeur-maroc')->assertOk()->getContent());

        $this->assertSame([['Décret fictif n° 0-00-000', 'https://example.test/decret.pdf']], $sources['charges-patronales'][1]);
        $this->assertSame(['cotisations', 'amo', 'charges-patronales'], array_keys($sources));
    }

    public function test_guide_rule_links_open_an_existing_rule(): void
    {
        $documentation = $this->get(route('documentation'))->assertOk()->getContent();

        foreach (GuideService::GUIDES as $slug => $guide) {
            foreach ($guide['regles'] as $ancre) {
                $this->assertStringContainsString('id="'.$ancre.'"', $documentation, "{$slug} {$ancre}");
            }
        }
    }

    /** @return array<string, array{string, list<array{string, ?string}>}> ancre => [libellé, sources] */
    private function sourcesAffichees(string $html): array
    {
        $regles = [];
        preg_match_all('~<li[^>]* data-regle="([^"]+)">(.*?)</ul>\s*</li>~s', $html, $blocs, PREG_SET_ORDER);

        foreach ($blocs as [, $ancre, $bloc]) {
            $this->assertSame(1, preg_match('~<a href="'.preg_quote(route('documentation').'#'.$ancre, '~').'"[^>]*>(.*?)</a>~s', $bloc, $lien), $ancre);
            preg_match_all('~<(?:a href="([^"]+)"|span)[^>]* data-source>(.*?)</(?:a|span)>~s', $bloc, $sources, PREG_SET_ORDER);
            $regles[$ancre] = [
                trim(strip_tags($lien[1])),
                array_map(fn (array $source): array => [$source[2], $source[1] === '' ? null : html_entity_decode($source[1])], $sources),
            ];
        }

        return $regles;
    }

    #[DataProvider('provideGuides')]
    public function test_guide_example_is_computed_by_the_engine_from_the_cta_profile(string $slug): void
    {
        $guide = GuideService::GUIDES[$slug];
        $input = app(SimulationProfileService::class)->find($guide['profil'])['input'];
        $result = app(PayrollCalculatorService::class)->calculer($input);

        $expected = number_format($result[$guide['highlight']], 2, ',', "\u{00A0}").' MAD/mois';

        $this->get('/'.$slug)->assertOk()->assertSee($expected);
    }

    public function test_guide_texts_quote_rates_from_payroll_config(): void
    {
        config()->set('payroll.cnss.plafond', 7000);

        $this->get('/cnss-amo-maroc')->assertOk()
            ->assertSee("7\u{00A0}000,00 MAD")
            ->assertDontSee("6\u{00A0}000,00 MAD");
    }

    /** Les deux taux valent pour le cas standard. Une retenue absente a son propre choix (#491). */
    public function test_cnss_amo_guide_separates_the_standard_case_from_a_missing_deduction(): void
    {
        $guide = GuideService::GUIDES['cnss-amo-maroc'];
        $resultat = app(PayrollCalculatorService::class)->calculer(app(SimulationProfileService::class)->find($guide['profil'])['input']);
        $generalisations = ['fr' => 'sur chaque bulletin', 'en' => 'on every', 'ar' => 'من كل ورقة أداء', 'es' => 'en cada nómina'];
        $standard = ['fr' => 'cas standard', 'en' => 'standard case', 'ar' => 'الحالة العادية', 'es' => 'caso estándar'];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $this->withSession(['locale' => $locale])->get('/cnss-amo-maroc')->assertOk()
                ->assertDontSee($generalisations[$locale])
                ->assertSee(__('ui.guides.cnss_amo.intro', [], $locale))
                ->assertSee(__('ui.calculator.amo_sans_prelevement', [], $locale))
                ->assertSee(route('documentation').'#amo', false)
                ->assertSee(number_format($resultat['cotisation_amo'], 2, ',', "\u{00A0}").__('ui.result.unit_mad_month', [], $locale));

            $this->assertStringContainsString($standard[$locale], __('ui.guides.cnss_amo.intro', [], $locale));
            $this->assertStringContainsString($standard[$locale], __('ui.guides.cnss_amo.explain', [], $locale)[1]);
        }
    }

    public function test_seniority_guide_lists_configured_brackets(): void
    {
        $response = $this->get('/prime-anciennete-maroc')->assertOk();

        foreach (config('payroll.anciennete.tranches') as $tranche) {
            $response->assertSee(rtrim(rtrim(number_format($tranche['taux'] * 100, 2, ',', ' '), '0'), ',').' %');
        }
        $response->assertSee('De 2 à 4 ans')->assertSee('25 ans et plus');
    }

    #[DataProvider('provideGuides')]
    public function test_guide_page_renders_in_every_supported_locale(string $slug): void
    {
        $key = GuideService::GUIDES[$slug]['key'];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            app()->setLocale($locale);
            $title = __("ui.guides.{$key}.title", ['exercice' => 2027]);

            $this->withSession(['locale' => $locale])->get('/'.$slug)
                ->assertOk()
                ->assertSee($title);
        }
    }

    public function test_arabic_guide_page_is_rtl(): void
    {
        $this->withSession(['locale' => 'ar'])->get('/calcul-salaire-net-maroc')
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('احسب أجرك الصافي بالمغرب سنة 2027');
    }

    public function test_footer_links_every_guide(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (array_keys(GuideService::GUIDES) as $slug) {
            $this->assertStringContainsString('href="'.route('guides.'.$slug).'"', $html);
        }
    }

    public function test_other_pages_keep_default_metadata(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<meta name="description" content="'.e(__('ui.meta_description')).'">', false);
    }
}
