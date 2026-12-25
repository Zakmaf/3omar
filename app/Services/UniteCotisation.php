<?php

namespace App\Services;

/**
 * Unité de saisie d'une cotisation (#210) : montant mensuel en MAD ou
 * pourcentage de l'assiette affichée à côté du champ. Sans unité, chaque champ
 * garde celle qu'il avait avant #210 : anciens liens et requêtes inchangés.
 */
final class UniteCotisation
{
    public const MAD = 'mad';

    public const PCT = 'pct';

    /** Champ d'unité => champ de valeur, unité par défaut, montant dans le résultat. */
    public const CHAMPS = [
        'mutuelle_salarie_unite' => ['valeur' => 'mutuelle_salarie', 'defaut' => self::MAD, 'resultat' => 'mutuelle_salarie'],
        'prevoyance_salarie_unite' => ['valeur' => 'prevoyance_salarie', 'defaut' => self::PCT, 'resultat' => 'prevoyance_salarie'],
        'assurance_at_unite' => ['valeur' => 'assurance_at_taux', 'defaut' => self::PCT, 'resultat' => 'assurance_at'],
        'assurance_rc_pro_unite' => ['valeur' => 'assurance_rc_pro', 'defaut' => self::MAD, 'resultat' => 'assurance_rc_pro'],
    ];

    /** Unité retenue pour la saisie. Une valeur inconnue est refusée, jamais remplacée. */
    public static function lire(array $input, string $champUnite): string
    {
        $unite = $input[$champUnite] ?? self::CHAMPS[$champUnite]['defaut'];

        if (! in_array($unite, [self::MAD, self::PCT], true)) {
            throw new \InvalidArgumentException($champUnite);
        }

        return $unite;
    }
}
