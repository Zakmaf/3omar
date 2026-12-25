<?php

namespace App\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Règles publiées (#477) : relie le registre config/regles.php aux paramètres
 * du moteur et aux textes traduits. Rien n'est calculé ici.
 */
class ReglesDePaie
{
    public function __construct(private ExercicesFiscaux $exercices) {}

    /**
     * Règles prêtes pour la vue, dans l'ordre du registre.
     *
     * @return array<string, array{icone: string, ton: string, rubrique: string, nav: string, effet: string, note: string, sources: list<array{titre: string, url: ?string}>, verifiee_le: string, verifiee_libelle: string}>
     */
    public function toutes(): array
    {
        $regles = [];

        foreach (config('regles') as $ancre => $regle) {
            $textes = __("ui.documentation.rules.{$ancre}", $this->exercices->limitesRetraite());

            $regles[$ancre] = [
                'icone' => $regle['icone'],
                'ton' => $regle['ton'],
                'rubrique' => $regle['rubrique'],
                'nav' => $textes['nav'],
                'effet' => $textes['effect'],
                'note' => $textes['note'],
                'sources' => array_map($this->source(...), $regle['sources']),
                'verifiee_le' => $regle['verifiee_le'],
                'verifiee_libelle' => $this->mois($regle['verifiee_le']),
            ];
        }

        return $regles;
    }

    /**
     * Paramètres de config/payroll.php publiés par une règle, à plat.
     *
     * @return array<string, mixed>
     */
    public function parametres(string $ancre): array
    {
        $motifs = array_map(
            fn (string $cle): string => str_replace('\*', '[^.]+', preg_quote($cle, '/')),
            config("regles.{$ancre}.parametres"),
        );
        $parametres = array_filter(
            Arr::dot(config('payroll')),
            fn (string|int $cle): bool => preg_match('/^(?:'.implode('|', $motifs).')(?:\.|$)/', (string) $cle) === 1,
            ARRAY_FILTER_USE_KEY,
        );
        ksort($parametres);

        return $parametres;
    }

    /** Résumé des valeurs actuelles d'une règle, à comparer à celui du registre. */
    public function empreinte(string $ancre): string
    {
        return substr(hash('sha256', json_encode($this->parametres($ancre), JSON_THROW_ON_ERROR)), 0, 12);
    }

    /** @return array{titre: string, url: ?string} */
    private function source(array $source): array
    {
        if (! isset($source['profil'])) {
            return ['titre' => $source['titre'], 'url' => $source['url'] ?? null];
        }

        $exercice = $this->exercices->defaut();

        return [
            'titre' => (string) data_get(config("payroll.exercices.{$exercice}"), $source['profil']),
            'url' => $this->exercices->referenceFiscale($exercice)['source']['url'] ?? null,
        ];
    }

    /** « décembre 2026 », avec les noms de mois marocains en arabe. */
    private function mois(string $date): string
    {
        $langue = app()->getLocale();

        return Carbon::parse($date)->locale($langue === 'ar' ? 'ar_MA' : $langue)->isoFormat('MMMM YYYY');
    }
}
