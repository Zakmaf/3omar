<?php

namespace App\Services;

/**
 * Pages à référencer (#378) : une seule liste pour le plan du site et les
 * adresses canoniques. Une page qui porte une simulation n'y figure jamais.
 */
class PagesPubliques
{
    /** @return list<string> noms de routes, sans paramètre */
    public function routes(): array
    {
        return [
            'home', 'calculator.index', 'documentation', 'privacy', 'api.documentation',
            ...array_map(fn (string $slug): string => 'guides.'.$slug, array_keys(GuideService::GUIDES)),
        ];
    }

    /** @return list<string> */
    public function adresses(): array
    {
        return array_map($this->adresse(...), $this->routes());
    }

    /** Adresse canonique d'une page publique, null pour toute autre route. */
    public function canonique(?string $route): ?string
    {
        return in_array($route, $this->routes(), true) ? $this->adresse($route) : null;
    }

    /** Domaine lu dans APP_URL : ni l'hôte ni les paramètres de la requête n'y entrent. */
    private function adresse(string $route): string
    {
        return rtrim((string) config('app.url'), '/').route($route, absolute: false);
    }
}
