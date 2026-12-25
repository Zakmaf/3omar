<?php

namespace App\Http\Controllers;

use App\Services\PagesPubliques;
use Illuminate\Http\Response;

/** Plan du site et consignes aux robots (#378), sans session ni cookie. */
class ReferencementController extends Controller
{
    public function planDuSite(PagesPubliques $pages): Response
    {
        $adresses = array_map(fn (string $url): string => '  <url><loc>'.e($url).'</loc></url>', $pages->adresses());

        return $this->fichier(implode("\n", [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
            ...$adresses,
            '</urlset>',
        ]), 'application/xml');
    }

    public function robots(): Response
    {
        return $this->fichier(implode("\n", [
            '# Les liens de simulation ne sont pas interdits ici : un robot qui ne peut',
            '# pas lire la page ne verrait pas sa directive noindex.',
            'User-agent: *',
            'Allow: /',
            '',
            'Sitemap: '.rtrim((string) config('app.url'), '/').route('sitemap', absolute: false),
        ]), 'text/plain');
    }

    private function fichier(string $contenu, string $type): Response
    {
        return response($contenu."\n", 200, [
            'Content-Type' => $type.'; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
