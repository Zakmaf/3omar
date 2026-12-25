<?php

namespace App\Services;

/**
 * Rubriques montrées à chaque public du formulaire (#212, #48).
 *
 * direct : ouverte ; question : repliée sous une question ; autres : rangée
 * derrière « autres rubriques », sauf si elle contient une saisie. Le public ne
 * change que l'affichage : à saisie égale, le calcul est le même pour tous.
 */
class ParcoursSaisie
{
    public const DEFAUT = 'salarie';

    public const NIVEAUX = [
        'salarie' => [
            'step-remuneration' => 'direct', 'step-charges-famille' => 'direct', 'step-primes' => 'question',
            'step-heures-sup' => 'question', 'step-indemnites' => 'question', 'step-cimr' => 'question',
            'step-mutuelle' => 'question', 'step-employeur' => 'autres', 'step-retenues' => 'autres',
        ],
        'paie' => [
            'step-remuneration' => 'direct', 'step-charges-famille' => 'direct', 'step-primes' => 'direct',
            'step-heures-sup' => 'question', 'step-indemnites' => 'question', 'step-cimr' => 'direct',
            'step-mutuelle' => 'direct', 'step-employeur' => 'question', 'step-retenues' => 'question',
        ],
        'employeur' => [
            'step-remuneration' => 'direct', 'step-charges-famille' => 'question', 'step-primes' => 'question',
            'step-heures-sup' => 'autres', 'step-indemnites' => 'question', 'step-cimr' => 'question',
            'step-mutuelle' => 'autres', 'step-employeur' => 'direct', 'step-retenues' => 'autres',
        ],
    ];

    /** Premier public reconnu parmi les valeurs reçues, salarié à défaut. */
    public static function choisir(mixed ...$valeurs): string
    {
        foreach ($valeurs as $valeur) {
            if (is_string($valeur) && isset(self::NIVEAUX[$valeur])) {
                return $valeur;
            }
        }

        return self::DEFAUT;
    }

    /**
     * Paramètre d'URL du public, absent pour le public par défaut.
     *
     * @return array{public?: string}
     */
    public static function parametre(string $public): array
    {
        return $public === self::DEFAUT ? [] : ['public' => $public];
    }
}
