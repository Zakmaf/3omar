<?php

namespace Tests\Feature;

use App\Services\GuideService;
use App\Services\PagesPubliques;
use App\Services\SimulationCodec;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

/** Plan du site, robots.txt et adresses canoniques (#378). */
class SitemapTest extends TestCase
{
    private const DOMAINE = 'https://exemple.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => self::DOMAINE.'/']);
    }

    public function test_le_plan_du_site_liste_les_pages_publiques_et_rien_d_autre(): void
    {
        $reponse = $this->get('/sitemap.xml?s=fictif')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $xml = simplexml_load_string($reponse->getContent());
        $adresses = [];
        foreach ($xml->url as $url) {
            $adresses[] = (string) $url->loc;
        }

        $attendues = ['/', '/calculateur', '/documentation', '/confidentialite', '/api-documentation',
            ...array_map(fn (string $slug): string => '/'.$slug, array_keys(GuideService::GUIDES))];
        $this->assertSame(array_map(fn (string $chemin): string => self::DOMAINE.$chemin, $attendues), $adresses);

        foreach ($attendues as $chemin) {
            $this->get($chemin)->assertOk();
        }
    }

    public function test_robots_donne_le_plan_du_site_sans_interdire_les_simulations(): void
    {
        $contenu = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

        $this->assertStringContainsString("User-agent: *\nAllow: /\n", $contenu);
        $this->assertStringContainsString('Sitemap: '.self::DOMAINE.'/sitemap.xml', $contenu);
        $this->assertStringNotContainsString('Disallow', $contenu);
    }

    public function test_ces_fichiers_ne_posent_aucun_cookie_et_se_mettent_en_cache(): void
    {
        foreach (['/sitemap.xml', '/robots.txt'] as $chemin) {
            $reponse = $this->get($chemin);

            $this->assertSame([], $reponse->headers->getCookies(), $chemin);
            $this->assertTrue($reponse->baseResponse->headers->hasCacheControlDirective('public'), $chemin);
        }
    }

    public function test_chaque_page_publique_a_une_seule_canonique_sans_parametre(): void
    {
        foreach (app(PagesPubliques::class)->adresses() as $adresse) {
            $html = $this->get(parse_url($adresse, PHP_URL_PATH).'?utm_source=fictif')->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, 'rel="canonical"'), $adresse);
            $this->assertStringContainsString('<link rel="canonical" href="'.$adresse.'">', $html);
        }
    }

    public function test_une_page_a_etat_reste_en_noindex_sans_canonique(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $saisie = ['mode' => 'gross_to_net', 'salaire_base' => 12000, 'type_frais_pro' => 'commun'];
        $lien = app(SimulationCodec::class)->encode($saisie);

        foreach (["/calculateur?s={$lien}", '/calculateur?s=illisible', "/calculateur/comparer?a={$lien}&b={$lien}"] as $chemin) {
            $html = $this->get($chemin)->assertOk()->getContent();

            $this->assertStringContainsString('noindex, nofollow', $html, $chemin);
            $this->assertStringNotContainsString('rel="canonical"', $html, $chemin);
        }

        $this->post('/calculateur/calculer', $saisie)->assertOk()->assertDontSee('rel="canonical"', false);
    }

    public function test_seul_le_post_de_calcul_envoie_la_directive_http_de_non_indexation(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $saisie = ['mode' => 'gross_to_net', 'salaire_base' => 12000, 'type_frais_pro' => 'commun'];
        $lien = app(SimulationCodec::class)->encode($saisie);

        $this->get('/calculateur')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        $this->get('/calculateur/calculer')->assertRedirect()->assertHeaderMissing('X-Robots-Tag');

        $this->post('/calculateur/calculer', $saisie)
            ->assertOk()
            ->assertViewIs('calculator.result')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->post('/calculateur/calculer', $saisie + ['comparer_a' => $lien])
            ->assertOk()
            ->assertViewIs('calculator.comparison')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
