<?php

namespace Tests\Feature;

use App\Services\SimulationCodec;
use Dom\HTMLDocument;
use Tests\TestCase;

class PublicPageMetadataTest extends TestCase
{
    public function test_public_pages_have_distinct_localized_search_and_social_previews(): void
    {
        $titles = $descriptions = [];

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            foreach (['/calculateur', '/documentation', '/confidentialite', '/api-documentation'] as $uri) {
                $page = $this->withSession(['locale' => $locale])->get($uri)->assertOk();
                $head = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR)->head;
                $title = $head->querySelector('title')->textContent;
                $description = $head->querySelector('meta[name="description"]')->getAttribute('content');
                $context = "{$locale} {$uri}";

                $this->assertStringContainsString('3omar', $title, $context);
                $this->assertNotSame(__('ui.meta_description'), $description, $context);
                $this->assertGreaterThanOrEqual(50, mb_strlen($description), $context);
                $this->assertLessThanOrEqual(170, mb_strlen($description), $context);
                $this->assertNotContains($title, $titles, $context);
                $this->assertNotContains($description, $descriptions, $context);
                $this->assertSame($title, $head->querySelector('meta[property="og:title"]')->getAttribute('content'), $context);
                $this->assertSame($description, $head->querySelector('meta[property="og:description"]')->getAttribute('content'), $context);
                $this->assertSame(config("app.supported_locales.{$locale}.og"), $head->querySelector('meta[property="og:locale"]')->getAttribute('content'), $context);
                $titles[] = $title;
                $descriptions[] = $description;
            }
        }
    }

    public function test_a_shared_simulation_keeps_the_generic_calculator_preview_and_excludes_indexing(): void
    {
        $payload = app(SimulationCodec::class)->encode([
            'mode' => 'gross_to_net',
            'salaire_base' => 12345,
            'type_frais_pro' => 'commun',
        ]);
        $clean = $this->get('/calculateur')->assertOk()->getContent();
        $shared = $this->get('/calculateur?s='.$payload)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->getContent();
        $head = HTMLDocument::createFromString($shared, LIBXML_NOERROR)->head;
        $original = HTMLDocument::createFromString($clean, LIBXML_NOERROR)->head;

        $this->assertNull($original->querySelector('meta[name="robots"]'));
        $this->assertSame('noindex, nofollow', $head->querySelector('meta[name="robots"]')->getAttribute('content'));
        $this->assertStringNotContainsString($payload, $head->innerHTML);
        foreach (['title', 'meta[name="description"]', 'meta[property^="og:"]'] as $selector) {
            $this->assertSame(
                array_map(fn ($field) => $field->outerHTML, iterator_to_array($original->querySelectorAll($selector))),
                array_map(fn ($field) => $field->outerHTML, iterator_to_array($head->querySelectorAll($selector))),
            );
        }
    }
}
